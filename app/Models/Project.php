<?php

namespace App\Models;

use App\Enums\ProjectStatus;
use App\Models\Concerns\BumpsContentVersion;
use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    use BumpsContentVersion, HasTranslations;

    protected array $translatable = ['title', 'summary', 'description', 'category'];

    protected $fillable = [
        'title', 'slug', 'summary', 'description', 'status', 'progress', 'client', 'category', 'tech_stack',
        'year', 'started_at', 'finished_at', 'live_url', 'repo_url', 'cover', 'gallery',
        'is_featured', 'is_published', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'progress' => 'integer',
            'tech_stack' => 'array',
            'gallery' => 'array',
            'year' => 'integer',
            'started_at' => 'date',
            'finished_at' => 'date',
            'is_featured' => 'boolean',
            'is_published' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function testimonials(): HasMany
    {
        return $this->hasMany(Testimonial::class);
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderByDesc('id');
    }

    /** @return list<string> */
    public function techList(): array
    {
        return array_values(array_filter((array) $this->tech_stack, 'is_string'));
    }

    /** @return list<string> */
    public function galleryList(): array
    {
        return array_values(array_filter((array) $this->gallery, 'is_string'));
    }

    /** Progress yang ditampilkan: Done selalu 100%. */
    public function displayProgress(): int
    {
        if ($this->status === ProjectStatus::Done) {
            return 100;
        }

        return max(0, min(100, (int) $this->progress));
    }

    public function url(?string $locale = null): string
    {
        return route('projects.show', ($locale ? ['locale' => $locale] : []) + ['slug' => $this->slug]);
    }
}
