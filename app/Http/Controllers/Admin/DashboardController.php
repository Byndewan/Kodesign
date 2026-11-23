<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProjectStatus;
use App\Http\Controllers\Controller;
use App\Models\ChatConversation;
use App\Models\ContactMessage;
use App\Models\Founder;
use App\Models\Page;
use App\Models\Project;
use App\Models\Testimonial;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $statusCounts = Project::query()->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $projectStats = [];

        foreach (ProjectStatus::cases() as $status) {
            $projectStats[$status->value] = ['label' => $status->adminLabel(), 'count' => (int) ($statusCounts[$status->value] ?? 0)];
        }

        $home = Page::query()->where('is_home', true)->first();

        return Inertia::render('Cms/Dashboard', [
            'projectStats' => array_values(array_map(fn ($stat, $key) => $stat + ['value' => $key], $projectStats, array_keys($projectStats))),
            'projectTotal' => array_sum(array_column($projectStats, 'count')),
            'testimonialCount' => Testimonial::query()->count(),
            'founderCount' => Founder::query()->count(),
            'pageCount' => Page::query()->count(),
            'unreadCount' => ContactMessage::query()->unread()->count(),
            'unreadChatCount' => ChatConversation::query()->unreadForAdmin()->count(),
            'recentMessages' => ContactMessage::query()->latest()->limit(5)->get()->map(fn ($m) => [
                'id' => $m->id, 'name' => $m->name, 'subject' => $m->subject, 'read' => $m->isRead(), 'created_at' => $m->created_at?->toIso8601String(),
            ])->all(),
            'recentProjects' => Project::query()->latest('updated_at')->limit(5)->get()->map(fn ($p) => [
                'id' => $p->id, 'title' => $p->title, 'status' => $p->status->adminLabel(), 'published' => (bool) $p->is_published, 'updated_at' => $p->updated_at?->toIso8601String(),
            ])->all(),
            'home' => $home ? ['id' => $home->id, 'title' => $home->title, 'published' => $home->isPublished()] : null,
        ]);
    }
}
