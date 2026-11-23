<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Riwayat lengkap (audit trail) untuk project & lead.
 * visible_to_client = tampil di timeline portal klien.
 */
class Activity extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'client_project_id', 'lead_id', 'client_id', 'subject_type', 'subject_id', 'causer_type', 'causer_id',
        'event', 'description', 'properties', 'visible_to_client',
    ];

    protected function casts(): array
    {
        return [
            'properties' => 'array',
            'visible_to_client' => 'boolean',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function causer(): MorphTo
    {
        return $this->morphTo();
    }

    /** Nama pelaku untuk ditampilkan. */
    public function causerName(): string
    {
        return match (true) {
            $this->causer instanceof User => $this->causer->name,
            $this->causer instanceof Client => $this->causer->name,
            default => 'Sistem',
        };
    }

    public function toTimeline(): array
    {
        return [
            'id' => $this->id,
            'event' => $this->event,
            'description' => $this->description,
            'causer' => $this->causerName(),
            'causer_type' => $this->causer instanceof Client ? 'client' : ($this->causer ? 'team' : 'system'),
            'visible_to_client' => $this->visible_to_client,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
