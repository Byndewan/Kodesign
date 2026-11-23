<?php

namespace App\Admin\Forms;

use App\Models\Page;
use App\Support\Fields\Field;

class PageForm
{
    /** @return list<Field> */
    public static function fields(): array
    {
        return [
            Field::text('title', 'Judul halaman')->translatable()->required()->max(120)->half(),
            Field::text('slug', 'Slug URL')->max(120)->half()->placeholder('otomatis dari judul')
                ->help('Huruf kecil, angka, strip. Contoh: services → /id/services'),
            Field::select('status', [Page::STATUS_DRAFT => 'Draft (tersembunyi)', Page::STATUS_PUBLISHED => 'Publish'], 'Status')->half(),
            Field::toggle('is_home', 'Jadikan halaman Home')->half()
                ->help('Hanya satu halaman yang bisa menjadi Home.'),
            Field::toggle('show_in_sitemap', 'Tampilkan di sitemap')->default(true)->half(),
        ];
    }

    /** @return list<Field> */
    public static function seoFields(): array
    {
        return [
            Field::text('meta_title', 'Meta title')->translatable()->max(70)
                ->help('Kosongkan untuk memakai judul halaman.'),
            Field::textarea('meta_description', 'Meta description')->translatable()->max(170)->rows(2),
            Field::image('og_image', 'Gambar share (1200×630)'),
        ];
    }

    /** @return list<Field> */
    public static function all(): array
    {
        return [...static::fields(), ...static::seoFields()];
    }
}
