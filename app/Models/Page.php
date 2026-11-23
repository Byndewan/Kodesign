<?php

namespace App\Models;

use App\Models\Concerns\BumpsContentVersion;
use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Page extends Model
{
    use BumpsContentVersion, HasTranslations;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    protected array $translatable = ['title', 'meta_title', 'meta_description'];

    protected $fillable = [
        'title', 'slug', 'is_home', 'status', 'meta_title', 'meta_description', 'og_image', 'show_in_sitemap',
    ];

    protected function casts(): array
    {
        return [
            'is_home' => 'boolean',
            'show_in_sitemap' => 'boolean',
        ];
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class)->orderBy('sort_order')->orderBy('id');
    }

    public function visibleSections(): HasMany
    {
        return $this->sections()->where('is_visible', true);
    }

    public function scopePublished(Builder $query): void
    {
        $query->where('status', self::STATUS_PUBLISHED);
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    public function url(?string $locale = null): string
    {
        $params = $locale ? ['locale' => $locale] : [];

        return $this->is_home
            ? route('home', $params)
            : route('page', $params + ['slug' => $this->slug]);
    }

    /** Jadikan halaman ini satu-satunya halaman Home. */
    public function markAsHome(): void
    {
        static::query()->whereKeyNot($this->getKey())->where('is_home', true)->update(['is_home' => false]);

        if (! $this->is_home) {
            $this->forceFill(['is_home' => true])->save();
        }
    }
}
