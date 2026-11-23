<?php

namespace App\Models\Concerns;

use App\Support\Locales;

/**
 * Menyimpan atribut multi-bahasa sebagai JSON: {"id": "...", "en": "..."}.
 *
 * - $model->title            → teks sesuai locale aktif (fallback ke bahasa lain bila kosong)
 * - $model->getTranslations('title') → array mentah semua bahasa
 * - $model->title = [...]   → set semua bahasa sekaligus
 * - $model->title = 'teks'  → set untuk locale aktif saja
 *
 * Model wajib mendefinisikan: protected array $translatable = [...];
 */
trait HasTranslations
{
    public function initializeHasTranslations(): void
    {
        $this->mergeCasts(array_fill_keys($this->getTranslatableAttributes(), 'array'));
    }

    /** @return list<string> */
    public function getTranslatableAttributes(): array
    {
        return property_exists($this, 'translatable') ? $this->translatable : [];
    }

    public function isTranslatableAttribute(string $key): bool
    {
        return in_array($key, $this->getTranslatableAttributes(), true);
    }

    public function getAttributeValue($key)
    {
        if (! $this->isTranslatableAttribute($key)) {
            return parent::getAttributeValue($key);
        }

        return $this->translate($key);
    }

    public function translate(string $key, ?string $locale = null, bool $useFallback = true): string
    {
        return Locales::pick($this->getTranslations($key), $locale, $useFallback);
    }

    /** @return array<string, string> */
    public function getTranslations(string $key): array
    {
        $value = parent::getAttributeValue($key);

        if (is_string($value) && $value !== '') {
            return [Locales::default() => $value];
        }

        if (! is_array($value)) {
            return [];
        }

        return array_filter($value, fn ($v, $k) => is_string($k) && is_string($v), ARRAY_FILTER_USE_BOTH);
    }

    public function hasTranslation(string $key, string $locale): bool
    {
        return filled($this->getTranslations($key)[$locale] ?? null);
    }

    public function setAttribute($key, $value)
    {
        if ($this->isTranslatableAttribute($key)) {
            if (is_array($value)) {
                $value = Locales::clean($value);
            } elseif ($value !== null) {
                $value = Locales::clean(array_merge(
                    $this->getTranslations($key),
                    [app()->getLocale() => (string) $value],
                ));
            }
        }

        return parent::setAttribute($key, $value);
    }
}
