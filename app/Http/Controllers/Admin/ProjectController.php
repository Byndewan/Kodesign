<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Forms\ProjectForm;
use App\Enums\ProjectStatus;
use App\Http\Controllers\Admin\Concerns\RendersCmsForms;
use App\Http\Controllers\Admin\Concerns\ReordersRecords;
use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Support\Locales;
use App\Support\Slug;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    use RendersCmsForms, ReordersRecords;

    public function index(Request $request): Response
    {
        $status = ProjectStatus::tryFrom((string) $request->query('status'));
        $search = trim((string) $request->query('q'));

        $projects = Project::query()
            ->when($status, fn ($q) => $q->where('status', $status->value))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('title', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('client', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('slug', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->ordered()
            ->get();

        $counts = Project::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('Cms/Projects/Index', [
            'projects' => $projects->map(fn (Project $p) => [
                'id' => $p->id,
                'title' => $p->title,
                'slug' => $p->slug,
                'client' => $p->client,
                'status' => ['value' => $p->status->value, 'label' => $p->status->adminLabel()],
                'cover' => upload_url($p->cover),
                'is_published' => (bool) $p->is_published,
                'is_featured' => (bool) $p->is_featured,
                'url' => $p->is_published ? $p->url() : null,
                'updated_at' => $p->updated_at?->toIso8601String(),
            ])->all(),
            'status' => $status?->value,
            'search' => $search,
            'canReorder' => ! $status && $search === '',
            'statuses' => array_map(fn (ProjectStatus $st) => ['value' => $st->value, 'label' => $st->adminLabel(), 'count' => (int) ($counts[$st->value] ?? 0)], ProjectStatus::cases()),
            'total' => (int) $counts->sum(),
        ]);
    }

    public function create(): Response
    {
        return $this->cmsForm('projects', 'Project portfolio baru', null, ProjectForm::main(), ProjectForm::sidebar(), [
            'index' => route('admin.projects.index'),
            'store' => route('admin.projects.store'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $project = Project::query()->create($this->validateProject($request));

        return redirect()->route('admin.projects.edit', $project)->with('status', 'Project dibuat.');
    }

    public function edit(Project $project): Response
    {
        return $this->cmsForm('projects', 'Edit project portfolio', $project, ProjectForm::main(), ProjectForm::sidebar(), [
            'index' => route('admin.projects.index'),
            'update' => route('admin.projects.update', $project),
            'destroy' => route('admin.projects.destroy', $project),
            'view' => $project->is_published ? $project->url() : null,
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $project->update($this->validateProject($request, $project));

        return redirect()->route('admin.projects.edit', $project)->with('status', 'Project disimpan.');
    }

    public function destroy(Project $project): RedirectResponse
    {
        $project->delete();

        return redirect()->route('admin.projects.index')->with('status', 'Project dihapus.');
    }

    public function reorder(Request $request): JsonResponse
    {
        return $this->applyOrder($request, Project::query());
    }

    protected function validateProject(Request $request, ?Project $project = null): array
    {
        if (trim((string) $request->input('slug')) === '') {
            $title = Locales::pick($request->input('title'), Locales::default());
            $request->merge(['slug' => Slug::unique(Project::class, Slug::from($title) ?: 'project', $project?->id)]);
        }

        $data = $this->validateFields($request, ProjectForm::all(), [
            'slug' => ['required', 'string', 'max:120', 'regex:'.Slug::PATTERN, Rule::unique('projects', 'slug')->ignore($project?->id)],
            'status' => ['required', Rule::in(ProjectStatus::values())],
            'live_url' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            'repo_url' => ['nullable', 'string', 'max:2048', 'url:http,https'],
            'finished_at' => array_values(array_filter([
                'nullable', 'date',
                $request->filled('started_at') ? 'after_or_equal:started_at' : null,
            ])),
        ]);

        $data['slug'] = (string) $request->input('slug');
        $data['progress'] = max(0, min(100, (int) ($data['progress'] ?? 0)));

        return $data;
    }
}
