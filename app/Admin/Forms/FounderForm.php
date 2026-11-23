<?php

namespace App\Admin\Forms;

use App\Models\Founder;
use App\Support\Fields\Field;

class FounderForm
{
    /** @return list<Field> */
    public static function main(): array
    {
        return [
            Field::text('name', 'Nama')->required()->max(150)->half(),
            Field::text('role', 'Peran / jabatan')->translatable()->max(100)->half(),
            Field::textarea('bio', 'Bio')->translatable()->max(2000)->rows(5),
            Field::textarea('quote', 'Kutipan (opsional)')->translatable()->max(300)->rows(2)
                ->help('Tampil di variant "Profil detail".'),
            Field::image('photo', 'Foto')->help('Rasio ideal 4:5 (portrait).'),
        ];
    }

    /** @return list<Field> */
    public static function sidebar(): array
    {
        $socials = [];

        foreach (Founder::SOCIALS as $key => $label) {
            $socials[] = $key === 'email'
                ? Field::email($key, $label)
                : Field::url($key, $label)->placeholder('https://');
        }

        return [
            Field::toggle('is_visible', 'Tampilkan di situs')->default(true),
            Field::group('socials', $socials, 'Sosial media'),
        ];
    }

    /** @return list<Field> */
    public static function all(): array
    {
        return [...static::main(), ...static::sidebar()];
    }
}
