<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Akun tim yang dinonaktifkan langsung keluar, walau sesinya masih ada. */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        // Hanya nilai false eksplisit yang ditolak (kolom default-nya aktif).
        $user = $request->user('web');

        if ($user && $user->is_active === false) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('admin.login')->withErrors(['email' => 'Akun kamu sudah dinonaktifkan.']);
        }

        return $next($request);
    }
}
