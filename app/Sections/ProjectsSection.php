<?php

namespace App\Sections;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\Section;
use App\Support\Fields\Field;

class ProjectsSection extends SectionType
{
    public function key(): string
    {
        return 'projects';
    }

    public function name(): string
    {
        return 'Projects';
    }

    public function description(): string
    {
        return 'Menampilkan project dari menu Projects, dengan filter status Ongoing / On Test / Done.';
    }

    public function icon(): string
    {
        return 'folder';
    }

    public function variants(): array
    {
        return [
            'default' => 'Grid kartu',
            'list' => 'List besar',
        ];
    }

    public function fields(): array
    {
        return [
            Field::text('eyebrow', 'Label kecil')->translatable()->max(60)->half(),
            Field::select('columns', ['3' => '3 kolom', '2' => '2 kolom'], 'Kolom (variant grid)')->half(),
            Field::textarea('title', 'Judul')->translatable()->max(200)->rows(2),
            Field::textarea('subtitle', 'Deskripsi')->translatable()->max(400),
            Field::checkboxes('statuses', ProjectStatus::adminOptions(), 'Status yang ditampilkan')
                ->default(ProjectStatus::values())
                ->help('Kosongkan untuk menampilkan semua status.'),
            Field::number('limit', 'Jumlah maksimal')->min(1)->max(24)->default(6)->half(),
            Field::toggle('show_filter', 'Tampilkan tab filter status')->default(true)->half(),
            Field::toggle('featured_only', 'Hanya project unggulan')->half(),
            Field::toggle('show_all_link', 'Tampilkan tombol "Lihat semua"')->default(true)->half(),
        ];
    }

    public function defaults(): array
    {
        return [
            'eyebrow' => ['id' => 'Portfolio', 'en' => 'Portfolio'],
            'title' => ['id' => 'Project pilihan', 'en' => 'Selected projects'],
            'subtitle' => [
                'id' => 'Sebagian karya kami — yang sudah rilis, sedang dikerjakan, maupun dalam tahap uji.',
                'en' => 'Some of our work — launched, in progress, and currently being tested.',
            ],
            'statuses' => ProjectStatus::values(),
            'limit' => 6,
            'columns' => '3',
            'show_filter' => true,
            'featured_only' => false,
            'show_all_link' => true,
        ];
    }

    public function settingsDefaults(): array
    {
        return ['anchor' => 'projects'];
    }

    public function data(Section $section, array $content): array
    {
        $statuses = $content['statuses'] ?: ProjectStatus::values();
        $limit = max(1, min(24, (int) ($content['limit'] ?: 6)));

        $projects = Project::query()
            ->published()
            ->whereIn('status', $statuses)
            ->when($content['featured_only'], fn ($q) => $q->where('is_featured', true))
            ->ordered()
            ->limit($limit)
            ->get();

        // Tab filter hanya untuk status yang benar-benar punya project.
        $filters = [];

        foreach (ProjectStatus::cases() as $status) {
            $count = $projects->filter(fn (Project $p) => $p->status === $status)->count();

            if ($count > 0) {
                $filters[$status->value] = ['label' => $status->label(), 'count' => $count];
            }
        }

        return [
            'projects' => $projects,
            'filters' => $filters,
            'showFilter' => $content['show_filter'] && count($filters) > 1,
        ];
    }
}
