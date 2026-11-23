<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/** Anggota tim internal (founder). Login ke /admin (CMS) dan /app (back-office). */
#[Fillable(['name', 'email', 'password', 'role', 'phone', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLES = [
        'founder' => 'Founder',
        'admin' => 'Admin',
        'staff' => 'Staf',
    ];

    /** ID di presence channel — diberi prefix agar tidak bentrok dengan ID pengunjung ("v-…"). */
    public function getAuthIdentifierForBroadcasting(): string
    {
        return 'admin-'.$this->getKey();
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }
}
