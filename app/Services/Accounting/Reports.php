<?php

namespace App\Services\Accounting;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\ClientProject;
use App\Models\JournalLine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Laporan keuangan dari jurnal: laba rugi, neraca, neraca saldo, buku besar, laba per project. */
class Reports
{
    /**
     * Total debit & kredit per akun dalam rentang tanggal (inklusif).
     *
     * @return Collection<int, object{account_id: int, debit: int, credit: int}>
     */
    public function totals(?Carbon $from = null, ?Carbon $to = null, ?int $projectId = null): Collection
    {
        return JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->when($from, fn ($q) => $q->whereDate('journal_entries.date', '>=', $from->toDateString()))
            ->when($to, fn ($q) => $q->whereDate('journal_entries.date', '<=', $to->toDateString()))
            ->when($projectId, fn ($q) => $q->where('journal_lines.client_project_id', $projectId))
            ->groupBy('journal_lines.account_id')
            ->select('journal_lines.account_id', DB::raw('sum(journal_lines.debit) as debit'), DB::raw('sum(journal_lines.credit) as credit'))
            ->get()
            ->keyBy('account_id');
    }

    /** @return Collection<int, Account> */
    protected function accounts(): Collection
    {
        return Account::query()->ordered()->get();
    }

    /** Saldo bertanda (sesuai saldo normal) per akun. */
    protected function rows(Collection $totals, array $types): Collection
    {
        return $this->accounts()
            ->filter(fn (Account $a) => in_array($a->type, $types, true))
            ->map(function (Account $a) use ($totals) {
                $t = $totals->get($a->id);

                return [
                    'id' => $a->id,
                    'code' => $a->code,
                    'name' => $a->name,
                    'type' => $a->type->value,
                    'is_cash' => $a->is_cash,
                    'balance' => $a->signedBalance((int) ($t->debit ?? 0), (int) ($t->credit ?? 0)),
                ];
            })
            ->values();
    }

    public function incomeStatement(Carbon $from, Carbon $to, ?int $projectId = null): array
    {
        $totals = $this->totals($from, $to, $projectId);
        $revenue = $this->rows($totals, [AccountType::Revenue])->filter(fn ($r) => $r['balance'] !== 0)->values();
        $expense = $this->rows($totals, [AccountType::Expense])->filter(fn ($r) => $r['balance'] !== 0)->values();
        $totalRevenue = (int) $revenue->sum('balance');
        $totalExpense = (int) $expense->sum('balance');

        return [
            'revenue' => $revenue->all(),
            'expense' => $expense->all(),
            'total_revenue' => $totalRevenue,
            'total_expense' => $totalExpense,
            'net' => $totalRevenue - $totalExpense,
        ];
    }

    /** Neraca per tanggal. Laba berjalan = akumulasi pendapatan − beban (belum ada jurnal penutup). */
    public function balanceSheet(Carbon $asOf): array
    {
        $totals = $this->totals(null, $asOf);
        $assets = $this->rows($totals, [AccountType::Asset])->filter(fn ($r) => $r['balance'] !== 0)->values();
        $liabilities = $this->rows($totals, [AccountType::Liability])->filter(fn ($r) => $r['balance'] !== 0)->values();
        $equity = $this->rows($totals, [AccountType::Equity])->filter(fn ($r) => $r['balance'] !== 0)->values();

        $yearStart = $asOf->copy()->startOfYear();
        $before = $this->incomeStatement(Carbon::create(2000), $yearStart->copy()->subDay())['net'];
        $current = $this->incomeStatement($yearStart, $asOf)['net'];

        $totalEquity = (int) $equity->sum('balance') + $before + $current;
        $totalAssets = (int) $assets->sum('balance');
        $totalLiabilities = (int) $liabilities->sum('balance');

        return [
            'assets' => $assets->all(),
            'liabilities' => $liabilities->all(),
            'equity' => $equity->all(),
            'retained_prior' => $before,
            'current_earnings' => $current,
            'total_assets' => $totalAssets,
            'total_liabilities' => $totalLiabilities,
            'total_equity' => $totalEquity,
            'balanced' => $totalAssets === $totalLiabilities + $totalEquity,
        ];
    }

    public function trialBalance(?Carbon $from, Carbon $to): array
    {
        $totals = $this->totals($from, $to);
        $rows = $this->accounts()->map(function (Account $a) use ($totals) {
            $t = $totals->get($a->id);
            $debit = (int) ($t->debit ?? 0);
            $credit = (int) ($t->credit ?? 0);
            $net = $debit - $credit;

            return [
                'id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'type' => $a->type->value,
                'debit' => $debit, 'credit' => $credit,
                'balance_debit' => max($net, 0), 'balance_credit' => max(-$net, 0),
            ];
        })->filter(fn ($r) => $r['debit'] || $r['credit'])->values();

        return [
            'rows' => $rows->all(),
            'total_debit' => (int) $rows->sum('debit'),
            'total_credit' => (int) $rows->sum('credit'),
            'total_balance_debit' => (int) $rows->sum('balance_debit'),
            'total_balance_credit' => (int) $rows->sum('balance_credit'),
        ];
    }

    /** Buku besar satu akun: saldo awal + mutasi + saldo berjalan. */
    public function ledger(Account $account, Carbon $from, Carbon $to): array
    {
        $opening = $this->totals(null, $from->copy()->subDay())->get($account->id);
        $balance = $account->signedBalance((int) ($opening->debit ?? 0), (int) ($opening->credit ?? 0));
        $openingBalance = $balance;

        $lines = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->leftJoin('client_projects', 'client_projects.id', '=', 'journal_lines.client_project_id')
            ->where('journal_lines.account_id', $account->id)
            ->whereDate('journal_entries.date', '>=', $from->toDateString())
            ->whereDate('journal_entries.date', '<=', $to->toDateString())
            ->orderBy('journal_entries.date')->orderBy('journal_entries.id')->orderBy('journal_lines.id')
            ->limit(5000)
            ->get([
                'journal_lines.debit', 'journal_lines.credit', 'journal_lines.memo',
                'journal_entries.id as entry_id', 'journal_entries.number', 'journal_entries.date', 'journal_entries.description',
                'client_projects.code as project_code',
            ])
            ->map(function ($l) use ($account, &$balance) {
                $balance += $account->signedBalance((int) $l->debit, (int) $l->credit);

                return [
                    'entry_id' => $l->entry_id,
                    'number' => $l->number,
                    'date' => Carbon::parse($l->date)->toDateString(),
                    'description' => $l->description,
                    'memo' => $l->memo,
                    'project' => $l->project_code,
                    'debit' => (int) $l->debit,
                    'credit' => (int) $l->credit,
                    'balance' => $balance,
                ];
            });

        return [
            'opening' => $openingBalance,
            'lines' => $lines->all(),
            'total_debit' => (int) $lines->sum('debit'),
            'total_credit' => (int) $lines->sum('credit'),
            'closing' => $balance,
        ];
    }

    /** Pendapatan − beban per project (dari baris jurnal yang ditandai project). */
    public function projectProfit(Carbon $from, Carbon $to): array
    {
        $rows = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->whereNotNull('journal_lines.client_project_id')
            ->whereIn('accounts.type', [AccountType::Revenue->value, AccountType::Expense->value])
            ->whereDate('journal_entries.date', '>=', $from->toDateString())
            ->whereDate('journal_entries.date', '<=', $to->toDateString())
            ->groupBy('journal_lines.client_project_id', 'accounts.type')
            ->select('journal_lines.client_project_id', 'accounts.type', DB::raw('sum(journal_lines.debit) as debit'), DB::raw('sum(journal_lines.credit) as credit'))
            ->get()
            ->groupBy('client_project_id');

        $projects = ClientProject::query()->with('client')->whereIn('id', $rows->keys())->get()->keyBy('id');

        return $rows->map(function ($group, $projectId) use ($projects) {
            $revenue = (int) $group->where('type', 'revenue')->sum(fn ($r) => $r->credit - $r->debit);
            $expense = (int) $group->where('type', 'expense')->sum(fn ($r) => $r->debit - $r->credit);
            $project = $projects->get($projectId);

            return [
                'id' => (int) $projectId,
                'code' => $project?->code,
                'title' => $project?->title,
                'client' => $project ? ($project->client->company ?: $project->client->name) : null,
                'contract_value' => $project?->contract_value,
                'revenue' => $revenue,
                'expense' => $expense,
                'profit' => $revenue - $expense,
                'margin' => $revenue > 0 ? round(($revenue - $expense) / $revenue * 100, 1) : null,
            ];
        })->sortByDesc('revenue')->values()->all();
    }

    /** Pendapatan & beban per bulan (n bulan terakhir, termasuk bulan ini). */
    public function monthly(int $months = 12): array
    {
        $start = now()->startOfMonth()->subMonths($months - 1);
        $byMonth = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->whereIn('accounts.type', [AccountType::Revenue->value, AccountType::Expense->value])
            ->whereDate('journal_entries.date', '>=', $start->toDateString())
            ->get(['journal_entries.date', 'accounts.type', 'journal_lines.debit', 'journal_lines.credit'])
            ->groupBy(fn ($l) => Carbon::parse($l->date)->format('Y-m'));

        $result = [];
        for ($i = 0; $i < $months; $i++) {
            $month = $start->copy()->addMonths($i);
            $lines = $byMonth->get($month->format('Y-m'), collect());
            $revenue = (int) $lines->where('type', 'revenue')->sum(fn ($l) => $l->credit - $l->debit);
            $expense = (int) $lines->where('type', 'expense')->sum(fn ($l) => $l->debit - $l->credit);
            $result[] = ['month' => $month->format('Y-m'), 'revenue' => $revenue, 'expense' => $expense, 'profit' => $revenue - $expense];
        }

        return $result;
    }

    /** Saldo semua akun kas/bank/e-wallet saat ini. */
    public function cashBalances(): array
    {
        $totals = $this->totals();

        return Account::query()->cash()->ordered()->get()
            ->map(fn (Account $a) => [
                'id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'is_active' => $a->is_active,
                'balance' => $a->signedBalance((int) ($totals->get($a->id)->debit ?? 0), (int) ($totals->get($a->id)->credit ?? 0)),
            ])
            ->filter(fn ($a) => $a['is_active'] || $a['balance'] !== 0)
            ->values()->all();
    }

    /** Saldo satu akun sistem per tanggal (mis. piutang, utang pajak). */
    public function balanceOf(Account $account, ?Carbon $asOf = null): int
    {
        $t = $this->totals(null, $asOf)->get($account->id);

        return $account->signedBalance((int) ($t->debit ?? 0), (int) ($t->credit ?? 0));
    }
}
