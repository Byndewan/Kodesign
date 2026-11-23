<?php

namespace App\Services\Accounting;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Account;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Services\Billing\BillingException;
use App\Services\Billing\BillingSettings;
use App\Services\Billing\DocumentNumber;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Buku besar double-entry.
 *
 * Prinsip:
 * - Setiap jurnal seimbang (total debit = total kredit) dan tidak pernah diubah/dihapus.
 * - Koreksi = jurnal pembalik + jurnal baru (jejak audit lengkap).
 * - Jurnal otomatis per dokumen (invoice, pembayaran, pengeluaran) bersifat idempoten: sync*() aman dipanggil berulang.
 * - Periode yang dikunci tidak bisa dijurnal manual; jurnal otomatis digeser ke hari pertama periode terbuka.
 */
class Ledger
{
    /** @var array<string, Account> */
    protected array $accounts = [];

    public function __construct(protected BillingSettings $settings, protected DocumentNumber $numbers) {}

    // ================================================================ akun

    public function account(string $systemKey): Account
    {
        return $this->accounts[$systemKey] ??= Account::query()->where('system_key', $systemKey)->first()
            ?? throw new BillingException("Akun sistem '{$systemKey}' tidak ditemukan. Jalankan migrasi pembukuan.");
    }

    /** Akun kas/bank untuk rekening tujuan pembayaran (dibuat otomatis bila belum ada). */
    public function ledgerFor(PaymentAccount $paymentAccount): Account
    {
        if ($paymentAccount->ledger_account_id && $account = Account::query()->find($paymentAccount->ledger_account_id)) {
            return $account;
        }

        // QRIS mengendap di rekening bank; bank & e-wallet mendapat akun kas sendiri agar saldonya terpisah.
        if ($paymentAccount->type === PaymentMethod::Qris) {
            $account = $this->account('bank');
        } else {
            $parent = $paymentAccount->type === PaymentMethod::Ewallet ? '1-12' : '1-11';
            $account = Account::query()->create([
                'code' => $this->nextCode($parent),
                'name' => trim(($paymentAccount->type === PaymentMethod::Ewallet ? '' : 'Bank ').$paymentAccount->provider
                    .($paymentAccount->account_number ? ' '.substr(preg_replace('/\D/', '', $paymentAccount->account_number), -4) : '')),
                'type' => 'asset',
                'is_cash' => true,
            ]);
        }

        $paymentAccount->forceFill(['ledger_account_id' => $account->id])->saveQuietly();

        return $account;
    }

    /** Kode berikutnya di bawah prefix, mis. 1-11 → 1-1101, 1-1102, … */
    public function nextCode(string $prefix): string
    {
        $codes = Account::query()->where('code', 'like', $prefix.'%')->pluck('code');
        $next = 1;
        while ($codes->contains($prefix.str_pad((string) $next, 2, '0', STR_PAD_LEFT))) {
            $next++;
        }

        return $prefix.str_pad((string) $next, 2, '0', STR_PAD_LEFT);
    }

    // ================================================================ posting

    public function lockDate(): ?Carbon
    {
        $value = $this->settings->get('lock_date');

        return $value ? Carbon::parse($value)->startOfDay() : null;
    }

    public function isLocked(Carbon|string $date): bool
    {
        $lock = $this->lockDate();

        return $lock !== null && Carbon::parse($date)->startOfDay()->lte($lock);
    }

    /**
     * @param  list<array{account: Account|int, debit?: int, credit?: int, memo?: string|null, project?: int|null}>  $lines
     */
    public function post(Carbon|string $date, string $description, array $lines, ?Model $source = null, ?string $key = null, bool $automatic = false, ?int $reverses = null): JournalEntry
    {
        $date = $this->postingDate($date, $automatic);

        $rows = [];
        foreach ($lines as $line) {
            $debit = (int) ($line['debit'] ?? 0);
            $credit = (int) ($line['credit'] ?? 0);
            if ($debit < 0 || $credit < 0 || ($debit > 0 && $credit > 0)) {
                throw new BillingException('Setiap baris jurnal hanya boleh berisi debit atau kredit (tidak negatif).');
            }
            if ($debit === 0 && $credit === 0) {
                continue;
            }
            $account = $line['account'] instanceof Account ? $line['account'] : Account::query()->find($line['account']);
            if (! $account) {
                throw new BillingException('Akun jurnal tidak ditemukan.');
            }
            if (! $automatic && ! $account->is_active) {
                throw new BillingException("Akun {$account->label()} nonaktif.");
            }
            $rows[] = [
                'account_id' => $account->id,
                'debit' => $debit,
                'credit' => $credit,
                'memo' => isset($line['memo']) ? mb_substr((string) $line['memo'], 0, 255) : null,
                'client_project_id' => $line['project'] ?? null,
            ];
        }

        $debits = array_sum(array_column($rows, 'debit'));
        $credits = array_sum(array_column($rows, 'credit'));
        if (count($rows) < 2 || $debits !== $credits || $debits === 0) {
            throw new BillingException('Jurnal tidak seimbang: debit '.Money::format($debits).' ≠ kredit '.Money::format($credits).'.');
        }

        return DB::transaction(function () use ($date, $description, $rows, $source, $key, $reverses) {
            $entry = JournalEntry::query()->create([
                'number' => $this->numbers->next('journal', 'JU'),
                'date' => $date,
                'description' => mb_substr($description, 0, 255),
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'source_key' => $key,
                'reverses_id' => $reverses,
                'created_by' => auth('web')->id(),
            ]);
            $entry->lines()->createMany($rows);

            return $entry;
        });
    }

    /** Jurnal pembalik (debit ↔ kredit). */
    public function reverse(JournalEntry $entry, ?string $reason = null, bool $automatic = false): JournalEntry
    {
        if ($entry->reversed_by_id) {
            throw new BillingException("Jurnal {$entry->number} sudah dibalik.");
        }
        if ($entry->reverses_id) {
            throw new BillingException("Jurnal {$entry->number} adalah jurnal pembalik.");
        }
        if (! $automatic && $entry->source_type !== null) {
            throw new BillingException('Jurnal otomatis dikoreksi lewat dokumennya (invoice, pembayaran, pengeluaran, atau pajak).');
        }

        return DB::transaction(function () use ($entry, $reason) {
            $entry->loadMissing('lines');
            // Tetap di tanggal aslinya bila periode masih terbuka; bila terkunci → hari pertama periode terbuka.
            $reversal = $this->post(
                $this->isLocked($entry->date) ? today() : $entry->date,
                'Pembalik '.$entry->number.($reason ? ': '.$reason : ''),
                $entry->lines->map(fn ($l) => [
                    'account' => $l->account_id, 'debit' => $l->credit, 'credit' => $l->debit, 'memo' => $l->memo, 'project' => $l->client_project_id,
                ])->all(),
                $entry->source_type ? $entry->source : null,
                $entry->source_key,
                automatic: true,
                reverses: $entry->id,
            );
            $entry->forceFill(['reversed_by_id' => $reversal->id])->save();

            return $reversal;
        });
    }

    public function activeEntry(Model $source, string $key): ?JournalEntry
    {
        return JournalEntry::query()->with('lines')
            ->where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())
            ->where('source_key', $key)->active()->latest('id')->first();
    }

    /**
     * Pastikan jurnal aktif dokumen sama dengan yang seharusnya: tidak ada → posting;
     * berbeda → balik lalu posting ulang; tidak seharusnya ada → balik.
     */
    public function syncSource(Model $source, string $key, ?Carbon $date, ?string $description, array $lines): ?JournalEntry
    {
        $current = $this->activeEntry($source, $key);

        if ($current && $date && $this->sameEntry($current, $date, $lines)) {
            return $current;
        }

        return DB::transaction(function () use ($current, $source, $key, $date, $description, $lines) {
            if ($current) {
                $this->reverse($current, 'koreksi otomatis', automatic: true);
            }

            return $date ? $this->post($date, $description, $lines, $source, $key, automatic: true) : null;
        });
    }

    // ================================================================ jurnal otomatis per dokumen

    /** Invoice terbit: Dr Piutang / Cr Pendapatan (+ Cr Utang PPN). Void/draf → tidak ada jurnal. */
    public function syncInvoice(Invoice $invoice): ?JournalEntry
    {
        $invoice->loadMissing('client');
        $post = ! in_array($invoice->status, [InvoiceStatus::Draft, InvoiceStatus::Void], true) && $invoice->total > 0;
        $project = $invoice->client_project_id;

        return $this->syncSource($invoice, 'issue', $post ? $invoice->issue_date : null,
            "Invoice {$invoice->number} — ".($invoice->client->company ?: $invoice->client->name),
            [
                ['account' => $this->account('receivable'), 'debit' => $invoice->total, 'memo' => $invoice->number, 'project' => $project],
                ['account' => $this->account('revenue'), 'credit' => $invoice->dpp(), 'memo' => $invoice->title, 'project' => $project],
                ['account' => $this->account('ppn_out'), 'credit' => $invoice->ppn_amount, 'memo' => 'PPN '.$invoice->number, 'project' => $project],
            ]);
    }

    /** Pembayaran terverifikasi: Dr Kas/Bank (+ Dr PPh dipotong) / Cr Piutang. */
    public function syncPayment(Payment $payment): ?JournalEntry
    {
        $payment->loadMissing(['invoice.client', 'account']);
        $invoice = $payment->invoice;
        $post = $payment->status === PaymentStatus::Verified;
        $cash = $payment->account ? $this->ledgerFor($payment->account) : $this->account($payment->method === PaymentMethod::Ewallet ? 'ewallet' : 'bank');
        $withholdingAccount = $payment->withholding_type === 'pph_final' ? $this->account('pph_final_payable') : $this->account('pph23_prepaid');
        $project = $invoice->client_project_id;

        return $this->syncSource($payment, 'payment', $post ? $payment->paid_at : null,
            "Pembayaran {$invoice->number}".($payment->number ? " ({$payment->number})" : '').' — '.($invoice->client->company ?: $invoice->client->name),
            [
                ['account' => $cash, 'debit' => $payment->amount, 'memo' => $payment->reference, 'project' => $project],
                ['account' => $withholdingAccount, 'debit' => $payment->withholding_amount, 'memo' => ($payment->withholding_type === 'pph_final' ? 'PPh Final dipotong ' : 'PPh 23 dipotong ').$invoice->number, 'project' => $project],
                ['account' => $this->account('receivable'), 'credit' => $payment->settledAmount(), 'memo' => $invoice->number, 'project' => $project],
            ]);
    }

    /** Pengeluaran: Dr Beban / Cr Kas-Bank. $deleted → jurnal dibalik. */
    public function syncExpense(Expense $expense, bool $deleted = false): ?JournalEntry
    {
        return $this->syncSource($expense, 'expense', $deleted ? null : $expense->date,
            "Pengeluaran {$expense->number} — {$expense->description}",
            [
                ['account' => $expense->account_id, 'debit' => $expense->amount, 'memo' => $expense->vendor, 'project' => $expense->client_project_id],
                ['account' => $expense->paid_from_account_id, 'credit' => $expense->amount, 'memo' => $expense->description],
            ]);
    }

    // ================================================================ util

    protected function postingDate(Carbon|string $date, bool $automatic): Carbon
    {
        $date = Carbon::parse($date)->startOfDay();
        $lock = $this->lockDate();

        if ($lock && $date->lte($lock)) {
            if (! $automatic) {
                throw new BillingException('Periode sampai '.$lock->locale('id')->translatedFormat('j F Y').' sudah dikunci. Pilih tanggal setelahnya.');
            }

            return $lock->copy()->addDay();
        }

        return $date;
    }

    protected function sameEntry(JournalEntry $entry, Carbon $date, array $lines): bool
    {
        if (! $entry->date->isSameDay($this->postingDate($date, true))) {
            return false;
        }

        $normalize = fn ($rows) => collect($rows)
            ->map(fn ($l) => [
                (int) ($l['account'] instanceof Account ? $l['account']->id : ($l['account'] ?? $l['account_id'])),
                (int) ($l['debit'] ?? 0),
                (int) ($l['credit'] ?? 0),
                $l['project'] ?? $l['client_project_id'] ?? null,
            ])
            ->reject(fn ($l) => $l[1] === 0 && $l[2] === 0)
            ->sort()->values()->all();

        return $normalize($lines) === $normalize($entry->lines->map(fn ($l) => [
            'account' => $l->account_id, 'debit' => $l->debit, 'credit' => $l->credit, 'project' => $l->client_project_id,
        ])->all());
    }
}
