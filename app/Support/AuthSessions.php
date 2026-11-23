<?php

namespace App\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Sesi login terikat ke password saat login.
 *
 * Setiap sesi menyimpan sidik jari password (HMAC, bukan hash aslinya). Bila password
 * berubah, sidik jari tidak cocok lagi → sesi di perangkat lain otomatis keluar
 * (dicek oleh middleware EnsureSessionIsCurrent di semua request web, termasuk realtime).
 */
final class AuthSessions
{
    public const GUARDS = ['web', 'client'];

    public static function key(string $guard): string
    {
        return 'auth_password_'.$guard;
    }

    public static function fingerprint(Authenticatable $user): string
    {
        return hash_hmac('sha256', (string) $user->getAuthPassword(), (string) config('app.key'));
    }

    public static function remember(Request $request, string $guard, Authenticatable $user): void
    {
        if ($request->hasSession()) {
            $request->session()->put(self::key($guard), self::fingerprint($user));
        }
    }

    /**
     * Panggil SETELAH password baru disimpan. Perangkat lain keluar (sesi & cookie "Ingat saya"),
     * perangkat yang sedang dipakai tetap masuk.
     */
    public static function passwordChanged(Request $request, string $guard, Authenticatable&Model $user): void
    {
        $auth = Auth::guard($guard);
        $usedRememberMe = $request->cookies->has($auth->getRecallerName());

        // Token baru → cookie "Ingat saya" di perangkat lain tidak berlaku lagi.
        $user->setRememberToken(Str::random(60));
        $user->save();

        if ($auth->check() && $auth->id() === $user->getAuthIdentifier()) {
            // Terbitkan ulang cookie "Ingat saya" untuk perangkat ini (bila sebelumnya dipakai).
            $auth->login($user, $usedRememberMe);
            $request->session()->regenerate();
        }

        self::remember($request, $guard, $user);
    }
}
