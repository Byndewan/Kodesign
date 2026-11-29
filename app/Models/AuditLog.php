<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Baris audit log. TIDAK BISA diubah atau dihapus lewat aplikasi (hanya ditambah).
 * Dibuat lewat App\Support\Audit\Audit::record().
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log tidak bisa diubah.'));
        static::deleting(fn () => throw new LogicException('Audit log tidak bisa dihapus.'));
    }
}
