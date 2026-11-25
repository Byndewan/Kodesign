<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Satu kejadian error. Kolom "code" adalah kode referensi yang dilihat pengguna. */
class ErrorReport extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'error_group_id', 'code', 'area', 'status', 'method', 'url', 'route',
        'actor_type', 'actor_id', 'actor_name', 'ip', 'user_agent', 'input', 'context', 'trace', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => 'integer',
            'input' => 'array',
            'context' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ErrorGroup::class, 'error_group_id');
    }

    public function actor(): MorphTo
    {
        return $this->morphTo();
    }
}
