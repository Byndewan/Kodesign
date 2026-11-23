<?php

namespace App\Admin\Forms;

use App\Enums\ProjectStatus;
use App\Support\Fields\Field;

class ProjectForm
{
    /** @return list<Field> */
    public static function main(): array
    {
        return [
            Field::text('title', 'Judul project')->translatable()->required()->max(150),
            Field::text('slug', 'Slug URL')->max(120)->half()->placeholder('otomatis dari judul')
                ->help('Dipakai di URL: /projects/slug'),
            Field::text('category', 'Kategori')->translatable()->max(80)->half()->placeholder('Web App, Mobile, Branding…'),
            Field::textarea('summary', 'Ringkasan')->translatable()->max(300)->rows(2)
                ->help('Tampil di kartu project (1–2 kalimat).'),
            Field::richtext('description', 'Deskripsi lengkap')->translatable(),
            Field::image('cover', 'Gambar cover')->help('Rasio ideal 16:10, minimal lebar 1600px.'),
            Field::gallery('gallery', 'Galeri'),
        ];
    }

    /** @return list<Field> */
    public static function sidebar(): array
    {
        return [
            Field::select('status', ProjectStatus::adminOptions(), 'Status'),
            Field::number('progress', 'Progres (%)')->min(0)->max(100)->default(0)
                ->help('Status Done otomatis tampil 100%.'),
            Field::toggle('is_published', 'Tampilkan di situs')->default(true),
            Field::toggle('is_featured', 'Project unggulan'),
            Field::text('client', 'Klien')->max(150),
            Field::number('year', 'Tahun')->min(1990)->max(2100),
            Field::date('started_at', 'Mulai'),
            Field::date('finished_at', 'Selesai'),
            Field::tags('tech_stack', 'Teknologi')->placeholder('Laravel, Vue, Figma')
                ->help('Pisahkan dengan koma.'),
            Field::url('live_url', 'Link website')->placeholder('https://'),
            Field::url('repo_url', 'Link repository')->placeholder('https://'),
        ];
    }

    /** @return list<Field> */
    public static function all(): array
    {
        return [...static::main(), ...static::sidebar()];
    }
}
