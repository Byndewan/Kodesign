<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class ProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        // Hanya data milik klien sendiri — jangan kirim catatan internal tim (notes) ke portal.
        $client = $request->user('client');

        return Inertia::render('Portal/Profile', [
            'client' => $client->only(['id', 'name', 'email', 'company', 'phone', 'locale', 'address']),
        ]);
    }

    public function update(Request $request): SymfonyResponse
    {
        $client = $request->user('client');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'company' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30'],
            'locale' => ['required', Rule::in(['id', 'en'])],
        ], [], ['name' => __('portal.profile.name')]);

        $localeChanged = $client->locale !== $data['locale'];
        $client->update($data);

        // Ganti bahasa → muat ulang penuh agar seluruh teks portal ikut berubah.
        return $localeChanged
            ? Inertia::location(route('portal.profile'))
            : back()->with('status', __('portal.profile.saved'));
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:client'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [], ['current_password' => __('portal.profile.current_password'), 'password' => __('portal.auth.new_password')]);

        $request->user('client')->update(['password' => $data['password']]);

        return back()->with('status', __('portal.profile.password_saved'));
    }
}
