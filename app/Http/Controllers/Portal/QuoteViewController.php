<?php

namespace App\Http\Controllers\Portal;

use App\Enums\QuoteStatus;
use App\Http\Controllers\Controller;
use App\Models\Quote;
use App\Services\Billing\BillingService;
use App\Services\Billing\PdfRenderer;
use App\Support\Localization;
use App\Support\PresentBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Halaman penawaran untuk penerima (lead atau klien) — tanpa login, lewat link acak 48 karakter.
 * Penerima bisa melihat, mengunduh PDF, lalu menerima atau menolak.
 */
class QuoteViewController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        $quote = $this->find($token);
        Localization::apply($quote->locale);

        // Catat kapan penerima pertama kali membuka (bukan saat tim yang membuka).
        if (! $quote->viewed_at && ! $request->user('web')) {
            $quote->forceFill(['viewed_at' => now()])->saveQuietly();
        }

        return Inertia::render('Portal/Public/Quote', [
            'quote' => PresentBilling::quote($quote, public: true),
            'token' => $token,
            'canRespond' => $quote->status === QuoteStatus::Sent && ! $quote->isExpired(),
        ]);
    }

    public function respond(Request $request, string $token, BillingService $billing): RedirectResponse
    {
        $quote = $this->find($token);
        Localization::apply($quote->locale);

        $data = $request->validate([
            'accept' => ['required', 'boolean'],
            'name' => ['required_if:accept,1,true', 'nullable', 'string', 'max:150'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ], [], ['name' => __('portal.quote.accept_name')]);

        $accept = (bool) $data['accept'];
        $billing->respondQuote($quote, $accept, $data['name'] ?? null, $data['reason'] ?? null, byRecipient: true);

        return back()->with('status', __($accept ? 'portal.quote.accepted' : 'portal.quote.declined'));
    }

    public function pdf(string $token, PdfRenderer $pdf)
    {
        $quote = $this->find($token);

        return response($pdf->quote($quote), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdf->filename($quote).'"',
        ]);
    }

    /** Draf tidak pernah terlihat oleh penerima. */
    protected function find(string $token): Quote
    {
        abort_unless(strlen($token) === 48 && ctype_alnum($token), 404);

        return Quote::query()->where('token', $token)->where('status', '!=', QuoteStatus::Draft->value)->firstOrFail();
    }
}
