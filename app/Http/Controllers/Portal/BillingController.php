<?php

namespace App\Http\Controllers\Portal;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\QuoteStatus;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\Quote;
use App\Services\Billing\BillingService;
use App\Services\Billing\PdfRenderer;
use App\Support\Money;
use App\Support\PresentBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Tagihan di portal klien: invoice, cara bayar, unggah bukti transfer, kwitansi, penawaran. */
class BillingController extends Controller
{
    public function index(Request $request): Response
    {
        $client = $this->client($request);

        $invoices = Invoice::query()->with('project')
            ->where('client_id', $client->id)->issued()
            ->orderByRaw("case when status in ('sent','partial') then 0 else 1 end")
            ->orderBy('due_date')
            ->latest('id')
            ->limit(200)
            ->get();

        return Inertia::render('Portal/Billing/Index', [
            'invoices' => $invoices->map(fn (Invoice $i) => PresentBilling::invoice($i, forClient: true, full: false))->all(),
            'quotes' => Quote::query()->where('client_id', $client->id)->where('status', '!=', QuoteStatus::Draft->value)
                ->latest('id')->limit(50)->get()
                ->map(fn (Quote $q) => PresentBilling::quote($q, full: false, public: true) + ['url' => $q->publicUrl()])->all(),
            'stats' => [
                'outstanding' => (int) $invoices->filter(fn ($i) => $i->status->isOutstanding())->sum(fn ($i) => $i->balance()),
                'overdue' => (int) $invoices->filter(fn ($i) => $i->isOverdue())->sum(fn ($i) => $i->balance()),
                'open_count' => $invoices->filter(fn ($i) => $i->status->isOutstanding())->count(),
            ],
        ]);
    }

    public function show(Request $request, Invoice $invoice): Response
    {
        $this->authorizeInvoice($request, $invoice);
        $invoice->load(['project', 'payments.account']);
        $pending = (int) $invoice->payments->filter(fn ($p) => $p->status === PaymentStatus::Pending)->sum('amount');

        return Inertia::render('Portal/Billing/Invoice', [
            'invoice' => PresentBilling::invoice($invoice, forClient: true),
            'payments' => $invoice->payments->map(fn ($p) => PresentBilling::payment($p, forClient: true))->all(),
            'hasPending' => $pending > 0,
            'pendingAmount' => $pending,
            // Yang masih boleh dikirim buktinya: sisa tagihan dikurangi bukti yang menunggu verifikasi.
            'payableAmount' => $invoice->status->isOutstanding() ? max(0, $invoice->balance() - $pending) : 0,
            'accounts' => $invoice->status->isOutstanding()
                ? PaymentAccount::query()->active()->get()->map(fn ($a) => PresentBilling::account($a, forClient: true))->all()
                : [],
            'proof' => ['extensions' => explode(',', BillingService::PROOF_MIMES), 'max_mb' => (int) (BillingService::PROOF_MAX_KB / 1024)],
            'methods' => array_map(fn (PaymentMethod $m) => ['value' => $m->value, 'label' => __('portal.method.'.$m->value)], PaymentMethod::cases()),
        ]);
    }

    public function pdf(Request $request, Invoice $invoice, PdfRenderer $pdf)
    {
        $this->authorizeInvoice($request, $invoice);

        return response($pdf->invoice($invoice, $this->client($request)->preferredLocale()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdf->filename($invoice).'"',
        ]);
    }

    public function pay(Request $request, Invoice $invoice, BillingService $billing): RedirectResponse
    {
        $this->authorizeInvoice($request, $invoice);

        // Batas nominal = sisa tagihan dikurangi bukti yang masih diverifikasi. Ditampilkan di kolom
        // nominal (bukan toast) agar salah ketik (mis. kelebihan satu nol) langsung terlihat.
        // Bila 0, BillingService yang menolak dengan pesan "sudah terkirim".
        $payable = $invoice->unclaimedBalance();
        $locale = app()->getLocale();
        $amountRules = ['required', 'integer', 'min:1', 'max:'.($payable > 0 ? $payable : 100000000000)];

        $data = $request->validate([
            'amount' => $amountRules,
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'payment_account_id' => ['nullable', Rule::exists('payment_accounts', 'id')->where('is_active', true)],
            'paid_at' => ['required', 'date', 'before_or_equal:today', 'after:'.now()->subYear()->toDateString()],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'proof' => ['required', 'file', 'mimes:'.BillingService::PROOF_MIMES, 'max:'.BillingService::PROOF_MAX_KB],
        ], [
            'amount.max' => __('portal.billing.amount_over', ['max' => Money::format($payable, $locale)]),
        ], [
            'amount' => __('portal.billing.amount_paid'),
            'paid_at' => __('portal.billing.paid_at'),
            'proof' => __('portal.billing.proof'),
            'payment_account_id' => __('portal.billing.to_account'),
        ]);

        $billing->submitPayment($invoice, $this->client($request), $data, $request->file('proof'));

        return back()->with('status', __('portal.billing.submitted'));
    }

    public function receipt(Request $request, Payment $payment, PdfRenderer $pdf)
    {
        abort_unless($payment->client_id === $this->client($request)->id && $payment->status === PaymentStatus::Verified, 404);

        return response($pdf->receipt($payment, $this->client($request)->preferredLocale()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdf->filename($payment).'"',
        ]);
    }

    protected function client(Request $request): Client
    {
        return $request->user('client');
    }

    /** Hanya invoice milik klien ini yang sudah terbit (draf tidak terlihat). */
    protected function authorizeInvoice(Request $request, Invoice $invoice): void
    {
        abort_unless($invoice->client_id === $this->client($request)->id && $invoice->status !== InvoiceStatus::Draft, 404);
    }
}
