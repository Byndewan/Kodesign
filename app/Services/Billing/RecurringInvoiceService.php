<?php

namespace App\Services\Billing;

use App\Models\Client;
use App\Models\ClientProject;
use App\Models\Invoice;
use App\Models\RecurringInvoice;
use App\Services\Business\Notifier;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Invoice berulang: setiap pagi template yang jatuh tempo diterbitkan (atau dibuat draf) otomatis. */
class RecurringInvoiceService
{
    /** Batas penerbitan susulan per template per hari (mis. server sempat mati beberapa bulan). */
    public const MAX_CATCH_UP = 12;

    public function __construct(protected BillingService $billing, protected Notifier $notifier) {}

    /** @param  array<string, mixed>  $data */
    public function save(?RecurringInvoice $recurring, array $data): RecurringInvoice
    {
        $client = Client::query()->findOrFail($data['client_id'] ?? $recurring?->client_id);
        $project = ! empty($data['client_project_id']) ? ClientProject::query()->findOrFail($data['client_project_id']) : null;
        if ($project && $project->client_id !== $client->id) {
            throw new BillingException('Project tidak milik klien ini.');
        }

        $recurring ??= new RecurringInvoice(['created_by' => auth('web')->id()]);
        $recurring->fill([
            'client_id' => $client->id,
            'client_project_id' => $project?->id,
            'title' => $data['title'],
            'items' => array_map(fn ($i) => [
                'description' => trim((string) $i['description']),
                'qty' => (float) $i['qty'],
                'unit' => $i['unit'] ?? null,
                'price' => (int) $i['price'],
            ], array_values($data['items'])),
            'discount' => (int) ($data['discount'] ?? 0),
            'ppn' => (bool) ($data['ppn'] ?? false),
            'every_months' => (int) $data['every_months'],
            'next_issue_date' => $data['next_issue_date'],
            'end_date' => $data['end_date'] ?? null,
            'due_days' => (int) $data['due_days'],
            'auto_send' => (bool) ($data['auto_send'] ?? true),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'notes' => $data['notes'] ?? null,
        ])->save();

        return $recurring;
    }

    /** Terbitkan semua yang jatuh tempo. @return int jumlah invoice dibuat */
    public function generateDue(?Carbon $today = null): int
    {
        $today = ($today ?? today())->copy()->startOfDay();
        $count = 0;

        RecurringInvoice::query()->with(['client', 'project'])
            ->where('is_active', true)->whereDate('next_issue_date', '<=', $today->toDateString())
            ->each(function (RecurringInvoice $recurring) use ($today, &$count) {
                for ($i = 0; $i < self::MAX_CATCH_UP && $recurring->isDue($today); $i++) {
                    try {
                        $this->issue($recurring);
                        $count++;
                    } catch (Throwable $e) {
                        // Satu template bermasalah tidak menghentikan yang lain.
                        Log::error("Invoice berulang #{$recurring->id} gagal: ".$e->getMessage());
                        break;
                    }
                }
            });

        return $count;
    }

    /** Buat satu invoice untuk periode berikutnya lalu majukan jadwal. */
    public function issue(RecurringInvoice $recurring): Invoice
    {
        if (! $recurring->is_active) {
            throw new BillingException('Jadwal ini sedang dijeda.');
        }

        $recurring->loadMissing(['client', 'project']);
        $start = $recurring->next_issue_date->copy();
        $locale = $recurring->client->preferredLocale();
        $period = $recurring->periodLabel($start, $locale);

        $invoice = DB::transaction(function () use ($recurring, $start, $period) {
            $invoice = $this->billing->createInvoice($recurring->client, [
                'title' => "{$recurring->title} — {$period}",
                'issue_date' => $start->toDateString(),
                'due_date' => $start->copy()->addDays($recurring->due_days)->toDateString(),
                'items' => $recurring->items,
                'discount' => $recurring->discount,
                'ppn' => $recurring->ppn,
                'notes' => $recurring->notes,
            ], $recurring->project);

            $invoice->forceFill(['recurring_invoice_id' => $recurring->id, 'period_label' => $period])->save();

            $next = $start->copy()->addMonthsNoOverflow($recurring->every_months);
            $recurring->forceFill([
                'next_issue_date' => $next,
                'last_issued_at' => now(),
                // Melewati tanggal akhir → jadwal selesai.
                'is_active' => $recurring->end_date === null || $next->lte($recurring->end_date),
            ])->save();

            return $invoice;
        });

        if ($recurring->auto_send) {
            $this->billing->issueInvoice($invoice);
        } else {
            $this->notifier->team($recurring->project,
                "Invoice berulang siap dicek: {$recurring->title} — {$period}",
                'Draf invoice '.Money::format($invoice->total)." untuk {$recurring->client->name} sudah dibuat. Periksa lalu terbitkan.",
                route('app.invoices.show', $invoice));
        }

        return $invoice;
    }
}
