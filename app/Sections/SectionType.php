<?php

namespace App\Sections;

use App\Models\Section;
use App\Support\Fields\Field;

/**
 * Base class untuk semua tipe section.
 *
 * Membuat section baru:
 *  1. Buat class turunan ini di app/Sections
 *  2. Buat view resources/views/sections/{key}/default.blade.php (+ variant lain bila perlu)
 *  3. Daftarkan class di config/kodesign.php → 'sections'
 */
abstract class SectionType
{
    /** Key unik, juga nama folder view. */
    abstract public function key(): string;

    /** Nama yang tampil di admin. */
    abstract public function name(): string;

    /** @return list<Field> */
    abstract public function fields(): array;

    public function description(): string
    {
        return '';
    }

    public function icon(): string
    {
        return 'layers';
    }

    /** @return array<string, string> key variant => label */
    public function variants(): array
    {
        return ['default' => 'Default'];
    }

    /** Konten awal saat section dibuat (format mentah, multi-bahasa). */
    public function defaults(): array
    {
        return [];
    }

    /** Override default style umum (lihat SectionSettings). */
    public function settingsDefaults(): array
    {
        return [];
    }

    /**
     * Data tambahan untuk view (mis. query project).
     *
     * @param  array<string, mixed>  $content  konten yang sudah di-resolve
     */
    public function data(Section $section, array $content): array
    {
        return [];
    }

    public function hasVariant(string $variant): bool
    {
        return array_key_exists($variant, $this->variants());
    }

    public function view(string $variant): string
    {
        $view = "sections.{$this->key()}.{$variant}";

        return view()->exists($view) ? $view : "sections.{$this->key()}.default";
    }

    /** Konten awal yang sudah dinormalisasi lewat schema (untuk section baru). */
    public function initialContent(): array
    {
        return Field::normalizeAll($this->fields(), $this->defaults());
    }

    public function initialSettings(): array
    {
        return SectionSettings::normalize($this->settingsDefaults());
    }
}
