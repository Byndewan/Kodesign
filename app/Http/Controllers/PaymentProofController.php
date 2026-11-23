<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Bukti transfer (privat). URL bertanda tangan hanya dibuat untuk tim & klien pemilik. */
class PaymentProofController extends Controller
{
    public function __invoke(Payment $payment): StreamedResponse
    {
        abort_unless($payment->proof_path && Storage::disk(Payment::DISK)->exists($payment->proof_path), 404);

        $name = $payment->proof_name ?: basename($payment->proof_path);
        $inline = preg_match('/\.(jpe?g|png|webp|pdf)$/i', $payment->proof_path) === 1;

        return Storage::disk(Payment::DISK)->response($payment->proof_path, $name, [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
            'Cache-Control' => 'private, max-age=3600',
        ], $inline ? 'inline' : 'attachment');
    }
}
