<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Client;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Portal/Auth/Login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ], [], ['email' => __('portal.auth.email'), 'password' => __('portal.auth.password')]);

        $client = Client::query()->where('email', Str::lower($credentials['email']))->first();

        // Akun belum aktif (belum pernah membuat password) → pesan yang jelas.
        if ($client && ! $client->password) {
            throw ValidationException::withMessages(['email' => __('portal.auth.not_activated')]);
        }

        if (! $client || ! Hash::check($credentials['password'], $client->password)) {
            throw ValidationException::withMessages(['email' => __('portal.auth.failed')]);
        }

        Auth::guard('client')->login($client, $request->boolean('remember'));
        $request->session()->regenerate();
        $client->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(route('portal.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('client')->logout();
        $request->session()->regenerateToken();

        return redirect()->route('portal.login');
    }
}
