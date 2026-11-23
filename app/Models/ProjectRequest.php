<?php

namespace App\Models;

use App\Enums\RequestPriority;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Permintaan / revisi dari klien (atau dicatat oleh tim). */
class ProjectRequest extends Model
{
    protected $fillable = ['client_project_id', 'number', 'title', 'description', 'type', 'priority', 'status', 'author_type', 'author_id', 'resolved_at'];

    protected function casts(): array
    {
        return [
            'type' => RequestType::class,
            'priority' => RequestPriority::class,
            'status' => RequestStatus::class,
            'number' => 'integer',
            'resolved_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function author(): MorphTo
    {
        return $this->morphTo();
    }

    public function comments(): HasMany
    {
        return $this->hasMany(ProjectRequestComment::class)->orderBy('id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(ProjectFile::class)->orderBy('id');
    }

    public static function nextNumber(int $projectId): int
    {
        return (int) static::query()->where('client_project_id', $projectId)->max('number') + 1;
    }
}
