<?php

namespace App\Admin\Forms;

use App\Models\Project;
use App\Support\Fields\Field;

class TestimonialForm
{
    /** @return list<Field> */
    public static function main(): array
    {
        return [
            Field::text('name', 'Nama')->required()->max(150)->half(),
            Field::text('company', 'Perusahaan')->max(150)->half(),
            Field::text('role', 'Jabatan')->translatable()->max(100),
            Field::textarea('quote', 'Testimoni')->translatable()->required()->max(1000)->rows(4),
            Field::image('avatar', 'Foto')->help('Rasio 1:1.'),
        ];
    }

    /** @return list<Field> */
    public static function sidebar(): array
    {
        $projects = ['' => '— Tidak terkait project —'];

        foreach (Project::query()->ordered()->get(['id', 'title']) as $project) {
            $projects[(string) $project->id] = $project->title ?: '#'.$project->id;
        }

        return [
            Field::select('rating', ['' => 'Tanpa rating', '5' => '★★★★★ (5)', '4' => '★★★★ (4)', '3' => '★★★ (3)', '2' => '★★ (2)', '1' => '★ (1)'], 'Rating'),
            Field::select('project_id', $projects, 'Project terkait')
                ->help('Testimoni akan tampil juga di halaman detail project.'),
            Field::toggle('is_visible', 'Tampilkan di situs')->default(true),
            Field::toggle('is_featured', 'Testimoni unggulan'),
        ];
    }

    /** @return list<Field> */
    public static function all(): array
    {
        return [...static::main(), ...static::sidebar()];
    }
}
