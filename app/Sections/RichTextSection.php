<?php

namespace App\Sections;

use App\Support\Fields\Field;

class RichTextSection extends SectionType
{
    public function key(): string
    {
        return 'text';
    }

    public function name(): string
    {
        return 'Teks bebas';
    }

    public function description(): string
    {
        return 'Blok artikel / teks panjang dengan format (judul, list, link).';
    }

    public function icon(): string
    {
        return 'file';
    }

    public function fields(): array
    {
        return [
            Field::text('eyebrow', 'Label kecil')->translatable()->max(60),
            Field::textarea('title', 'Judul')->translatable()->max(200)->rows(2),
            Field::richtext('body', 'Isi')->translatable(),
        ];
    }

    public function defaults(): array
    {
        return [
            'title' => ['id' => 'Judul bagian', 'en' => 'Section title'],
            'body' => ['id' => '<p>Tulis konten di sini.</p>', 'en' => '<p>Write your content here.</p>'],
        ];
    }

    public function settingsDefaults(): array
    {
        return ['container' => 'narrow', 'anchor' => ''];
    }
}
