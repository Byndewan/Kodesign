<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ClientProject;
use App\Models\JournalEntry;
use App\Models\TaxPeriod;
use App\Services\Accounting\Ledger;
use App\Services\Accounting\Reports;
use App\Services\Accounting\TaxService;
use App\Support\PresentAccounting;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Ringkasan keuangan, laporan, dan buku besar. */
class AccountingController extends Controller
{
    public function __construct(protected Reports $reports, protected Ledger $ledger) {}

    public function dashboard(TaxService $tax): Response
    {
        $month = $this->reports->incomeStatement(now()->startOfMonth(), now());
        $lastMonth = $this->reports->incomeStatement(now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth());
        $year = $this->reports->incomeStatement(now()->startOfYear(), now());
        $cash = $this->reports->cashBalances();

        $taxDue = TaxPeriod::query()->where('tax', 'pph_final')->whereNotNull('accrued_at')->whereNull('paid_at')
            ->orderBy('year')->orderBy('month')->get()
            ->filter(fn (TaxPeriod $p) => $p->payable() > 0)
            ->map(fn (TaxPeriod $p) => ['label' => $p->label(), 'amount' => $p->payable(), 'due_date' => $p->dueDate()->toDateString(), 'overdue' => $p->dueDate()->isPast()])
            ->values()->all();

        $lastClosed = now()->startOfMonth()->subMonth();
        $unrecorded = ! TaxPeriod::query()->where('tax', 'pph_final')->where('year', $lastClosed->year)->where('month', $lastClosed->month)->whereNotNull('accrued_at')->exists()
            && $tax->compute($lastClosed->year, $lastClosed->month)['tax_amount'] > 0;

        return Inertia::render('App/Accounting/Dashboard', [
            'cash' => $cash,
            'totalCash' => array_sum(array_column($cash, 'balance')),
            'month' => ['revenue' => $month['total_revenue'], 'expense' => $month['total_expense'], 'net' => $month['net']],
            'lastMonth' => ['revenue' => $lastMonth['total_revenue'], 'expense' => $lastMonth['total_expense'], 'net' => $lastMonth['net']],
            'year' => ['revenue' => $year['total_revenue'], 'expense' => $year['total_expense'], 'net' => $year['net']],
            'receivable' => $this->reports->balanceOf($this->ledger->account('receivable')),
            'taxPayable' => $this->reports->balanceOf($this->ledger->account('pph_final_payable')),
            'monthly' => $this->reports->monthly(12),
            'topExpenses' => collect($month['expense'])->sortByDesc('balance')->take(5)->values()->all(),
            'taxDue' => $taxDue,
            'taxUnrecorded' => $unrecorded ? $lastClosed->locale('id')->translatedFormat('F Y') : null,
            'recent' => JournalEntry::query()->with('lines.account')->latest('id')->limit(8)->get()
                ->map(fn ($e) => PresentAccounting::entry($e))->all(),
        ]);
    }

    public function reports(Request $request): Response
    {
        [$from, $to] = $this->range($request);
        $type = in_array($request->query('type'), ['pl', 'bs', 'tb', 'projects'], true) ? $request->query('type') : 'pl';
        $projectId = $request->integer('project') ?: null;

        return Inertia::render('App/Accounting/Reports', [
            'type' => $type,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'project' => $projectId,
            'projects' => ClientProject::query()->latest('id')->get(['id', 'code', 'title'])->toArray(),
            'report' => match ($type) {
                'bs' => $this->reports->balanceSheet($to),
                'tb' => $this->reports->trialBalance($from, $to),
                'projects' => $this->reports->projectProfit($from, $to),
                default => $this->reports->incomeStatement($from, $to, $projectId),
            },
        ]);
    }

    public function ledger(Request $request): Response
    {
        [$from, $to] = $this->range($request);
        $account = $request->filled('account')
            ? Account::query()->findOrFail($request->integer('account'))
            : $this->ledger->account('bank');

        return Inertia::render('App/Accounting/Ledger', [
            'account' => PresentAccounting::account($account),
            'accounts' => Account::query()->ordered()->get()->map(fn ($a) => ['value' => $a->id, 'label' => $a->label()])->all(),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'ledger' => $this->reports->ledger($account, $from, $to),
        ]);
    }

    /** Ekspor CSV (dibuka di Excel / Google Sheets). */
    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);
        $type = (string) $request->query('type', 'pl');
        $rows = [];

        switch ($type) {
            case 'ledger':
                $account = Account::query()->findOrFail($request->integer('account'));
                $ledger = $this->reports->ledger($account, $from, $to);
                $rows[] = ['Buku besar', $account->label(), $from->toDateString().' s/d '.$to->toDateString()];
                $rows[] = ['Tanggal', 'Nomor', 'Keterangan', 'Memo', 'Project', 'Debit', 'Kredit', 'Saldo'];
                $rows[] = ['', '', 'Saldo awal', '', '', '', '', $ledger['opening']];
                foreach ($ledger['lines'] as $l) {
                    $rows[] = [$l['date'], $l['number'], $l['description'], $l['memo'], $l['project'], $l['debit'], $l['credit'], $l['balance']];
                }
                $name = "buku-besar-{$account->code}";
                break;
            case 'bs':
                $bs = $this->reports->balanceSheet($to);
                $rows[] = ['Neraca per', $to->toDateString()];
                foreach (['assets' => 'ASET', 'liabilities' => 'KEWAJIBAN', 'equity' => 'EKUITAS'] as $key => $title) {
                    $rows[] = [$title];
                    foreach ($bs[$key] as $r) {
                        $rows[] = [$r['code'], $r['name'], $r['balance']];
                    }
                }
                $rows[] = ['', 'Laba ditahan (tahun lalu)', $bs['retained_prior']];
                $rows[] = ['', 'Laba tahun berjalan', $bs['current_earnings']];
                $rows[] = ['', 'Total aset', $bs['total_assets']];
                $rows[] = ['', 'Total kewajiban + ekuitas', $bs['total_liabilities'] + $bs['total_equity']];
                $name = 'neraca';
                break;
            case 'tb':
                $tb = $this->reports->trialBalance($from, $to);
                $rows[] = ['Kode', 'Akun', 'Mutasi debit', 'Mutasi kredit', 'Saldo debit', 'Saldo kredit'];
                foreach ($tb['rows'] as $r) {
                    $rows[] = [$r['code'], $r['name'], $r['debit'], $r['credit'], $r['balance_debit'], $r['balance_credit']];
                }
                $rows[] = ['', 'TOTAL', $tb['total_debit'], $tb['total_credit'], $tb['total_balance_debit'], $tb['total_balance_credit']];
                $name = 'neraca-saldo';
                break;
            case 'projects':
                $rows[] = ['Kode', 'Project', 'Klien', 'Nilai kontrak', 'Pendapatan', 'Beban', 'Laba', 'Margin %'];
                foreach ($this->reports->projectProfit($from, $to) as $r) {
                    $rows[] = [$r['code'], $r['title'], $r['client'], $r['contract_value'], $r['revenue'], $r['expense'], $r['profit'], $r['margin']];
                }
                $name = 'laba-per-project';
                break;
            default:
                $pl = $this->reports->incomeStatement($from, $to, $request->integer('project') ?: null);
                $rows[] = ['Laba rugi', $from->toDateString().' s/d '.$to->toDateString()];
                $rows[] = ['PENDAPATAN'];
                foreach ($pl['revenue'] as $r) {
                    $rows[] = [$r['code'], $r['name'], $r['balance']];
                }
                $rows[] = ['', 'Total pendapatan', $pl['total_revenue']];
                $rows[] = ['BEBAN'];
                foreach ($pl['expense'] as $r) {
                    $rows[] = [$r['code'], $r['name'], $r['balance']];
                }
                $rows[] = ['', 'Total beban', $pl['total_expense']];
                $rows[] = ['', 'LABA BERSIH', $pl['net']];
                $name = 'laba-rugi';
        }

        $filename = "{$name}-{$from->format('Ymd')}-{$to->format('Ymd')}.csv";

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
            foreach ($rows as $row) {
                // Cegah formula injection di Excel/Sheets.
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, $row), ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    protected function range(Request $request): array
    {
        $from = rescue(fn () => Carbon::parse((string) $request->query('from')), null, false);
        $to = rescue(fn () => Carbon::parse((string) $request->query('to')), null, false);
        $from = $request->filled('from') && $from ? $from->startOfDay() : now()->startOfYear();
        $to = $request->filled('to') && $to ? $to->startOfDay() : today();

        return $from->gt($to) ? [$to, $from] : [$from, $to];
    }
}
