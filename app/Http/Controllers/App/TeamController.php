<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Anggota tim (founder) yang bisa login ke /admin & /app. */
class TeamController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('App/Settings/Team', [
            'members' => User::query()->orderByDesc('is_active')->orderBy('name')->get()->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'phone' => $u->phone,
                'role' => $u->role,
                'is_active' => $u->is_active,
                'is_developer' => $u->is_developer,
                'is_me' => $u->id === $request->user()->id,
            ])->all(),
            'roles' => collect(User::ROLES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'password' => ['required', Password::min(8)],
        ], [], ['name' => 'nama', 'role' => 'peran']);

        User::query()->create($data + ['is_active' => true]);

        return back()->with('status', "Akun {$data['email']} dibuat. Bagikan password-nya secara pribadi; bisa diganti di Akun Saya.");
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::in(array_keys(User::ROLES))],
            'is_active' => ['boolean'],
            // Mode Developer (log error & monitoring) — untuk penanggung jawab aplikasi.
            'is_developer' => ['boolean'],
        ]);

        if ($user->id === $request->user('web')->id && ! ($data['is_active'] ?? true)) {
            return back()->with('error', 'Kamu tidak bisa menonaktifkan akunmu sendiri.');
        }

        // Selalu sisakan minimal satu founder aktif (yang bisa mengelola tim & bagi hasil).
        $losesFounder = $user->isFounder() && ($data['role'] !== 'founder' || ! ($data['is_active'] ?? true));
        if ($losesFounder && ! User::query()->where('role', 'founder')->where('is_active', true)->whereKeyNot($user->id)->exists()) {
            return back()->with('error', 'Harus ada minimal satu founder aktif.');
        }

        $user->update($data);

        return back()->with('status', 'Anggota tim disimpan.');
    }
}
