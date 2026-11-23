<?php

namespace App\Services\Accounting;

use App\Enums\PaymentStatus;
use App\Models\Account;
use App\Models\JournalLine;
use App\Models\Payment;
use App\Models\TaxPeriod;
use App\Services\Billing\BillingException;
use App\Services\Billing\BillingSettings;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PPh Final UMKM (PP 55/2022): tarif × peredaran bruto per bulan.
 *
 * - Dasar: "cash" (uang diterima, default — umum untuk UMKM) atau "accrual" (invoice terbit). PPN tidak termasuk omzet.
 * - Batas bebas pajak (WP orang pribadi: Rp 500 juta/tahun) dihitung kumulatif per tahun bila diisi.
 * - PPh Final yang dipotong klien (Suket PP 55) mengurangi yang harus disetor sendiri.
 */
class TaxService
{
    public function __construct(protected BillingSettings $settings, protected Ledger $ledger) {}

    public function rate(): float
    {
        return (float) $this->settings->get('pph_final_rate');
    }

    public function basis(): string
    {
        return $this->settings->get('pph_final_basis') === 'accrual' ? 'accrual' : 'cash';
    }

    /** Peredaran bruto satu bulan (tanpa PPN). */
    public function turnover(int $year, int $month): int
    {
        $from = Carbon::create($year, $month, 1)->startOfDay();
        $to = $from->copy()->endOfMonth();

        if ($this->basis() === 'accrual') {
            return (int) JournalLine::query()
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
                ->join('accounts', 'accounts.id', '=', 'journal_lines.account_id')
                ->where('accounts.taxable_turnover', true)
                ->whereBetween('journal_entries.date', [$from->toDateString(), $to->toDateString()])
                ->sum(DB::raw('journal_lines.credit - journal_lines.debit'));
        }

        // Dasar kas: pelunasan (uang + potongan pajak) yang diterima bulan ini, dikurangi porsi PPN-nya.
        return (int) Payment::query()->with('invoice')
            ->where('status', PaymentStatus::Verified->value)
            ->whereBetween('paid_at', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->sum(fn (Payment $p) => $p->invoice->total > 0
                ? (int) round($p->settledAmount() * $p->invoice->dpp() / $p->invoice->total)
                : 0);
    }

    /** PPh Final yang dipotong klien pada bulan tersebut. */
    public function withheld(int $year, int $month): int
    {
        $from = Carbon::create($year, $month, 1);

        return (int) Payment::query()
            ->where('status', PaymentStatus::Verified->value)
            ->where('withholding_type', 'pph_final')
            ->whereBetween('paid_at', [$from->toDateString(), $from->copy()->endOfMonth()->toDateString()])
            ->sum('withholding_amount');
    }

    /** Hitung satu bulan (tanpa menyimpan). */
    public function compute(int $year, int $month): array
    {
        $threshold = (int) $this->settings->get('pph_final_threshold');
        $turnover = $this->turnover($year, $month);
        $before = 0;

        if ($threshold > 0) {
            for ($m = 1; $m < $month; $m++) {
                $before += $this->turnover($year, $m);
            }
        }

        // Bagian omzet di atas batas bebas (kumulatif dalam tahun berjalan).
        $taxable = $threshold > 0
            ? max(0, $before + $turnover - $threshold) - max(0, $before - $threshold)
            : $turnover;

        return [
            'turnover' => $turnover,
            'taxable_turnover' => $taxable,
            'tax_amount' => (int) round($taxable * $this->rate() / 100),
            'withheld_amount' => $this->withheld($year, $month),
        ];
    }

    /** Ringkasan 12 bulan satu tahun: angka tercatat + perhitungan terbaru. */
    public function year(int $year): array
    {
        $periods = TaxPeriod::query()->where('tax', 'pph_final')->where('year', $year)->get()->keyBy('month');
        $rows = [];

        foreach (range(1, 12) as $month) {
            $start = Carbon::create($year, $month, 1);
            if ($start->isAfter(now()->startOfMonth())) {
                break;
            }
            $live = $this->compute($year, $month);
            /** @var TaxPeriod|null $period */
            $period = $periods->get($month);

            $rows[] = [
                'month' => $month,
                'label' => $start->locale('id')->translatedFormat('F Y'),
                'live' => $live,
                'recorded' => $period ? [
                    'id' => $period->id,
                    'turnover' => $period->turnover,
                    'tax_amount' => $period->tax_amount,
                    'withheld_amount' => $period->withheld_amount,
                    'payable' => $period->payable(),
                    'accrued_at' => $period->accrued_at?->toIso8601String(),
                    'paid_at' => $period->paid_at?->toDateString(),
                    'paid_amount' => $period->paid_amount,
                    'reference' => $period->reference,
                ] : null,
                'outdated' => $period && $period->accrued_at && ($period->tax_amount !== $live['tax_amount'] || $period->withheld_amount !== $live['withheld_amount']),
                'due_date' => $start->copy()->addMonth()->day(15)->toDateString(),
                'month_closed' => $start->copy()->endOfMonth()->isPast(),
            ];
        }

        return $rows;
    }

    /** Catat (atau perbarui) PPh Final terutang: Dr Beban PPh Final / Cr Utang PPh Final, tanggal akhir bulan. */
    public function accrue(int $year, int $month): TaxPeriod
    {
        $start = Carbon::create($year, $month, 1);
        if ($start->isAfter(now()->startOfMonth())) {
            throw new BillingException('Masa pajak belum dimulai.');
        }

        $period = TaxPeriod::query()->firstOrNew(['tax' => 'pph_final', 'year' => $year, 'month' => $month]);
        if ($period->paid_at) {
            throw new BillingException("PPh Final {$period->label()} sudah disetor. Batalkan setoran dulu untuk menghitung ulang.");
        }

        return DB::transaction(function () use ($period, $year, $month) {
            $period->fill($this->compute($year, $month) + ['accrued_at' => now()])->save();

            $this->ledger->syncSource($period, 'accrual', $period->tax_amount > 0 ? $period->end() : null,
                "PPh Final {$period->label()} (".rtrim(rtrim(number_format($this->rate(), 2, ',', ''), '0'), ',').'% × '.Money::format($period->taxable_turnover).')',
                [
                    ['account' => $this->ledger->account('pph_final_expense'), 'debit' => $period->tax_amount],
                    ['account' => $this->ledger->account('pph_final_payable'), 'credit' => $period->tax_amount],
                ]);

            return $period;
        });
    }

    /** Setor PPh Final: Dr Utang PPh Final / Cr Kas-Bank. */
    public function pay(TaxPeriod $period, Carbon $date, Account $from, int $amount, ?string $reference): TaxPeriod
    {
        if (! $period->accrued_at) {
            throw new BillingException('Catat PPh Final bulan ini terlebih dahulu.');
        }
        if (! $from->is_cash) {
            throw new BillingException('Setoran harus dari akun kas/bank.');
        }

        return DB::transaction(function () use ($period, $date, $from, $amount, $reference) {
            $period->fill(['paid_at' => $date, 'paid_amount' => $amount, 'paid_from_account_id' => $from->id, 'reference' => $reference])->save();

            $this->ledger->syncSource($period, 'settlement', $amount > 0 ? $date : null,
                "Setor PPh Final {$period->label()}".($reference ? " (NTPN {$reference})" : ''),
                [
                    ['account' => $this->ledger->account('pph_final_payable'), 'debit' => $amount],
                    ['account' => $from, 'credit' => $amount],
                ]);

            return $period;
        });
    }

    public function cancelPayment(TaxPeriod $period): TaxPeriod
    {
        return DB::transaction(function () use ($period) {
            $this->ledger->syncSource($period, 'settlement', null, null, []);
            $period->fill(['paid_at' => null, 'paid_amount' => 0, 'paid_from_account_id' => null, 'reference' => null])->save();

            return $period;
        });
    }
}
