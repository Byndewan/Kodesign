<?php

namespace App\Http\Middleware;

use App\Support\AuthSessions;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keluarkan sesi yang dibuat sebelum password diganti (perangkat lain).
 * Berlaku untuk tim (guard web) dan klien (guard client) di semua request web —
 * halaman, upload, dan otorisasi channel realtime.
 */
class EnsureSessionIsCurrent
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession()) {
            return $next($request);
        }

        foreach (AuthSessions::GUARDS as $name) {
            $guard = Auth::guard($name);

            // Pengunjung tanpa sesi login/cookie "Ingat saya" → tidak ada query tambahan.
            if (! $request->session()->has($guard->getName()) && ! $request->cookies->has($guard->getRecallerName())) {
                continue;
            }

            $user = $guard->user();
            if (! $user) {
                continue;
            }

            $stored = $request->session()->get(AuthSessions::key($name));

            // Sesi lama (sebelum fitur ini ada): ikat ke password saat ini.
            if ($stored === null) {
                AuthSessions::remember($request, $name, $user);

                continue;
            }

            if (! hash_equals($stored, AuthSessions::fingerprint($user))) {
                $guard->logoutCurrentDevice();
                $request->session()->forget(AuthSessions::key($name));

                throw new AuthenticationException('Unauthenticated.', [$name]);
            }
        }

        return $next($request);
    }
}
