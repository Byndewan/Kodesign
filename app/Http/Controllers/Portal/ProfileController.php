<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Support\AuthSessions;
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

        if (! $localeChanged) {
            return back()->with('status', __('portal.profile.saved'));
        }

        // Ganti bahasa → muat ulang penuh agar seluruh teks portal ikut berubah; konfirmasinya
        // sudah dalam bahasa yang baru dipilih.
        $request->session()->flash('status', trans('portal.profile.saved', [], $data['locale']));

        return Inertia::location(route('portal.profile'));
    }

    public function password(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password:client'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [], ['current_password' => __('portal.profile.current_password'), 'password' => __('portal.auth.new_password')]);

        $client = $request->user('client');
        $client->update(['password' => $data['password']]);
        // Perangkat lain (sesi & "Ingat saya") otomatis keluar; perangkat ini tetap masuk.
        AuthSessions::passwordChanged($request, 'client', $client);

        return back()->with('status', __('portal.profile.password_saved'));
    }
}
