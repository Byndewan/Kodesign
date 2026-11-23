<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AuthSessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function edit(Request $request): Response
    {
        return Inertia::render('Cms/Profile', [
            'user' => $request->user()->only(['name', 'email']),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => ['nullable', 'required_with:password', 'current_password'],
            'password' => ['nullable', 'confirmed', Password::min(8)],
        ], [], [
            'current_password' => 'password saat ini',
            'password' => 'password baru',
        ]);

        $user->fill(['name' => $data['name'], 'email' => $data['email']]);

        $passwordChanged = filled($data['password'] ?? null);
        if ($passwordChanged) {
            $user->password = $data['password'];
        }

        $user->save();

        if ($passwordChanged) {
            // Perangkat lain (sesi & "Ingat saya") otomatis keluar; perangkat ini tetap masuk.
            AuthSessions::passwordChanged($request, 'web', $user);
        }

        return redirect()->route('admin.profile.edit')->with('status', $passwordChanged
            ? 'Profil disimpan. Password diganti — semua perangkat lain sudah dikeluarkan.'
            : 'Profil disimpan.');
    }
}
