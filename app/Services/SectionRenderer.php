<?php

namespace App\Services;

use App\Models\Section;
use App\Support\ContentCache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Merender satu section ke HTML.
 *  - Hasil render di-cache (otomatis basi saat konten berubah, lihat ContentCache).
 *  - Di production, section yang error dilewati (dan dicatat ke log) agar halaman tetap tampil.
 */
class SectionRenderer
{
    /** Section berisi form (token CSRF / pesan validasi per pengunjung) tidak boleh di-cache. */
    private const UNCACHEABLE_TYPES = ['contact'];

    public function render(Section $section): string
    {
        if (! $section->definition()) {
            return '';
        }

        if (! $this->cacheable($section)) {
            return $this->renderFresh($section);
        }

        $key = implode('|', ['section', $section->id, $section->updated_at?->getTimestamp(), app()->getLocale(), request()->getSchemeAndHttpHost()]);

        return ContentCache::instance()->remember($key, fn () => $this->renderFresh($section));
    }

    protected function cacheable(Section $section): bool
    {
        return $section->exists
            && ! in_array($section->type, self::UNCACHEABLE_TYPES, true)
            && ! (request()->hasSession() && request()->session()->hasOldInput());
    }

    protected function renderFresh(Section $section): string
    {
        $definition = $section->definition();

        try {
            $content = $section->resolvedContent();
            $style = $section->resolvedSettings();
            $variant = $section->resolvedVariant();

            return view($definition->view($variant), array_merge(
                $definition->data($section, $content),
                [
                    'section' => $section,
                    'content' => $content,
                    'style' => $style,
                    'variant' => $variant,
                ],
            ))->render();
        } catch (Throwable $e) {
            if (config('app.debug')) {
                throw $e;
            }

            Log::error("Gagal merender section #{$section->id} ({$section->type}): {$e->getMessage()}", ['exception' => $e]);

            return '';
        }
    }
}
