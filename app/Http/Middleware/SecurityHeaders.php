<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan untuk semua respons web.
 *
 * - Anti clickjacking (frame-ancestors / X-Frame-Options), anti MIME sniffing, referrer minimal.
 * - CSP dasar: blokir plugin (<object>), injeksi <base>, dan form ke domain lain.
 *   (script-src tidak dikunci karena Alpine/Vite & pratinjau CMS memakai script inline.)
 * - HSTS hanya di production melalui HTTPS.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff', false);
        $headers->set('X-Frame-Options', 'SAMEORIGIN', false);
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin', false);
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()', false);
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin-allow-popups', false);

        // File privat (lampiran, bukti transfer) sudah membawa CSP ketatnya sendiri.
        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', "object-src 'none'; base-uri 'self'; frame-ancestors 'self'; form-action 'self' https://accounts.google.com");
        }

        if ($request->isSecure() && app()->isProduction()) {
            $headers->set('Strict-Transport-Security', 'max-age=15552000; includeSubDomains', false);
        }

        return $response;
    }
}
