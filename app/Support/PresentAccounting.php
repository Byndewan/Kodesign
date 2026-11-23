<?php

namespace App\Support;

use App\Models\Account;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\ProfitShare;
use App\Models\TaxPeriod;

/** Data pembukuan untuk halaman Inertia. */
class PresentAccounting
{
    public static function account(Account $account, ?int $balance = null): array
    {
        return [
            'id' => $account->id,
            'code' => $account->code,
            'name' => $account->name,
            'label' => $account->label(),
            'type' => $account->type->toArray(),
            'system_key' => $account->system_key,
            'is_cash' => $account->is_cash,
            'taxable_turnover' => $account->taxable_turnover,
            'is_active' => $account->is_active,
            'description' => $account->description,
            'balance' => $balance,
        ];
    }

    public static function entry(JournalEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'number' => $entry->number,
            'date' => $entry->date->toDateString(),
            'description' => $entry->description,
            'manual' => $entry->isManual(),
            'source' => static::source($entry),
            'reversed' => $entry->reversed_by_id !== null,
            'is_reversal' => $entry->reverses_id !== null,
            'total' => (int) $entry->lines->sum('debit'),
            'creator' => $entry->relationLoaded('creator') ? $entry->creator?->name : null,
            'lines' => $entry->lines->map(fn ($l) => [
                'account' => $l->relationLoaded('account') ? $l->account->label() : null,
                'account_id' => $l->account_id,
                'debit' => $l->debit,
                'credit' => $l->credit,
                'memo' => $l->memo,
            ])->all(),
        ];
    }

    /** Link ke dokumen asal jurnal otomatis. */
    public static function source(JournalEntry $entry): ?array
    {
        if (! $entry->source_type) {
            return null;
        }

        $source = $entry->relationLoaded('source') ? $entry->source : null;

        return match ($entry->source_type) {
            'invoice' => ['label' => 'Invoice', 'url' => route('app.invoices.show', $entry->source_id)],
            'payment' => ['label' => 'Pembayaran', 'url' => $source instanceof Payment ? route('app.invoices.show', $source->invoice_id) : null],
            'expense' => ['label' => 'Pengeluaran', 'url' => route('app.accounting.expenses.index', ['q' => $source instanceof Expense ? $source->number : null])],
            'profit_distribution' => ['label' => 'Bagi hasil', 'url' => route('app.profit.show', $entry->source_id)],
            'profit_share' => ['label' => 'Pencairan bagi hasil', 'url' => $source instanceof ProfitShare ? route('app.profit.show', $source->profit_distribution_id) : null],
            'tax_period' => ['label' => 'PPh Final', 'url' => route('app.accounting.tax', ['year' => $source instanceof TaxPeriod ? $source->year : null])],
            default => ['label' => $entry->source_type, 'url' => null],
        };
    }

    public static function expense(Expense $expense): array
    {
        return [
            'id' => $expense->id,
            'number' => $expense->number,
            'date' => $expense->date->toDateString(),
            'account_id' => $expense->account_id,
            'account' => $expense->relationLoaded('account') ? $expense->account->name : null,
            'paid_from_account_id' => $expense->paid_from_account_id,
            'paid_from' => $expense->relationLoaded('paidFrom') ? $expense->paidFrom->name : null,
            'amount' => $expense->amount,
            'vendor' => $expense->vendor,
            'description' => $expense->description,
            'client_project_id' => $expense->client_project_id,
            'project' => $expense->relationLoaded('project') && $expense->project ? $expense->project->code : null,
            'attachment_url' => $expense->attachmentUrl(),
            'attachment_name' => $expense->attachment_name,
            'creator' => $expense->relationLoaded('creator') ? $expense->creator?->name : null,
        ];
    }
}
