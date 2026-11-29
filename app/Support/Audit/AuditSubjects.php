<?php

namespace App\Support\Audit;

use App\Models;
use Illuminate\Database\Eloquent\Model;

/**
 * Model yang diaudit + cara mencatatnya.
 *
 * - key: awalan aksi (mis. "payment_account" → payment_account.updated)
 * - events: created | updated | deleted (tanpa tempat sampah) | trashed | restored | force_deleted
 * - only: hanya field ini yang dicatat saat diubah (kosong = semua)
 * - ignore: field yang berubah otomatis dan tidak perlu dicatat
 * - when: syarat tambahan (mis. hanya jurnal manual)
 */
final class AuditSubjects
{
    private const ALL = ['created', 'updated', 'deleted', 'trashed', 'restored', 'force_deleted'];

    /** @return array<class-string<Model>, array> */
    public static function map(): array
    {
        return [
            Models\PaymentAccount::class => ['key' => 'payment_account', 'label' => 'Rekening pembayaran', 'area' => 'billing', 'events' => self::ALL,
                'title' => fn ($m) => trim(($m->provider ?? '').' '.($m->account_number ?? '').' a.n. '.($m->account_name ?? ''))],
            Models\Setting::class => ['key' => 'setting', 'label' => 'Pengaturan', 'area' => 'settings', 'events' => self::ALL,
                'area_by' => fn ($m) => match (true) {
                    str_starts_with((string) $m->key, 'integration.google_backup') => 'backup',
                    str_starts_with((string) $m->key, 'integration') => 'integration',
                    in_array($m->key, ['billing', 'tax', 'accounting'], true) => 'billing',
                    default => 'settings',
                },
                'title' => fn ($m) => (string) $m->key],
            Models\Invoice::class => ['key' => 'invoice', 'label' => 'Invoice', 'area' => 'billing', 'events' => self::ALL,
                'ignore' => ['last_reminder_at', 'reminder_count', 'viewed_at', 'sent_at'],
                'title' => fn ($m) => $m->displayNumber().' — '.$m->title],
            Models\Quote::class => ['key' => 'quote', 'label' => 'Penawaran', 'area' => 'billing', 'events' => self::ALL,
                'ignore' => ['viewed_at', 'token', 'sent_at'],
                'title' => fn ($m) => $m->displayNumber().' — '.$m->title],
            Models\Payment::class => ['key' => 'payment', 'label' => 'Pembayaran', 'area' => 'billing', 'events' => self::ALL,
                'title' => fn ($m) => ($m->number ?: 'Pembayaran #'.$m->id).' · Rp'.number_format((int) $m->amount, 0, ',', '.')],
            Models\RecurringInvoice::class => ['key' => 'recurring_invoice', 'label' => 'Invoice berulang', 'area' => 'billing', 'events' => self::ALL,
                'ignore' => ['last_issued_at', 'next_issue_date'],
                'title' => fn ($m) => (string) $m->title],
            Models\Expense::class => ['key' => 'expense', 'label' => 'Pengeluaran', 'area' => 'accounting', 'events' => self::ALL,
                'title' => fn ($m) => ($m->number ?: '#'.$m->id).' · '.$m->description.' · Rp'.number_format((int) $m->amount, 0, ',', '.')],
            Models\JournalEntry::class => ['key' => 'journal', 'label' => 'Jurnal manual', 'area' => 'accounting', 'events' => ['created', 'deleted'],
                // Jurnal otomatis berasal dari dokumen yang sudah diaudit (invoice, pembayaran, dll.).
                'when' => fn ($m) => $m->source_type === null && $m->reverses_id === null,
                'title' => fn ($m) => ($m->number ?: '#'.$m->id).' · '.$m->description],
            Models\Account::class => ['key' => 'account', 'label' => 'Akun (bagan akun)', 'area' => 'accounting', 'events' => self::ALL,
                'title' => fn ($m) => $m->code.' '.$m->name],
            Models\TaxPeriod::class => ['key' => 'tax_period', 'label' => 'Pajak periode', 'area' => 'tax', 'events' => self::ALL,
                'ignore' => ['turnover', 'taxable_turnover', 'tax_amount', 'withheld_amount', 'accrued_at'],
                'title' => fn ($m) => strtoupper((string) $m->tax).' '.sprintf('%02d', $m->month).'/'.$m->year],
            Models\ProfitShareScheme::class => ['key' => 'profit_scheme', 'label' => 'Skema bagi hasil', 'area' => 'profit', 'events' => self::ALL,
                'title' => fn ($m) => (string) $m->name],
            Models\ProfitShareSchemeMember::class => ['key' => 'profit_scheme_member', 'label' => 'Anggota skema bagi hasil', 'area' => 'profit', 'events' => self::ALL,
                'title' => fn ($m) => $m->label.' ('.rtrim(rtrim(number_format((float) $m->percent, 2, ',', ''), '0'), ',').'%)'],
            Models\ProfitDistribution::class => ['key' => 'profit_distribution', 'label' => 'Pembagian hasil', 'area' => 'profit', 'events' => self::ALL,
                'ignore' => ['calculation', 'suggested_amount'],
                'title' => fn ($m) => ($m->number ?: '#'.$m->id).' · Rp'.number_format((int) $m->amount, 0, ',', '.')],
            Models\ProfitShare::class => ['key' => 'profit_share', 'label' => 'Jatah bagi hasil', 'area' => 'profit', 'events' => self::ALL,
                'title' => fn ($m) => $m->label.' · Rp'.number_format((int) $m->amount, 0, ',', '.')],
            Models\User::class => ['key' => 'user', 'label' => 'Anggota tim', 'area' => 'team', 'events' => self::ALL,
                'only' => ['name', 'email', 'role', 'is_active', 'is_developer', 'password'],
                'title' => fn ($m) => $m->name.' <'.$m->email.'>'],
            Models\Client::class => ['key' => 'client', 'label' => 'Klien', 'area' => 'data', 'events' => self::ALL,
                'only' => ['name', 'email', 'company', 'password'],
                'title' => fn ($m) => $m->name.' <'.$m->email.'>'],
            Models\ClientProject::class => ['key' => 'project', 'label' => 'Project', 'area' => 'data', 'events' => self::ALL,
                'only' => ['title', 'client_id', 'status', 'contract_value', 'manager_id'],
                'title' => fn ($m) => $m->code.' — '.$m->title],
            Models\Lead::class => ['key' => 'lead', 'label' => 'Lead', 'area' => 'data', 'events' => ['deleted', 'trashed', 'restored', 'force_deleted'],
                'title' => fn ($m) => $m->name.($m->email ? ' <'.$m->email.'>' : '')],
            Models\ProjectFile::class => ['key' => 'project_file', 'label' => 'File project', 'area' => 'data', 'events' => ['deleted'],
                'title' => fn ($m) => (string) $m->name],
        ];
    }

    public static function for(Model $model): ?array
    {
        return self::map()[$model::class] ?? null;
    }

    /** "payment_account" → "Rekening pembayaran" */
    public static function label(string $key): string
    {
        foreach (self::map() as $config) {
            if ($config['key'] === $key) {
                return $config['label'];
            }
        }

        return ucfirst(str_replace('_', ' ', $key));
    }
}
