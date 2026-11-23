<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Inertia\Inertia;
use Inertia\Response;

class PasswordController extends Controller
{
    // ---------------------------------------------------------------- lupa password

    public function request(): Response
    {
        return Inertia::render('Portal/Auth/ForgotPassword');
    }

    public function email(Request $request): RedirectResponse
    {
        $email = Str::lower($request->validate(['email' => ['required', 'email', 'max:255']])['email']);

        // Respons selalu sama → tidak membocorkan email mana yang terdaftar.
        Password::broker('clients')->sendResetLink(['email' => $email]);

        return back()->with('status', __('portal.auth.reset_sent'));
    }

    public function reset(Request $request, string $token): Response
    {
        return Inertia::render('Portal/Auth/ResetPassword', [
            'token' => $token,
            'email' => (string) $request->query('email'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ], [], ['password' => __('portal.auth.new_password')]);

        $status = Password::broker('clients')->reset(
            ['email' => Str::lower($data['email'])] + $data,
            function (Client $client, string $password) {
                $client->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    'activated_at' => $client->activated_at ?? now(),
                ])->save();
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => __('portal.auth.link_expired')]);
        }

        return redirect()->route('portal.login')->with('status', __('portal.auth.reset_done'));
    }

    // ---------------------------------------------------------------- aktivasi (dari email undangan)

    public function activate(Request $request, Client $client): Response|RedirectResponse
    {
        if (! $this->validHash($request, $client)) {
            abort(403);
        }

        // Bahasa dari link undangan = bahasa pilihan klien (belum login, belum ada preferensi sesi).
        app()->setLocale($client->preferredLocale());

        if ($client->isActivated()) {
            return redirect()->route('portal.login')->with('status', __('portal.auth.activated'));
        }

        return Inertia::render('Portal/Auth/Activate', [
            'client' => ['name' => $client->name, 'email' => $client->email],
            'action' => $request->fullUrl(),
        ]);
    }

    public function storeActivation(Request $request, Client $client): RedirectResponse
    {
        if (! $this->validHash($request, $client)) {
            abort(403);
        }

        app()->setLocale($client->preferredLocale());

        if ($client->isActivated()) {
            return redirect()->route('portal.login');
        }

        $data = $request->validate([
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ], [], ['password' => __('portal.auth.new_password')]);

        $client->forceFill(['password' => $data['password'], 'activated_at' => now()])->save();

        Auth::guard('client')->login($client, remember: true);
        $request->session()->regenerate();
        $client->forceFill(['last_login_at' => now()])->save();

        return redirect()->route('portal.dashboard')->with('status', __('portal.auth.activated'));
    }

    /** Link aktivasi terikat ke email + waktu pembuatan klien (berubah email = link lama batal). */
    protected function validHash(Request $request, Client $client): bool
    {
        return hash_equals(sha1($client->email.'|'.$client->created_at?->getTimestamp()), (string) $request->query('hash'));
    }
}
