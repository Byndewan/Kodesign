<?php

namespace App\Services\Accounting;

use App\Enums\AccountType;
use App\Enums\PaymentStatus;
use App\Mail\TeamNotification;
use App\Models\Account;
use App\Models\ClientProject;
use App\Models\Invoice;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Models\ProfitDistribution;
use App\Models\ProfitShare;
use App\Models\ProfitShareScheme;
use App\Models\TaxPeriod;
use App\Models\User;
use App\Services\Billing\BillingException;
use App\Services\Billing\BillingSettings;
use App\Services\Billing\DocumentNumber;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Bagi hasil founder.
 *
 * - Per project: uang yang sudah diterima (tanpa PPN) − beban project − estimasi PPh Final − yang sudah dibagi.
 *   Bisa dilakukan berkali-kali (mis. tiap termin cair) tanpa dobel.
 * - Per bulan: laba bersih bulan itu − PPh Final yang belum dicatat − pembagian lain di bulan yang sama.
 * - Disetujui → Dr Pembagian Laba / Cr Utang Bagi Hasil (per founder). Dicairkan → Dr Utang Bagi Hasil / Cr Kas-Bank.
 */
class ProfitSharingService
{
    public function __construct(
        protected Ledger $ledger,
        protected Reports $reports,
        protected TaxService $tax,
        protected BillingSettings $settings,
        protected DocumentNumber $numbers,
    ) {}

    // ================================================================ skema

    /**
     * @param  array{name: string, basis: string, is_default?: bool, notes?: string|null, members: list<array{user_id?: int|null, label?: string|null, percent: float|int|string}>}  $data
     */
    public function saveScheme(?ProfitShareScheme $scheme, array $data): ProfitShareScheme
    {
        $members = array_values(array_filter($data['members'], fn ($m) => (float) $m['percent'] > 0));
        $total = round(array_sum(array_map(fn ($m) => (float) $m['percent'], $members)), 2);

        if ($members === []) {
            throw new BillingException('Isi minimal satu penerima bagi hasil.');
        }
        if (abs($total - 100) > 0.001) {
            throw new BillingException('Total persentase harus tepat 100% (sekarang '.rtrim(rtrim(number_format($total, 2, ',', ''), '0'), ',').'%).');
        }
        $userIds = array_filter(array_column($members, 'user_id'));
        if (count($userIds) !== count(array_unique($userIds))) {
            throw new BillingException('Satu founder hanya boleh muncul sekali dalam satu skema.');
        }

        return DB::transaction(function () use ($scheme, $data, $members) {
            $scheme ??= new ProfitShareScheme;
            $scheme->fill([
                'name' => $data['name'],
                'basis' => $data['basis'],
                'is_default' => (bool) ($data['is_default'] ?? false),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'notes' => $data['notes'] ?? null,
            ])->save();

            if ($scheme->is_default) {
                ProfitShareScheme::query()->whereKeyNot($scheme->id)->update(['is_default' => false]);
            }

            $scheme->members()->delete();
            foreach ($members as $i => $m) {
                $scheme->members()->create([
                    'user_id' => $m['user_id'] ?? null,
                    'label' => isset($m['label']) && trim((string) $m['label']) !== '' ? trim((string) $m['label']) : null,
                    'percent' => round((float) $m['percent'], 2),
                    'sort_order' => $i,
                ]);
            }

            return $scheme->load('members.user');
        });
    }

    // ================================================================ perhitungan

    /**
     * @return array{lines: list<array{label: string, amount: int, kind: string}>, suggested: int, cash_available: int, warnings: list<string>}
     */
    public function calculate(string $basis, ?ClientProject $project = null, ?int $year = null, ?int $month = null, ?int $ignoreDistribution = null): array
    {
        return $basis === 'project'
            ? $this->calculateProject($project ?? throw new BillingException('Pilih project.'), $ignoreDistribution)
            : $this->calculateMonth($year ?? throw new BillingException('Pilih bulan.'), $month ?? throw new BillingException('Pilih bulan.'), $ignoreDistribution);
    }

    protected function calculateProject(ClientProject $project, ?int $ignore): array
    {
        $totals = $this->projectTotals($project->id);
        $collected = $this->collectedForProject($project->id);
        $taxEstimate = (int) round($collected * (float) $this->settings->get('pph_final_rate') / 100);
        $already = (int) ProfitDistribution::query()->committed()->where('basis', 'project')
            ->where('client_project_id', $project->id)->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->sum('amount');

        $suggested = max(0, $collected - $totals['expense'] - $taxEstimate - $already);
        $warnings = [];
        if ($totals['revenue'] > $collected) {
            $warnings[] = 'Masih ada tagihan project yang belum dibayar ('.Money::format($totals['revenue'] - $collected).'). Hanya uang yang sudah diterima yang dihitung.';
        }

        return $this->result([
            ['label' => 'Pendapatan project (sudah ditagih)', 'amount' => $totals['revenue'], 'kind' => 'info'],
            ['label' => 'Uang diterima (tanpa PPN)', 'amount' => $collected, 'kind' => 'plus'],
            ['label' => 'Beban project', 'amount' => $totals['expense'], 'kind' => 'minus'],
            ['label' => 'Estimasi PPh Final ('.$this->rateLabel().')', 'amount' => $taxEstimate, 'kind' => 'minus'],
            ['label' => 'Sudah dibagi sebelumnya', 'amount' => $already, 'kind' => 'minus'],
        ], $suggested, $warnings);
    }

    protected function calculateMonth(int $year, int $month, ?int $ignore): array
    {
        $from = Carbon::create($year, $month, 1)->startOfDay();
        $to = $from->copy()->endOfMonth()->startOfDay();
        if ($from->isAfter(now())) {
            throw new BillingException('Bulan tersebut belum berjalan.');
        }

        $pl = $this->reports->incomeStatement($from, $to);
        $accrued = TaxPeriod::query()->where('tax', 'pph_final')->where('year', $year)->where('month', $month)->whereNotNull('accrued_at')->exists();
        $taxPending = $accrued ? 0 : $this->tax->compute($year, $month)['tax_amount'];

        $sameMonth = (int) ProfitDistribution::query()->committed()->where('basis', 'monthly')
            ->where('year', $year)->where('month', $month)->when($ignore, fn ($q) => $q->whereKeyNot($ignore))->sum('amount');
        $projectsInMonth = (int) ProfitDistribution::query()->committed()->where('basis', 'project')
            ->whereBetween('approved_at', [$from, $to->copy()->endOfDay()])->sum('amount');

        $suggested = max(0, $pl['net'] - $taxPending - $sameMonth - $projectsInMonth);
        $warnings = [];
        if (! $from->copy()->endOfMonth()->isPast()) {
            $warnings[] = 'Bulan ini belum selesai — angka masih bisa berubah.';
        }
        if (! $accrued && $taxPending > 0) {
            $warnings[] = 'PPh Final bulan ini belum dicatat; dipakai estimasi '.Money::format($taxPending).'.';
        }

        return $this->result([
            ['label' => 'Pendapatan', 'amount' => $pl['total_revenue'], 'kind' => 'plus'],
            ['label' => 'Beban (termasuk PPh Final yang sudah dicatat)', 'amount' => $pl['total_expense'], 'kind' => 'minus'],
            ['label' => 'Estimasi PPh Final belum dicatat', 'amount' => $taxPending, 'kind' => 'minus'],
            ['label' => 'Sudah dibagi (per bulan, bulan ini)', 'amount' => $sameMonth, 'kind' => 'minus'],
            ['label' => 'Sudah dibagi (per project, disetujui bulan ini)', 'amount' => $projectsInMonth, 'kind' => 'minus'],
        ], $suggested, $warnings);
    }

    protected function result(array $lines, int $suggested, array $warnings): array
    {
        $cash = array_sum(array_column($this->reports->cashBalances(), 'balance'));
        $owed = $this->reports->balanceOf($this->ledger->account('profit_share_payable'))
            + $this->reports->balanceOf($this->ledger->account('pph_final_payable'));

        return [
            'lines' => array_values(array_filter($lines, fn ($l) => $l['amount'] !== 0 || $l['kind'] === 'plus')),
            'suggested' => $suggested,
            'cash_available' => $cash - $owed,
            'warnings' => $warnings,
        ];
    }

    /** @return array{revenue: int, expense: int} */
    protected function projectTotals(int $projectId): array
    {
        $rows = JournalLine::query()
            ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
            ->where('journal_lines.client_project_id', $projectId)
            ->whereIn('accounts.type', [AccountType::Revenue->value, AccountType::Expense->value])
            ->groupBy('accounts.type')
            ->select('accounts.type', DB::raw('sum(journal_lines.debit) as debit'), DB::raw('sum(journal_lines.credit) as credit'))
            ->get()->keyBy('type');

        return [
            'revenue' => (int) (($rows->get('revenue')->credit ?? 0) - ($rows->get('revenue')->debit ?? 0)),
            'expense' => (int) (($rows->get('expense')->debit ?? 0) - ($rows->get('expense')->credit ?? 0)),
        ];
    }

    /** Pelunasan terverifikasi untuk invoice project (porsi DPP, tanpa PPN). */
    protected function collectedForProject(int $projectId): int
    {
        return (int) Payment::query()->with('invoice')
            ->where('status', PaymentStatus::Verified->value)
            ->whereIn('invoice_id', Invoice::query()->where('client_project_id', $projectId)->select('id'))
            ->get()
            ->sum(fn (Payment $p) => $p->invoice->total > 0 ? (int) round($p->settledAmount() * $p->invoice->dpp() / $p->invoice->total) : 0);
    }

    protected function rateLabel(): string
    {
        return rtrim(rtrim(number_format((float) $this->settings->get('pph_final_rate'), 2, ',', ''), '0'), ',').'%';
    }

    // ================================================================ pembagian

    /** @param  array{basis: string, client_project_id?: int|null, year?: int|null, month?: int|null, scheme_id: int, amount?: int|null, notes?: string|null}  $data */
    public function create(array $data): ProfitDistribution
    {
        $scheme = ProfitShareScheme::query()->with('members.user')->where('is_active', true)->findOrFail($data['scheme_id']);
        $project = $data['basis'] === 'project' ? ClientProject::query()->findOrFail($data['client_project_id']) : null;
        $year = $data['basis'] === 'monthly' ? (int) $data['year'] : null;
        $month = $data['basis'] === 'monthly' ? (int) $data['month'] : null;

        $calculation = $this->calculate($data['basis'], $project, $year, $month);
        $amount = array_key_exists('amount', $data) && $data['amount'] !== null ? (int) $data['amount'] : $calculation['suggested'];

        if ($amount <= 0) {
            throw new BillingException('Tidak ada laba yang bisa dibagi untuk periode/project ini.');
        }
        if ($amount !== $calculation['suggested'] && blank($data['notes'] ?? null)) {
            throw new BillingException('Nominal berbeda dari perhitungan — tulis alasannya di catatan.');
        }

        return DB::transaction(function () use ($scheme, $project, $year, $month, $calculation, $amount, $data) {
            $distribution = ProfitDistribution::query()->create([
                'number' => $this->numbers->next('profit', 'BH'),
                'profit_share_scheme_id' => $scheme->id,
                'scheme_name' => $scheme->name,
                'basis' => $data['basis'],
                'client_project_id' => $project?->id,
                'year' => $year,
                'month' => $month,
                'calculation' => $calculation,
                'suggested_amount' => $calculation['suggested'],
                'amount' => $amount,
                'notes' => $data['notes'] ?? null,
                'status' => 'draft',
                'created_by' => auth('web')->id(),
            ]);

            $this->createShares($distribution, $scheme, $amount);

            return $distribution->load('shares');
        });
    }

    /** Porsi per orang; selisih pembulatan masuk ke porsi perusahaan (bila ada) atau porsi terakhir. */
    protected function createShares(ProfitDistribution $distribution, ProfitShareScheme $scheme, int $amount): void
    {
        $rows = $scheme->members->map(fn ($m) => [
            'user_id' => $m->user_id,
            'label' => $m->displayName(),
            'percent' => $m->percent,
            'amount' => (int) floor($amount * $m->percent / 100),
            'retained' => $m->isRetained(),
        ])->values()->all();

        $remainder = $amount - array_sum(array_column($rows, 'amount'));
        $target = array_key_last(array_filter($rows, fn ($r) => $r['retained'])) ?? array_key_last($rows);
        $rows[$target]['amount'] += $remainder;

        foreach ($rows as $row) {
            $distribution->shares()->create($row);
        }
    }

    public function approve(ProfitDistribution $distribution, User $user): ProfitDistribution
    {
        if ($distribution->status !== 'draft') {
            throw new BillingException('Hanya pembagian berstatus draf yang bisa disetujui.');
        }

        $distribution->loadMissing(['shares.user', 'project']);

        // Hitung ulang: bila angkanya turun sejak draf dibuat (mis. pembagian lain sudah disetujui),
        // jangan sampai laba yang sama dibagi dua kali — kecuali nominal memang disesuaikan manual (ada catatan).
        $fresh = $this->calculate($distribution->basis, $distribution->project, $distribution->year, $distribution->month, $distribution->id);
        if ($distribution->amount > $fresh['suggested'] && blank($distribution->notes)) {
            throw new BillingException('Perhitungan berubah sejak draf dibuat (usulan sekarang '.Money::format($fresh['suggested']).'). Batalkan lalu buat ulang pembagiannya.');
        }

        DB::transaction(function () use ($distribution, $user) {
            if (ProfitDistribution::query()->whereKey($distribution->id)->lockForUpdate()->value('status') !== 'draft') {
                throw new BillingException('Pembagian ini sudah diproses oleh anggota tim lain.');
            }
            $distribution->forceFill(['status' => 'approved', 'approved_at' => now(), 'approved_by' => $user->id])->save();
            $this->syncDeclaration($distribution);
        });

        foreach ($distribution->shares->where('retained', false) as $share) {
            $this->notify($share, "Bagi hasil {$distribution->number}: bagianmu ".Money::format($share->amount),
                "Pembagian {$distribution->periodLabel()} sudah disetujui. Bagianmu {$share->percent}% = ".Money::format($share->amount).'. Dana akan ditransfer oleh tim keuangan.');
        }

        return $distribution;
    }

    public function payShare(ProfitShare $share, Carbon $date, Account $from, ?string $reference = null): ProfitShare
    {
        $distribution = $share->distribution;
        if (! in_array($distribution->status, ['approved', 'paid'], true)) {
            throw new BillingException('Setujui pembagian terlebih dahulu.');
        }
        if ($share->retained) {
            throw new BillingException('Porsi perusahaan tidak dicairkan — tetap menjadi kas perusahaan.');
        }
        if ($share->paid_at) {
            throw new BillingException('Porsi ini sudah dicairkan.');
        }
        if (! $from->is_cash) {
            throw new BillingException('Pencairan harus dari akun kas/bank.');
        }

        DB::transaction(function () use ($share, $date, $from, $reference, $distribution) {
            if (ProfitShare::query()->whereKey($share->id)->lockForUpdate()->value('paid_at') !== null) {
                throw new BillingException('Porsi ini sudah dicairkan oleh anggota tim lain.');
            }
            $share->forceFill(['paid_at' => $date, 'paid_from_account_id' => $from->id, 'reference' => $reference])->save();
            $this->ledger->syncSource($share, 'payout', $date, "Pencairan bagi hasil {$distribution->number} — {$share->label}", [
                ['account' => $this->ledger->account('profit_share_payable'), 'debit' => $share->amount, 'memo' => $share->label],
                ['account' => $from, 'credit' => $share->amount, 'memo' => $reference],
            ]);
            $this->refreshStatus($distribution);
        });

        $this->notify($share, "Bagi hasil {$distribution->number} sudah ditransfer",
            'Bagianmu '.Money::format($share->amount)." dari pembagian {$distribution->periodLabel()} sudah ditransfer dari {$from->name}".($reference ? " (ref {$reference})" : '').'.');

        return $share;
    }

    public function unpayShare(ProfitShare $share): ProfitShare
    {
        if (! $share->paid_at) {
            throw new BillingException('Porsi ini belum dicairkan.');
        }

        DB::transaction(function () use ($share) {
            $this->ledger->syncSource($share, 'payout', null, null, []);
            $share->forceFill(['paid_at' => null, 'paid_from_account_id' => null, 'reference' => null])->save();
            $this->refreshStatus($share->distribution);
        });

        return $share;
    }

    /** Batalkan: draf → dibatalkan; disetujui (belum ada yang cair) → jurnal dibalik. */
    public function cancel(ProfitDistribution $distribution): ProfitDistribution
    {
        if ($distribution->status === 'cancelled') {
            throw new BillingException('Pembagian ini sudah dibatalkan.');
        }
        if ($distribution->shares()->whereNotNull('paid_at')->exists()) {
            throw new BillingException('Sudah ada porsi yang dicairkan. Batalkan pencairannya dulu.');
        }

        DB::transaction(function () use ($distribution) {
            $distribution->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();
            $this->syncDeclaration($distribution);
        });

        return $distribution;
    }

    /** Jurnal deklarasi: Dr Pembagian Laba / Cr Utang Bagi Hasil per founder (hanya saat disetujui/cair). */
    protected function syncDeclaration(ProfitDistribution $distribution): void
    {
        $distribution->loadMissing('shares');
        $payout = $distribution->shares->where('retained', false);
        $active = in_array($distribution->status, ['approved', 'paid'], true) && $payout->sum('amount') > 0;

        $lines = [['account' => $this->ledger->account('profit_distribution'), 'debit' => (int) $payout->sum('amount'), 'memo' => $distribution->periodLabel()]];
        foreach ($payout as $share) {
            $lines[] = ['account' => $this->ledger->account('profit_share_payable'), 'credit' => $share->amount, 'memo' => $share->label];
        }

        $this->ledger->syncSource($distribution, 'declare', $active ? ($distribution->approved_at ?? now()) : null,
            "Bagi hasil {$distribution->number} — {$distribution->periodLabel()}", $lines);
    }

    protected function refreshStatus(ProfitDistribution $distribution): void
    {
        $unpaid = $distribution->shares()->where('retained', false)->whereNull('paid_at')->exists();
        $distribution->forceFill(['status' => $unpaid ? 'approved' : 'paid'])->save();
    }

    protected function notify(ProfitShare $share, string $title, string $intro): void
    {
        $email = $share->user?->email;
        if (! $email) {
            return;
        }

        try {
            Mail::to($email)->send(new TeamNotification($title, $intro, route('app.profit.show', $share->profit_distribution_id)));
        } catch (Throwable $e) {
            Log::warning('Gagal mengirim email bagi hasil: '.$e->getMessage());
        }
    }
}
