<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Satu jenis error (kelas exception + lokasi kode yang sama) beserta status penanganannya. */
class ErrorGroup extends Model
{
    public const STATUSES = [
        'new' => 'Baru',
        'investigating' => 'Diselidiki',
        'resolved' => 'Selesai',
        'ignored' => 'Diabaikan',
    ];

    public const AREAS = [
        'portal' => 'Portal klien',
        'app' => 'Panel tim',
        'public' => 'Situs publik',
        'queue' => 'Proses latar (queue)',
        'console' => 'Perintah terjadwal',
    ];

    protected $fillable = [
        'fingerprint', 'area', 'exception', 'message', 'file', 'line', 'occurrences',
        'first_seen_at', 'last_seen_at', 'status', 'note', 'resolved_by', 'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'line' => 'integer',
            'occurrences' => 'integer',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function reports(): HasMany
    {
        return $this->hasMany(ErrorReport::class)->latest('id');
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /** Nama kelas tanpa namespace, mis. "QueryException". */
    public function shortException(): string
    {
        // Error JavaScript dari browser disimpan sebagai Browser\TypeError → "TypeError (browser)".
        return str_starts_with($this->exception, 'Browser\\')
            ? class_basename($this->exception).' (browser)'
            : class_basename($this->exception);
    }
}
