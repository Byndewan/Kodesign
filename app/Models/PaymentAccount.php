<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Mail\TeamNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/** Rekening / akun tujuan pembayaran manual (bank, e-wallet, QRIS). */
class PaymentAccount extends Model
{
    use Concerns\Audited;

    protected $fillable = ['type', 'provider', 'account_name', 'account_number', 'qris_path', 'instructions', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return [
            'type' => PaymentMethod::class,
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Rekening tujuan transfer sangat sensitif: setiap perubahan langsung diberitahukan ke SEMUA
     * founder (kalau nomor rekening diganti orang, klien bisa transfer ke rekening yang salah).
     */
    protected static function booted(): void
    {
        static::created(fn (self $account) => $account->alertFounders('ditambahkan'));
        static::updated(function (self $account) {
            if (array_intersect(array_keys($account->getChanges()), ['type', 'provider', 'account_name', 'account_number', 'qris_path', 'is_active'])) {
                $account->alertFounders('diubah');
            }
        });
        static::deleted(fn (self $account) => $account->alertFounders('dihapus'));
    }

    private function alertFounders(string $what): void
    {
        $changes = [];
        foreach (['provider' => 'Bank/penyedia', 'account_name' => 'Atas nama', 'account_number' => 'Nomor', 'qris_path' => 'Gambar QRIS', 'is_active' => 'Aktif'] as $field => $label) {
            $old = $this->getOriginal($field);
            $new = $this->getAttribute($field);
            if ($what === 'diubah' && $old == $new) {
                continue;
            }
            $show = fn ($v) => is_bool($v) ? ($v ? 'ya' : 'tidak') : ($v === null || $v === '' ? '—' : (string) $v);
            $changes[] = $what === 'diubah' ? "{$label}: {$show($old)} → {$show($new)}" : "{$label}: {$show($what === 'dihapus' ? $old : $new)}";
        }

        $by = auth('web')->user()?->name ?? 'sistem';
        $ip = request()?->ip();

        DB::afterCommit(function () use ($what, $changes, $by, $ip) {
            try {
                foreach (User::query()->where('role', 'founder')->where('is_active', true)->pluck('email')->filter() as $email) {
                    Mail::to($email)->send(new TeamNotification(
                        "Rekening pembayaran {$what} oleh {$by}",
                        'Ada perubahan rekening tujuan pembayaran klien. Bila ini bukan dari tim, segera periksa — klien bisa mentransfer ke rekening yang salah.',
                        route('app.billing.edit'),
                        implode("\n", $changes)."\n\nOleh: {$by}".($ip ? " · IP {$ip}" : '').' · '.now()->format('d M Y H:i'),
                    ));
                }
            } catch (\Throwable $e) {
                report($e);
            }
        });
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
