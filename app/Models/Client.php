<?php

namespace App\Models;

use App\Notifications\ClientResetPassword;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\URL;

/** Klien: login ke portal untuk melihat project miliknya. */
class Client extends Authenticatable
{
    use Concerns\Audited;
    use Notifiable;
    use SoftDeletes;

    protected $fillable = [
        'name', 'company', 'email', 'phone', 'locale', 'address', 'notes',
        'password', 'invited_at', 'activated_at', 'last_login_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'invited_at' => 'datetime',
            'activated_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function projects(): HasMany
    {
        return $this->hasMany(ClientProject::class)->latest('id');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function isActivated(): bool
    {
        return $this->activated_at !== null && $this->password !== null;
    }

    public function preferredLocale(): string
    {
        return Locales::isSupported($this->locale) ? $this->locale : Locales::default();
    }

    /** Link aktivasi akun (buat password pertama kali), berlaku 7 hari. */
    public function activationUrl(): string
    {
        return URL::temporarySignedRoute('portal.activate', now()->addDays(7), [
            'client' => $this->id,
            'hash' => sha1($this->email.'|'.$this->created_at?->getTimestamp()),
        ]);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ClientResetPassword($token));
    }
}
