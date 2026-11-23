<?php

namespace App\Sections;

use App\Support\Fields\Field;
use App\Support\Locales;

/**
 * Opsi style yang sama untuk semua section. Nilainya berupa preset (bukan CSS bebas)
 * agar tampilan tetap konsisten walau tiap section bisa berbeda.
 */
class SectionSettings
{
    public const BACKGROUNDS = [
        'default' => 'Default',
        'muted' => 'Abu lembut',
        'brand-soft' => 'Brand lembut',
        'brand' => 'Brand solid',
        'dark' => 'Gelap',
        'image' => 'Gambar',
    ];

    public const SPACING = [
        'none' => 'Tanpa jarak',
        'sm' => 'Kecil',
        'md' => 'Sedang',
        'lg' => 'Besar',
        'xl' => 'Sangat besar',
    ];

    public const CONTAINERS = [
        'default' => 'Normal',
        'narrow' => 'Sempit',
        'wide' => 'Lebar',
        'full' => 'Penuh',
    ];

    private const BG_CLASSES = [
        'default' => 'bg-bg',
        'muted' => 'bg-surface',
        'brand-soft' => 'tone-brand-soft',
        'brand' => 'tone-brand',
        'dark' => 'tone-dark',
        'image' => 'tone-dark tone-image',
    ];

    private const TOP = [
        'none' => 'pt-0',
        'sm' => 'pt-10 md:pt-14',
        'md' => 'pt-14 md:pt-20',
        'lg' => 'pt-20 md:pt-28',
        'xl' => 'pt-24 md:pt-40',
    ];

    private const BOTTOM = [
        'none' => 'pb-0',
        'sm' => 'pb-10 md:pb-14',
        'md' => 'pb-14 md:pb-20',
        'lg' => 'pb-20 md:pb-28',
        'xl' => 'pb-24 md:pb-40',
    ];

    private const CONTAINER_CLASSES = [
        'default' => 'max-w-6xl',
        'narrow' => 'max-w-3xl',
        'wide' => 'max-w-7xl',
        'full' => 'max-w-none',
    ];

    private const VISIBILITY = [
        'all' => '',
        'desktop' => 'hidden md:block',
        'mobile' => 'md:hidden',
    ];

    private const OVERLAY = [
        'light' => 'bg-black/35',
        'medium' => 'bg-black/55',
        'strong' => 'bg-black/75',
    ];

    /** @return list<Field> */
    public static function fields(): array
    {
        return [
            Field::select('background', self::BACKGROUNDS, 'Latar belakang')->half(),
            Field::select('container', self::CONTAINERS, 'Lebar konten')->half(),
            Field::image('background_image', 'Gambar latar')->showWhen('background', 'image'),
            Field::select('overlay', ['medium' => 'Sedang', 'light' => 'Tipis', 'strong' => 'Pekat'], 'Overlay gambar')
                ->showWhen('background', 'image')->half(),
            Field::select('spacing_top', self::SPACING, 'Jarak atas')->default('lg')->half(),
            Field::select('spacing_bottom', self::SPACING, 'Jarak bawah')->default('lg')->half(),
            Field::select('align', ['left' => 'Rata kiri', 'center' => 'Tengah'], 'Perataan judul')->half(),
            Field::select('visibility', ['all' => 'Semua perangkat', 'desktop' => 'Desktop saja', 'mobile' => 'Mobile saja'], 'Tampil di')->half(),
            Field::toggle('animate', 'Animasi muncul saat scroll')->default(true)->half(),
            Field::text('anchor', 'Anchor ID')->max(50)->regex('/^[a-z0-9-]*$/')->half()
                ->help('Huruf kecil, angka, strip. Dipakai untuk link menu, contoh: #about'),
        ];
    }

    public static function normalize(array $input): array
    {
        return Field::normalizeAll(static::fields(), $input);
    }

    /** Settings siap pakai + class CSS hasil preset. */
    public static function resolve(array $raw): array
    {
        $s = Field::resolveAll(static::fields(), $raw, Locales::current());

        if ($s['background'] === 'image' && empty($s['background_image'])) {
            $s['background'] = 'dark';
        }

        $s['section_class'] = trim(implode(' ', [
            self::BG_CLASSES[$s['background']] ?? 'bg-bg',
            self::TOP[$s['spacing_top']] ?? self::TOP['lg'],
            self::BOTTOM[$s['spacing_bottom']] ?? self::BOTTOM['lg'],
            self::VISIBILITY[$s['visibility']] ?? '',
        ]));
        $s['container_class'] = self::CONTAINER_CLASSES[$s['container']] ?? self::CONTAINER_CLASSES['default'];
        $s['overlay_class'] = self::OVERLAY[$s['overlay']] ?? self::OVERLAY['medium'];
        $s['centered'] = $s['align'] === 'center';

        return $s;
    }
}
