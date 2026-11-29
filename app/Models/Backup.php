<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Backup extends Model
{
    public const STATUSES = ['requested' => 'Menunggu', 'running' => 'Berjalan', 'success' => 'Berhasil', 'failed' => 'Gagal'];

    protected $fillable = [
        'filename', 'status', 'trigger', 'requested_by', 'size', 'checksum', 'manifest', 'drive_file_id', 'error',
        'started_at', 'finished_at', 'verified_at', 'verify_status', 'verify_error', 'pruned_at',
    ];

    protected function casts(): array
    {
        return [
            'manifest' => 'array',
            'size' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'verified_at' => 'datetime',
            'pruned_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** Backup berhasil yang masih ada di Google Drive. */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('status', 'success')->whereNotNull('drive_file_id')->whereNull('pruned_at');
    }
}
