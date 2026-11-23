<?php

namespace App\Support;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\QuoteStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\Quote;
use Illuminate\Support\Facades\DB;

/**
 * Data tagihan untuk halaman Inertia. $forClient = true → hanya yang boleh dilihat klien,
 * label dalam bahasa klien, link unduhan versi portal.
 */
class PresentBilling
{
    public static function invoice(Invoice $invoice, bool $forClient = false, bool $full = true): array
    {
        $overdue = $invoice->isOverdue();
        $status = Present::status($invoice->status, $forClient ? 'invoice_status' : null);

        if ($overdue) {
            $status = ['value' => 'overdue', 'label' => $forClient ? __('portal.invoice_status.overdue') : 'Lewat jatuh tempo', 'tone' => 'danger'];
        }

        $data = [
            'id' => $invoice->id,
            'number' => $invoice->displayNumber(),
            'title' => $invoice->title,
            'status' => $status,
            'state' => $invoice->status->value,
            'overdue' => $overdue,
            'days_overdue' => $overdue ? (int) $invoice->due_date->diffInDays(today()) : 0,
            'issue_date' => $invoice->issue_date->toDateString(),
            'due_date' => $invoice->due_date->toDateString(),
            'total' => $invoice->total,
            'amount_paid' => $invoice->amount_paid,
            'balance' => $invoice->balance(),
            'project' => $invoice->relationLoaded('project') && $invoice->project
                ? ['code' => $invoice->project->code, 'title' => $invoice->project->title]
                : null,
            'pdf_url' => $forClient ? route('portal.invoices.pdf', $invoice) : route('app.invoices.pdf', $invoice),
        ];

        if (! $forClient) {
            $data['client'] = $invoice->relationLoaded('client') ? [
                'id' => $invoice->client->id,
                'name' => $invoice->client->name,
                'company' => $invoice->client->company,
                'email' => $invoice->client->email,
            ] : null;
            $data['pending_payments'] = $invoice->pending_payments_count ?? null;
        }

        if (! $full) {
            return $data;
        }

        return $data + [
            'items' => $invoice->items,
            'subtotal' => $invoice->subtotal,
            'discount' => $invoice->discount,
            'ppn_rate' => $invoice->ppn_rate,
            'ppn_amount' => $invoice->ppn_amount,
            'notes' => $invoice->notes,
            'terms' => $invoice->terms,
            'sent_at' => $invoice->sent_at?->toIso8601String(),
            'paid_at' => $invoice->paid_at?->toIso8601String(),
            'voided_at' => $invoice->voided_at?->toIso8601String(),
            'void_reason' => $invoice->void_reason,
            'quote' => ! $forClient && $invoice->relationLoaded('quote') && $invoice->quote
                ? ['id' => $invoice->quote->id, 'number' => $invoice->quote->displayNumber()]
                : null,
            'last_reminded_at' => $forClient ? null : $invoice->last_reminded_at?->toIso8601String(),
        ];
    }

    public static function payment(Payment $payment, bool $forClient = false): array
    {
        $verified = $payment->status === PaymentStatus::Verified;

        return [
            'id' => $payment->id,
            'number' => $payment->number,
            'amount' => $payment->amount,
            'withholding_amount' => $payment->withholding_amount,
            'withholding_type' => $payment->withholding_type,
            'settled' => $payment->settledAmount(),
            'method' => $forClient
                ? ['value' => $payment->method->value, 'label' => __('portal.method.'.$payment->method->value)]
                : $payment->method->toArray(),
            'account' => $payment->relationLoaded('account') && $payment->account ? $payment->account->label() : null,
            'paid_at' => $payment->paid_at->toDateString(),
            'reference' => $payment->reference,
            // Catatan dari tim bersifat internal; klien hanya melihat catatannya sendiri.
            'notes' => $forClient && $payment->submitted_by_type !== 'client' ? null : $payment->notes,
            'status' => Present::status($payment->status, $forClient ? 'payment_status' : null),
            'rejection_reason' => $payment->rejection_reason,
            'proof_url' => $payment->proofUrl(),
            'proof_name' => $payment->proof_name,
            'receipt_url' => $verified
                ? ($forClient ? route('portal.payments.receipt', $payment) : route('app.payments.receipt', $payment))
                : null,
            'by_client' => $payment->submitted_by_type === 'client',
            'submitted_by' => $forClient ? null : ($payment->relationLoaded('submittedBy') ? $payment->submittedBy?->name : null),
            'verified_by' => $forClient ? null : ($payment->relationLoaded('verifier') ? $payment->verifier?->name : null),
            'verified_at' => $payment->verified_at?->toIso8601String(),
            'created_at' => $payment->created_at?->toIso8601String(),
        ];
    }

    public static function quote(Quote $quote, bool $full = true, bool $public = false): array
    {
        $status = $quote->isExpired() ? QuoteStatus::Expired : $quote->status;

        $data = [
            'id' => $quote->id,
            'number' => $quote->displayNumber(),
            'title' => $quote->title,
            'status' => $public ? Present::status($status, 'quote.status') : $status->toArray(),
            'recipient_name' => $quote->recipient_name,
            'recipient_email' => $quote->recipient_email,
            'recipient_company' => $quote->recipient_company,
            'locale' => $quote->locale,
            'issue_date' => $quote->issue_date->toDateString(),
            'valid_until' => $quote->valid_until?->toDateString(),
            'total' => $quote->total,
            'responded_at' => $quote->responded_at?->toIso8601String(),
            'accepted_by_name' => $quote->accepted_by_name,
        ];

        if (! $public) {
            $data += [
                'lead' => $quote->relationLoaded('lead') && $quote->lead ? ['id' => $quote->lead->id, 'name' => $quote->lead->name] : null,
                'client' => $quote->relationLoaded('client') && $quote->client ? ['id' => $quote->client->id, 'name' => $quote->client->name] : null,
                'project' => $quote->relationLoaded('project') && $quote->project ? ['code' => $quote->project->code, 'title' => $quote->project->title] : null,
                'pdf_url' => route('app.quotes.pdf', $quote),
                'public_url' => $quote->publicUrl(),
                'sent_at' => $quote->sent_at?->toIso8601String(),
                'viewed_at' => $quote->viewed_at?->toIso8601String(),
            ];
        } else {
            $data['pdf_url'] = route('quotes.public.pdf', $quote->token);
        }

        if (! $full) {
            return $data;
        }

        return $data + [
            'items' => $quote->items,
            'subtotal' => $quote->subtotal,
            'discount' => $quote->discount,
            'ppn_rate' => $quote->ppn_rate,
            'ppn_amount' => $quote->ppn_amount,
            'notes' => $quote->notes,
            'terms' => $quote->terms,
            'decline_reason' => $quote->decline_reason,
        ];
    }

    public static function account(PaymentAccount $account, bool $forClient = false): array
    {
        return [
            'id' => $account->id,
            'type' => $forClient
                ? ['value' => $account->type->value, 'label' => __('portal.method.'.$account->type->value)]
                : $account->type->toArray(),
            'provider' => $account->provider,
            'account_name' => $account->account_name,
            'account_number' => $account->account_number,
            'qris_url' => $account->qrisUrl(),
            'instructions' => $account->instructions,
            'is_active' => $account->is_active,
            'sort_order' => $account->sort_order,
        ];
    }

    /** Ringkasan piutang untuk kartu statistik (semua klien, atau satu klien). */
    public static function invoiceStats(?int $clientId = null): array
    {
        $base = fn () => Invoice::query()->when($clientId, fn ($q) => $q->where('client_id', $clientId));
        $balance = DB::raw('total - amount_paid');

        return [
            'outstanding' => (int) $base()->outstanding()->sum($balance),
            'outstanding_count' => $base()->outstanding()->count(),
            'overdue' => (int) $base()->overdue()->sum($balance),
            'overdue_count' => $base()->overdue()->count(),
            'paid_this_month' => (int) Payment::query()
                ->when($clientId, fn ($q) => $q->where('client_id', $clientId))
                ->where('status', PaymentStatus::Verified->value)
                ->whereBetween('paid_at', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
                ->sum(DB::raw('amount + withholding_amount')),
            'draft_count' => $base()->where('status', InvoiceStatus::Draft->value)->count(),
            'pending_payments' => Payment::query()
                ->when($clientId, fn ($q) => $q->where('client_id', $clientId))
                ->where('status', PaymentStatus::Pending->value)->count(),
        ];
    }
}
