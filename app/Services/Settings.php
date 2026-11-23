<?php

namespace App\Services;

use App\Models\Setting;
use App\Support\Fields\Field;
use App\Support\Locales;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

class Settings
{
    public const CACHE_KEY = 'kodesign.settings';

    /** @var array<string, array>|null */
    protected ?array $loaded = null;

    /** @var array<string, array> */
    protected array $resolvedCache = [];

    /** Semua grup mentah dari database (di-cache). */
    public function all(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        try {
            $this->loaded = Cache::rememberForever(self::CACHE_KEY, function () {
                return Setting::query()->pluck('value', 'key')
                    ->map(fn ($value) => is_array($value) ? $value : [])
                    ->all();
            });
        } catch (Throwable) {
            // Database belum siap (mis. sebelum migrate) — pakai default.
            $this->loaded = [];
        }

        return $this->loaded;
    }

    /** Nilai mentah satu grup, digabung dengan default. */
    public function raw(string $group): array
    {
        $stored = $this->all()[$group] ?? null;

        return is_array($stored) ? $stored + (SettingsSchema::defaults()[$group] ?? []) : (SettingsSchema::defaults()[$group] ?? []);
    }

    /** Nilai satu grup sesuai bahasa aktif. */
    public function resolved(string $group, ?string $locale = null): array
    {
        $locale ??= Locales::current();
        $key = "{$group}.{$locale}";

        return $this->resolvedCache[$key] ??= Field::resolveAll(SettingsSchema::fields($group), $this->raw($group), $locale);
    }

    public function get(string $path, mixed $default = null): mixed
    {
        [$group, $key] = array_pad(explode('.', $path, 2), 2, null);
        $values = $this->resolved($group);

        return $key === null ? $values : data_get($values, $key, $default);
    }

    public function put(string $group, array $value): void
    {
        Setting::query()->updateOrCreate(['key' => $group], ['value' => $value]);
        $this->flush();
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->loaded = null;
        $this->resolvedCache = [];
    }

    // ---------------------------------------------------------------- helpers untuk view

    public function siteName(): string
    {
        return (string) ($this->get('general.site_name') ?: config('app.name', 'kodesign'));
    }

    /** URL logo (terang/gelap) atau null bila tidak ada → tampilkan wordmark. */
    public function logoUrl(bool $dark = false): ?string
    {
        $uploaded = $this->get($dark ? 'general.logo_dark' : 'general.logo');

        if ($uploaded) {
            return upload_url($uploaded);
        }

        $file = config($dark ? 'kodesign.logo_dark' : 'kodesign.logo');

        if ($file && is_file(public_path($file))) {
            return asset($file).'?v='.filemtime(public_path($file));
        }

        return $dark ? $this->logoUrl(false) : null;
    }

    /** @return array<string, string> network => url */
    public function socialLinks(): array
    {
        return array_filter($this->resolved('social'), fn ($url) => is_string($url) && $url !== '');
    }

    public function brandColor(): string
    {
        $color = $this->get('theme.brand_color');

        return is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? strtolower($color) : '#2563eb';
    }

    /** Warna teks yang kontras di atas warna brand (hitam/putih). */
    public function brandForeground(): string
    {
        [$r, $g, $b] = sscanf($this->brandColor(), '#%02x%02x%02x');

        $channel = function (int $c): float {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };

        $luminance = 0.2126 * $channel($r) + 0.7152 * $channel($g) + 0.0722 * $channel($b);

        return $luminance > 0.45 ? '#0a0a0a' : '#ffffff';
    }

    public function font(): array
    {
        $key = $this->get('theme.font');
        $key = array_key_exists((string) $key, SettingsSchema::FONTS) ? $key : 'plus-jakarta-sans';

        return ['key' => $key, 'name' => SettingsSchema::FONTS[$key]];
    }

    public function radius(): array
    {
        return match ($this->get('theme.radius')) {
            'sharp' => ['card' => '0.5rem', 'button' => '0.5rem', 'media' => '0.375rem'],
            'round' => ['card' => '1.75rem', 'button' => '9999px', 'media' => '1.25rem'],
            default => ['card' => '1.25rem', 'button' => '9999px', 'media' => '0.875rem'],
        };
    }

    public function defaultMode(): string
    {
        $mode = $this->get('theme.default_mode');

        return in_array($mode, ['system', 'light', 'dark'], true) ? $mode : 'system';
    }

    public function copyright(): string
    {
        $text = (string) $this->get('footer.copyright');

        return str_replace('{year}', (string) now()->year, $text ?: '© {year} '.$this->siteName());
    }

    public function exists(): bool
    {
        try {
            return Schema::hasTable('settings');
        } catch (Throwable) {
            return false;
        }
    }
}
