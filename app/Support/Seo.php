<?php

namespace App\Support;

use App\Services\Settings;
use Illuminate\Support\Str;

class Seo
{
    /**
     * @return array{title: string, description: string, image: ?string, canonical: string, type: string, noindex: bool, alternates: array<string, string>, site_name: string}
     */
    public static function make(
        ?string $title = null,
        ?string $description = null,
        ?string $image = null,
        string $type = 'website',
        bool $noindex = false,
    ): array {
        $settings = app(Settings::class);
        $siteName = $settings->siteName();

        $fullTitle = filled($title)
            ? "{$title} — {$siteName}"
            : ($settings->get('seo.meta_title') ?: $siteName);

        $description = $description ?: $settings->get('seo.meta_description') ?: $settings->get('general.tagline') ?: '';

        $imageUrl = upload_url($image) ?? upload_url($settings->get('seo.og_image')) ?? $settings->logoUrl();

        $alternates = [];

        foreach (Locales::codes() as $code) {
            $alternates[$code] = Str::before(localized_url($code), '?');
        }

        return [
            'title' => Str::limit(trim(strip_tags((string) $fullTitle)), 90),
            'description' => Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) $description))), 170),
            'image' => $imageUrl,
            'canonical' => url()->current(),
            'type' => $type,
            'noindex' => $noindex,
            'alternates' => $alternates,
            'site_name' => $siteName,
        ];
    }
}
