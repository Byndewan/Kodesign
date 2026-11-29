<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/** Anggota tim internal (founder). Login ke /admin (CMS) dan /app (back-office). */
#[Fillable(['name', 'email', 'password', 'role', 'phone', 'is_active', 'is_developer'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    use Concerns\Audited;

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLES = [
        'founder' => 'Founder',
        'admin' => 'Admin',
        'staff' => 'Staf',
    ];

    /** ID di presence channel — diberi prefix agar tidak bentrok dengan ID pengunjung ("v-…"). */
    /** Founder: akses penuh (bagi hasil, kelola tim). */
    public function isFounder(): bool
    {
        return $this->role === 'founder';
    }

    /**
     * Mode Developer (log error, monitoring). Diberikan per orang oleh founder;
     * nantinya mengikuti jabatan Head Fullstack / Fullstack.
     */
    public function isDeveloper(): bool
    {
        return (bool) $this->is_developer && (bool) $this->is_active;
    }

    /** Founder & admin: penawaran, invoice, pembayaran, pembukuan, pajak. */
    public function canManageFinance(): bool
    {
        return in_array($this->role, ['founder', 'admin'], true);
    }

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
            'is_developer' => 'boolean',
        ];
    }
}
