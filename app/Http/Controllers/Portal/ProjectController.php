<?php

namespace App\Http\Controllers\Portal;

use App\Enums\ClientProjectStatus;
use App\Enums\FileCategory;
use App\Enums\RequestPriority;
use App\Enums\RequestType;
use App\Exceptions\ActionNotAllowed;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ClientProject;
use App\Models\ProjectFile;
use App\Models\ProjectMilestone;
use App\Models\ProjectRequest;
use App\Models\ProjectUpdate;
use App\Models\Review;
use App\Services\Business\ProjectService;
use App\Services\Business\ReviewService;
use App\Support\Present;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function __construct(protected ProjectService $projects) {}

    public function show(Request $request, ClientProject $project): Response
    {
        $this->authorizeProject($request, $project);

        $project->load([
            'milestones.tasks',
            // Lampiran permintaan yang disembunyikan tim tidak boleh ikut tampil di portal.
            'requests' => fn ($q) => $q->with(['author', 'comments.author', 'files' => fn ($f) => $f->where('visible_to_client', true)->with('uploader')]),
            'files' => fn ($q) => $q->where('visible_to_client', true)->whereNull('project_request_id')->with('uploader'),
            'updates' => fn ($q) => $q->where('visible_to_client', true)->with('user'),
        ]);

        $locale = app()->getLocale();

        return Inertia::render('Portal/Project', [
            'project' => Present::project($project, true),
            'milestones' => $project->milestones->map(fn (ProjectMilestone $m) => Present::milestone($m, true))->all(),
            'requests' => $project->requests->map(fn (ProjectRequest $r) => Present::request($r, true))->all(),
            'files' => $project->files->map(fn (ProjectFile $f) => Present::file($f, true))->all(),
            'updates' => $project->updates->map(fn (ProjectUpdate $u) => Present::update($u, true))->all(),
            'activities' => Activity::query()->with('causer')->where('client_project_id', $project->id)->where('visible_to_client', true)
                ->latest('id')->limit(100)->get()->map(fn (Activity $a) => Present::activity($a, true, $locale))->all(),
            'options' => [
                // Aturan upload yang sama dengan validasi server → dicek di browser sebelum dikirim.
                'upload' => ['extensions' => ProjectService::FILE_MIMES, 'max_mb' => 10, 'max_count' => 5],
                'types' => array_map(fn (RequestType $t) => ['value' => $t->value, 'label' => __('portal.request_type.'.$t->value)], RequestType::cases()),
                'priorities' => array_map(fn (RequestPriority $p) => ['value' => $p->value, 'label' => __('portal.priority.'.$p->value)], RequestPriority::cases()),
            ],
            'tab' => (string) $request->query('tab', 'overview'),
            'openRequest' => $request->integer('request') ?: null,
            'review' => ($review = Review::query()->where('client_project_id', $project->id)->first()) ? [
                'status' => $review->status,
                'rating' => $review->rating,
                'body' => $review->body,
                'display_name' => $review->display_name,
                'display_role' => $review->display_role,
                'display_company' => $review->display_company,
                'allow_publish' => $review->allow_publish,
            ] : null,
            'openReview' => $request->boolean('review'),
        ]);
    }

    /** Ulasan klien setelah project selesai. */
    public function storeReview(Request $request, ClientProject $project, ReviewService $reviews): RedirectResponse
    {
        $this->authorizeProject($request, $project);
        $review = Review::query()->where('client_project_id', $project->id)->firstOrFail();

        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'body' => ['required', 'string', 'min:10', 'max:2000'],
            'display_name' => ['required', 'string', 'max:150'],
            'display_role' => ['nullable', 'string', 'max:100'],
            'display_company' => ['nullable', 'string', 'max:150'],
            'allow_publish' => ['boolean'],
        ], [], [
            'rating' => __('portal.review.rating'),
            'body' => __('portal.review.body'),
            'display_name' => __('portal.review.display_name'),
        ]);
        $data['allow_publish'] = $request->boolean('allow_publish');

        $reviews->submit($review, $request->user('client'), $data);

        return back()->with('status', __('portal.review.thanks'));
    }

    public function storeRequest(Request $request, ClientProject $project): RedirectResponse
    {
        $this->authorizeProject($request, $project);
        $this->ensureOpen($project);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:10000'],
            'type' => ['required', Rule::in(RequestType::values())],
            'priority' => ['required', Rule::in(RequestPriority::values())],
            'files' => ['array', 'max:5'],
            'files.*' => ['file', 'max:10240', 'mimes:'.implode(',', ProjectService::FILE_MIMES)],
        ], [], [
            'title' => __('portal.request.subject'),
            'description' => __('portal.request.description'),
            'files.*' => __('portal.request.attachments'),
        ]);

        $created = $this->projects->createRequest($project, $request->user('client'), $data, $request->file('files', []));

        return redirect()->route('portal.projects.show', ['project' => $project, 'tab' => 'requests', 'request' => $created->id])
            ->with('status', __('portal.request.created'));
    }

    public function comment(Request $request, ProjectRequest $projectRequest): RedirectResponse
    {
        $this->authorizeProject($request, $projectRequest->project);
        $this->ensureOpen($projectRequest->project);

        $body = $request->validate(['body' => ['required', 'string', 'max:5000']], [], ['body' => __('portal.request.comments')])['body'];
        $this->projects->comment($projectRequest, $request->user('client'), $body);

        return back()->with('status', __('portal.request.commented'));
    }

    public function approve(Request $request, ProjectMilestone $milestone): RedirectResponse
    {
        $this->authorizeProject($request, $milestone->project);
        $this->ensureOpen($milestone->project);

        $this->projects->approveMilestone($milestone, $request->user('client'));

        return back()->with('status', __('portal.project.approved'));
    }

    public function upload(Request $request, ClientProject $project): RedirectResponse
    {
        $this->authorizeProject($request, $project);
        $this->ensureOpen($project);

        $request->validate([
            'files' => ['required', 'array', 'max:5'],
            'files.*' => ['file', 'max:10240', 'mimes:'.implode(',', ProjectService::FILE_MIMES)],
        ], [], ['files.*' => __('portal.request.attachments')]);

        foreach ($request->file('files') as $file) {
            $this->projects->uploadFile($project, $file, $request->user('client'), FileCategory::Asset);
        }

        return back()->with('status', __('portal.project.uploaded'));
    }

    /** Project yang dibatalkan tidak menerima permintaan, komentar, persetujuan, atau file baru. */
    protected function ensureOpen(ClientProject $project): void
    {
        if ($project->status === ClientProjectStatus::Cancelled) {
            throw new ActionNotAllowed(__('portal.project.cancelled_locked'));
        }
    }

    /** Klien hanya boleh mengakses project miliknya (404 agar tidak membocorkan keberadaan project lain). */
    protected function authorizeProject(Request $request, ClientProject $project): void
    {
        abort_unless($project->client_id === $request->user('client')->id, 404);
    }
}
