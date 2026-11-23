<?php

namespace App\Services\Accounting;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\Expense;
use App\Services\Billing\BillingException;
use App\Services\Billing\DocumentNumber;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Pengeluaran: simpan, lampirkan nota, dan jurnal otomatis (Dr Beban / Cr Kas-Bank). */
class ExpenseService
{
    public const ATTACHMENT_MIMES = 'jpg,jpeg,png,webp,pdf';

    public function __construct(protected Ledger $ledger, protected DocumentNumber $numbers) {}

    /** @param  array<string, mixed>  $data */
    public function save(?Expense $expense, array $data, ?UploadedFile $attachment = null): Expense
    {
        $account = Account::query()->findOrFail($data['account_id']);
        $paidFrom = Account::query()->findOrFail($data['paid_from_account_id']);

        if (! in_array($account->type, [AccountType::Expense, AccountType::Asset], true) || $account->is_cash) {
            throw new BillingException('Pilih akun beban (atau aset non-kas seperti peralatan) untuk pengeluaran.');
        }
        if (! $paidFrom->is_cash) {
            throw new BillingException('Sumber dana harus akun kas/bank/e-wallet.');
        }
        if ($expense && $this->ledger->isLocked($expense->date)) {
            throw new BillingException('Pengeluaran ini ada di periode yang sudah dikunci.');
        }
        if ($this->ledger->isLocked($data['date'])) {
            throw new BillingException('Tanggal pengeluaran ada di periode yang sudah dikunci.');
        }

        return DB::transaction(function () use ($expense, $data, $attachment) {
            $expense ??= new Expense(['number' => $this->numbers->next('expense', 'EXP'), 'created_by' => auth('web')->id()]);
            $expense->fill([
                'date' => $data['date'],
                'account_id' => $data['account_id'],
                'paid_from_account_id' => $data['paid_from_account_id'],
                'amount' => (int) $data['amount'],
                'vendor' => $data['vendor'] ?? null,
                'description' => $data['description'],
                'client_project_id' => $data['client_project_id'] ?? null,
            ]);

            if ($attachment) {
                $old = $expense->attachment_path;
                $extension = strtolower($attachment->guessExtension() ?: $attachment->getClientOriginalExtension() ?: 'bin');
                $expense->attachment_path = $attachment->storeAs('expenses/'.now()->format('Y/m'), Str::random(32).'.'.$extension, Expense::DISK);
                $expense->attachment_name = Str::limit($attachment->getClientOriginalName(), 200, '');
                if ($old) {
                    Storage::disk(Expense::DISK)->delete($old);
                }
            }

            $expense->save();
            $this->ledger->syncExpense($expense);

            return $expense;
        });
    }

    /** Hapus pengeluaran: jurnalnya dibalik (jejak audit tetap ada). */
    public function delete(Expense $expense): void
    {
        if ($this->ledger->isLocked($expense->date)) {
            throw new BillingException('Pengeluaran ini ada di periode yang sudah dikunci.');
        }

        DB::transaction(function () use ($expense) {
            $this->ledger->syncExpense($expense, deleted: true);
            if ($expense->attachment_path) {
                Storage::disk(Expense::DISK)->delete($expense->attachment_path);
            }
            $expense->delete();
        });
    }

    public function summary(Expense $expense): string
    {
        return "{$expense->number} — {$expense->description} (".Money::format($expense->amount).')';
    }
}
