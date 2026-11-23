<?php

namespace App\Models;

use App\Models\Concerns\BumpsContentVersion;
use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Testimonial extends Model
{
    use BumpsContentVersion, HasTranslations;

    protected array $translatable = ['role', 'quote'];

    protected $fillable = [
        'name', 'role', 'company', 'quote', 'rating', 'avatar', 'project_id', 'is_featured', 'is_visible', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'is_featured' => 'boolean',
            'is_visible' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function scopeVisible(Builder $query): void
    {
        $query->where('is_visible', true);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderByDesc('id');
    }

    /** "Role, Company" atau salah satunya. */
    public function byline(): string
    {
        return implode(', ', array_filter([$this->role, $this->company]));
    }
}
