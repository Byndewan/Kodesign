<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const MAX_ATTEMPTS_PER_EMAIL = 10;

    public function create(): View
    {
        return view('admin.auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        // Hanya percobaan GAGAL yang dihitung (login sukses tidak pernah terkunci):
        //  - per email + IP: 5 gagal / menit;
        //  - per email dari IP mana pun: 10 gagal / 15 menit (menahan tebak sandi terdistribusi).
        $email = Str::lower($credentials['email']);
        $limits = [
            'admin-login:'.$email.'|'.$request->ip() => [self::MAX_ATTEMPTS, 60],
            'admin-login-email:'.$email => [self::MAX_ATTEMPTS_PER_EMAIL, 15 * 60],
        ];

        foreach ($limits as $key => [$max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                event(new Lockout($request)); // tercatat di audit log
                throw ValidationException::withMessages([
                    'email' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)]),
                ]);
            }
        }

        if (! Auth::attempt($credentials + ['is_active' => true], $request->boolean('remember'))) {
            foreach ($limits as $key => [, $decay]) {
                RateLimiter::hit($key, $decay);
            }

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        foreach (array_keys($limits) as $key) {
            RateLimiter::clear($key);
        }
        $request->session()->regenerate();

        return redirect()->intended(route('app.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
