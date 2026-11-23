<?php

namespace App\Http\Controllers;

use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProjectController extends Controller
{
    public function index(Request $request): View
    {
        $status = ProjectStatus::tryFrom((string) $request->query('status'));

        $counts = Project::query()->published()->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total);

        $projects = Project::query()
            ->published()
            ->when($status, fn ($q) => $q->where('status', $status->value))
            ->ordered()
            ->paginate(9)
            ->withQueryString();

        return view('projects.index', [
            'projects' => $projects,
            'status' => $status,
            'counts' => $counts,
            'total' => $counts->sum(),
            'seo' => Seo::make(__('site.projects.title'), __('site.projects.description')),
        ]);
    }

    public function show(string $slug): View
    {
        $project = Project::query()->published()->where('slug', $slug)->firstOrFail();

        $project->load(['testimonials' => fn ($q) => $q->visible()->ordered()]);

        $related = Project::query()
            ->published()
            ->whereKeyNot($project->getKey())
            ->ordered()
            ->limit(3)
            ->get();

        return view('projects.show', [
            'project' => $project,
            'related' => $related,
            'seo' => Seo::make($project->title, $project->summary, $project->cover, 'article'),
        ]);
    }
}
