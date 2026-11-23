<?php

namespace App\Http\Controllers\App;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Billing\BillingService;
use App\Services\Billing\PdfRenderer;
use App\Support\PresentBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PaymentController extends Controller
{
    public function __construct(protected BillingService $billing) {}

    /** Antrean verifikasi + riwayat pembayaran. */
    public function index(Request $request): Response
    {
        $filter = (string) $request->query('status', 'pending');

        $payments = Payment::query()
            ->with(['invoice.client', 'account', 'submittedBy', 'verifier'])
            ->when(in_array($filter, PaymentStatus::values(), true), fn ($q) => $q->where('status', $filter))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return Inertia::render('App/Payments/Index', [
            'payments' => $payments->through(fn (Payment $p) => PresentBilling::payment($p) + [
                'invoice' => [
                    'id' => $p->invoice->id,
                    'number' => $p->invoice->displayNumber(),
                    'title' => $p->invoice->title,
                    'balance' => $p->invoice->balance(),
                    'client' => $p->invoice->client->company ?: $p->invoice->client->name,
                ],
            ]),
            'filter' => $filter,
            'counts' => [
                'pending' => Payment::query()->where('status', PaymentStatus::Pending->value)->count(),
            ],
        ]);
    }

    /** Tim mencatat pembayaran yang sudah dicek di mutasi → langsung terverifikasi + kwitansi. */
    public function store(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'withholding_amount' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'withholding_type' => ['nullable', Rule::in(['pph23', 'pph_final'])],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'payment_account_id' => ['nullable', Rule::exists('payment_accounts', 'id')],
            'paid_at' => ['required', 'date', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'proof' => ['nullable', 'file', 'mimes:'.BillingService::PROOF_MIMES, 'max:'.BillingService::PROOF_MAX_KB],
        ], [], ['amount' => 'jumlah', 'paid_at' => 'tanggal bayar', 'proof' => 'bukti transfer', 'withholding_amount' => 'PPh 23']);

        $payment = $this->billing->recordPayment($invoice, $request->user('web'), $data, $request->file('proof'));

        return back()->with('status', "Pembayaran dicatat. Kwitansi {$payment->number} dikirim ke klien.");
    }

    public function verify(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate([
            'withholding_amount' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'withholding_type' => ['nullable', Rule::in(['pph23', 'pph_final'])],
        ]);
        $this->billing->verifyPayment($payment, $request->user('web'), (int) ($data['withholding_amount'] ?? 0), $data['withholding_type'] ?? 'pph23');

        return back()->with('status', "Pembayaran diverifikasi. Kwitansi {$payment->number} dikirim ke klien.");
    }

    public function reject(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], ['reason' => 'alasan']);
        $this->billing->rejectPayment($payment, $data['reason']);

        return back()->with('status', 'Bukti pembayaran ditolak. Klien diberi tahu lewat email.');
    }

    public function reverse(Request $request, Payment $payment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], ['reason' => 'alasan']);
        $this->billing->reversePayment($payment, $data['reason']);

        return back()->with('status', 'Verifikasi pembayaran dibatalkan.');
    }

    public function receipt(Payment $payment, PdfRenderer $pdf)
    {
        abort_unless($payment->status === PaymentStatus::Verified, 404);

        return response($pdf->receipt($payment), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdf->filename($payment).'"',
        ]);
    }
}
