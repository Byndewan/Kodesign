<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer as SymfonySanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Membersihkan HTML dari rich text editor. Hanya tag format dasar yang diizinkan,
 * sehingga konten CMS aman dirender dengan {!! !!}.
 */
class HtmlSanitizer
{
    private static ?SymfonySanitizer $instance = null;

    public static function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $clean = trim(static::instance()->sanitize($html));

        // Editor kosong menghasilkan "<p></p>" — anggap kosong.
        if (trim(strip_tags($clean)) === '' && ! str_contains($clean, '<hr')) {
            return '';
        }

        return $clean;
    }

    private static function instance(): SymfonySanitizer
    {
        if (static::$instance) {
            return static::$instance;
        }

        $config = (new HtmlSanitizerConfig)
            ->withMaxInputLength(200_000)
            ->allowLinkSchemes(['http', 'https', 'mailto', 'tel'])
            ->allowRelativeLinks()
            ->forceAttribute('a', 'rel', 'noopener noreferrer');

        foreach (['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'blockquote', 'code', 'pre', 'hr'] as $tag) {
            $config = $config->allowElement($tag);
        }

        $config = $config->allowElement('a', ['href', 'target']);

        return static::$instance = new SymfonySanitizer($config);
    }
}
