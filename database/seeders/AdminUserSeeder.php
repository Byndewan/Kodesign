<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('kodesign.admin.email') ?: 'admin@kodesign.id';

        if (User::query()->where('email', $email)->exists()) {
            $this->command?->info("Akun admin {$email} sudah ada — dilewati.");

            return;
        }

        $password = config('kodesign.admin.password');
        $generated = false;

        if (! filled($password)) {
            $password = Str::password(16, symbols: false);
            $generated = true;
        }

        User::query()->create([
            'name' => config('kodesign.admin.name') ?: 'Admin',
            'email' => $email,
            'password' => $password,
            'email_verified_at' => now(),
        ]);

        $this->command?->info("Akun admin dibuat: {$email}");

        if ($generated) {
            $this->command?->warn("Password admin (simpan sekarang, tidak ditampilkan lagi): {$password}");
        }
    }
}
