<?php

namespace App\Http\Controllers\Portal;

use App\Enums\ClientProjectStatus;
use App\Enums\MilestoneStatus;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Models\ClientProject;
use App\Models\Invoice;
use App\Models\ProjectMilestone;
use App\Models\ProjectUpdate;
use App\Support\Present;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $client = $request->user('client');

        $projects = ClientProject::query()
            ->where('client_id', $client->id)
            ->withCount(['requests as open_requests_count' => fn ($q) => $q->whereNotIn('status', [RequestStatus::Done->value, RequestStatus::Rejected->value])])
            ->orderByRaw("case when status in ('done', 'cancelled') then 1 else 0 end")
            ->latest('updated_at')
            ->get();

        $projectIds = $projects->pluck('id');

        $awaiting = ProjectMilestone::query()->with('project:id,code,title')
            ->whereIn('client_project_id', $projectIds)
            ->where('status', MilestoneStatus::Review->value)
            ->get()
            ->map(fn (ProjectMilestone $m) => ['id' => $m->id, 'title' => $m->title, 'project' => ['code' => $m->project->code, 'title' => $m->project->title]])
            ->all();

        $updates = ProjectUpdate::query()->with(['project:id,code,title', 'user:id,name'])
            ->whereIn('client_project_id', $projectIds)
            ->where('visible_to_client', true)
            ->latest('id')->limit(6)->get()
            ->map(fn (ProjectUpdate $u) => Present::update($u, true) + ['project' => ['code' => $u->project->code, 'title' => $u->project->title]])
            ->all();

        return Inertia::render('Portal/Dashboard', [
            'projects' => $projects->map(fn (ClientProject $p) => Present::projectSummary($p, true))->all(),
            'awaiting' => $awaiting,
            'updates' => $updates,
            'stats' => [
                'active' => $projects->filter(fn ($p) => $p->status->isActive())->count(),
                // Hanya yang benar-benar selesai (project dibatalkan tidak dihitung "Selesai").
                'done' => $projects->filter(fn ($p) => $p->status === ClientProjectStatus::Done)->count(),
                'open_requests' => (int) $projects->sum('open_requests_count'),
                'awaiting' => count($awaiting),
            ],
            // Ringkasan tagihan terbuka (invoice terbit yang belum lunas).
            'billing' => fn () => [
                'outstanding' => (int) Invoice::query()->where('client_id', $request->user('client')->id)->outstanding()->sum(DB::raw('total - amount_paid')),
                'overdue_count' => Invoice::query()->where('client_id', $request->user('client')->id)->overdue()->count(),
                'open_count' => Invoice::query()->where('client_id', $request->user('client')->id)->outstanding()->count(),
            ],
        ]);
    }
}
