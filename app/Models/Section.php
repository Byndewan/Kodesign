<?php

namespace App\Models;

use App\Models\Concerns\BumpsContentVersion;
use App\Sections\SectionRegistry;
use App\Sections\SectionSettings;
use App\Sections\SectionType;
use App\Support\Fields\Field;
use App\Support\Locales;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Section extends Model
{
    use BumpsContentVersion;

    protected $fillable = ['page_id', 'type', 'variant', 'label', 'content', 'settings', 'sort_order', 'is_visible'];

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'settings' => 'array',
            'is_visible' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function definition(): ?SectionType
    {
        return app(SectionRegistry::class)->find($this->type);
    }

    /** Konten mentah + default dari tipe section (untuk key yang belum pernah disimpan). */
    public function rawContent(): array
    {
        $definition = $this->definition();
        $content = is_array($this->content) ? $this->content : [];

        return $definition ? $content + $definition->defaults() : $content;
    }

    /** Konten yang sudah diterjemahkan ke locale aktif, siap dipakai di view. */
    public function resolvedContent(?string $locale = null): array
    {
        $definition = $this->definition();

        if (! $definition) {
            return [];
        }

        return Field::resolveAll($definition->fields(), $this->rawContent(), $locale ?? Locales::current());
    }

    public function rawSettings(): array
    {
        $settings = is_array($this->settings) ? $this->settings : [];

        return $settings + ($this->definition()?->settingsDefaults() ?? []);
    }

    public function resolvedSettings(): array
    {
        return SectionSettings::resolve($this->rawSettings());
    }

    public function resolvedVariant(): string
    {
        $definition = $this->definition();

        return $definition && $definition->hasVariant((string) $this->variant) ? $this->variant : 'default';
    }

    /** Nama yang tampil di admin. */
    public function displayName(): string
    {
        return $this->label ?: ($this->definition()?->name() ?? ucfirst((string) $this->type));
    }
}
