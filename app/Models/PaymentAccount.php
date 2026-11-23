<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** Rekening / akun tujuan pembayaran manual (bank, e-wallet, QRIS). */
class PaymentAccount extends Model
{
    protected $fillable = ['type', 'provider', 'account_name', 'account_number', 'qris_path', 'instructions', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'type' => PaymentMethod::class,
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    /** Disk gambar QRIS: public/uploads/payment/ (di luar pola YYYY/MM yang dibersihkan PruneUploads). */
    public const DISK = 'uploads';

    /** Gambar QRIS publik (bukan rahasia: memang untuk dipindai pembayar). */
    public function qrisUrl(): ?string
    {
        return $this->qris_path ? Storage::disk(self::DISK)->url($this->qris_path) : null;
    }

    public function qrisFile(): ?string
    {
        return $this->qris_path && Storage::disk(self::DISK)->exists($this->qris_path)
            ? Storage::disk(self::DISK)->path($this->qris_path)
            : null;
    }

    public function label(): string
    {
        return trim($this->provider.($this->account_number ? ' · '.$this->account_number : ''));
    }
}
