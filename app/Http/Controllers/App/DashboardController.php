<?php

namespace App\Http\Controllers\App;

use App\Enums\ClientProjectStatus;
use App\Enums\LeadStage;
use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ClientProject;
use App\Models\Lead;
use App\Models\ProjectRequest;
use App\Support\Present;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $openLeads = Lead::query()->open();

        $stageCounts = Lead::query()->toBase()->selectRaw('stage, count(*) as total, sum(estimated_value) as value')
            ->groupBy('stage')->get()->keyBy('stage');

        $pipeline = array_map(fn (LeadStage $stage) => $stage->toArray() + [
            'count' => (int) ($stageCounts[$stage->value]->total ?? 0),
            'value' => (int) ($stageCounts[$stage->value]->value ?? 0),
        ], array_filter(LeadStage::cases(), fn (LeadStage $s) => $s->isOpen()));

        return Inertia::render('App/Dashboard', [
            'stats' => [
                'active_projects' => ClientProject::query()->active()->count(),
                'done_this_month' => ClientProject::query()->where('status', ClientProjectStatus::Done->value)->where('finished_at', '>=', now()->startOfMonth())->count(),
                'open_leads' => (clone $openLeads)->count(),
                'pipeline_value' => (int) (clone $openLeads)->sum('estimated_value'),
                'open_requests' => ProjectRequest::query()->whereHas('project')->whereIn('status', [RequestStatus::Open->value, RequestStatus::Reviewing->value, RequestStatus::InProgress->value])->count(),
                'won_this_month' => Lead::query()->where('stage', LeadStage::Won->value)->where('won_at', '>=', now()->startOfMonth())->count(),
            ],
            'pipeline' => array_values($pipeline),
            'deadlines' => ClientProject::query()->active()->with('client')->whereNotNull('due_date')
                ->where('due_date', '<=', now()->addDays(14))->orderBy('due_date')->limit(8)->get()
                ->map(fn (ClientProject $p) => Present::projectSummary($p))->all(),
            'followUps' => Lead::query()->open()->whereNotNull('next_follow_up_at')->where('next_follow_up_at', '<=', now()->addDay())
                ->orderBy('next_follow_up_at')->limit(8)->get()->map(fn (Lead $l) => Present::lead($l))->all(),
            'activities' => Activity::query()->with(['causer', 'project:id,code,title', 'lead:id,name'])->latest('id')->limit(15)->get()
                ->map(fn (Activity $a) => $a->toTimeline() + [
                    'project' => $a->project ? ['code' => $a->project->code, 'title' => $a->project->title] : null,
                    'lead' => $a->lead_id ? ['id' => $a->lead_id, 'name' => $a->getRelation('lead')?->name] : null,
                ])->all(),
        ]);
    }
}
