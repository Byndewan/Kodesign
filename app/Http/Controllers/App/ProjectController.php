<?php

namespace App\Http\Controllers\App;

use App\Enums\ClientProjectStatus;
use App\Enums\FileCategory;
use App\Enums\MilestoneStatus;
use App\Enums\RequestPriority;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Jobs\SyncProjectSheet;
use App\Models\Activity;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\ProjectMilestone;
use App\Models\ProjectRequest;
use App\Models\ProjectUpdate;
use App\Models\Quote;
use App\Models\User;
use App\Services\Billing\BillingSettings;
use App\Services\Business\LeadService;
use App\Services\Business\ProjectService;
use App\Services\Sheets\GoogleSheets;
use App\Support\Present;
use App\Support\PresentBilling;
use App\Support\Slug;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function __construct(protected ProjectService $projects) {}

    public function index(Request $request): Response
    {
        $filter = (string) $request->query('status', 'active');
        $search = trim((string) $request->query('q'));
        $like = '%'.addcslashes($search, '%_\\').'%';

        $projects = ClientProject::query()
            ->with(['client', 'manager'])
            ->withCount(['requests as open_requests_count' => fn ($q) => $q->whereNotIn('status', [RequestStatus::Done->value, RequestStatus::Rejected->value])])
            ->when($filter === 'active', fn ($q) => $q->active())
            ->when(in_array($filter, ClientProjectStatus::values(), true), fn ($q) => $q->where('status', $filter))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('title', 'like', $like)->orWhere('code', 'like', $like)
                ->orWhereHas('client', fn ($c) => $c->where('name', 'like', $like)->orWhere('company', 'like', $like))))
            ->orderByRaw('case when due_date is null then 1 else 0 end')
            ->orderBy('due_date')
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return Inertia::render('App/Projects/Index', [
            'projects' => $projects->through(fn (ClientProject $p) => Present::projectSummary($p)),
            'filter' => $filter,
            'search' => $search,
            'statuses' => ClientProjectStatus::options(),
            'clients' => Client::query()->orderBy('name')->get(['id', 'name', 'company', 'email'])->toArray(),
            'users' => $this->users(),
        ]);
    }

    /** Project manual (tanpa lewat pipeline): pilih klien lama atau buat klien baru. */
    public function store(Request $request, LeadService $leads): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['nullable', Rule::exists('clients', 'id')],
            'client.name' => ['required_without:client_id', 'nullable', 'string', 'max:150'],
            'client.email' => ['required_without:client_id', 'nullable', 'email', 'max:255', Rule::unique('clients', 'email')],
            'client.company' => ['nullable', 'string', 'max:150'],
            'client.locale' => ['nullable', Rule::in(['id', 'en'])],
            ...$this->projectRules(),
            'template' => ['boolean'],
            'invite' => ['boolean'],
        ], $this->messages(), ['client.name' => 'nama klien', 'client.email' => 'email klien', 'title' => 'judul project']);

        [$project, $client, $isNew] = DB::transaction(function () use ($data) {
            $client = isset($data['client_id']) ? Client::query()->findOrFail($data['client_id']) : null;
            $isNew = ! $client;

            $client ??= Client::query()->create([
                'name' => $data['client']['name'],
                'email' => Str::lower($data['client']['email']),
                'company' => $data['client']['company'] ?? null,
                'locale' => $data['client']['locale'] ?? 'id',
            ]);

            $project = $this->projects->create($client, $this->projectData($data), withTemplate: (bool) ($data['template'] ?? false));

            return [$project, $client, $isNew];
        });

        if ($data['invite'] ?? true) {
            $leads->invite($client, $project, ! $isNew && $client->isActivated());
        }

        return redirect()->route('app.projects.show', $project)->with('status', "Project {$project->code} dibuat.");
    }

    public function show(Request $request, ClientProject $project, GoogleSheets $google): Response
    {
        $project->load([
            'client', 'manager',
            'milestones.tasks',
            'tasks' => fn ($q) => $q->whereNull('milestone_id'),
            'requests.author', 'requests.comments.author', 'requests.files.uploader',
            'files' => fn ($q) => $q->whereNull('project_request_id')->with('uploader'),
            'updates.user',
        ]);

        return Inertia::render('App/Projects/Show', [
            'project' => Present::project($project) + [
                'client' => Present::client($project->client),
                'portal_url' => route('portal.projects.show', $project),
            ],
            'milestones' => $project->milestones->map(fn (ProjectMilestone $m) => Present::milestone($m))->all(),
            'looseTasks' => $project->tasks->map(fn ($t) => Present::task($t))->all(),
            'requests' => $project->requests->map(fn (ProjectRequest $r) => Present::request($r))->all(),
            'files' => $project->files->map(fn (ProjectFile $f) => Present::file($f))->all(),
            'updates' => $project->updates->map(fn (ProjectUpdate $u) => Present::update($u))->all(),
            'activities' => Activity::query()->with('causer')->where('client_project_id', $project->id)->latest('id')->limit(150)->get()
                ->map(fn (Activity $a) => $a->toTimeline())->all(),
            'users' => $this->users(),
            'options' => [
                'statuses' => ClientProjectStatus::options(),
                'milestoneStatuses' => MilestoneStatus::options(),
                'taskStatuses' => TaskStatus::options(),
                'requestStatuses' => RequestStatus::options(),
                'requestTypes' => RequestType::options(),
                'priorities' => RequestPriority::options(),
                'fileCategories' => FileCategory::options(),
            ],
            'google' => ['connected' => $google->connected()],
            // Keuangan project: invoice/termin & penawaran.
            'invoices' => ! $request->user('web')->canManageFinance() ? [] : Invoice::query()->where('client_project_id', $project->id)->with('project')
                ->withCount(['payments as pending_payments_count' => fn ($q) => $q->where('status', 'pending')])
                ->orderBy('due_date')->orderBy('id')->get()
                ->map(fn (Invoice $i) => PresentBilling::invoice($i, full: false))->all(),
            'quotes' => ! $request->user('web')->canManageFinance() ? [] : Quote::query()->where('client_project_id', $project->id)->latest('id')->get()
                ->map(fn (Quote $q) => PresentBilling::quote($q, full: false))->all(),
            'billing' => [
                'ppnEnabled' => app(BillingSettings::class)->ppnEnabled(),
                'dueDays' => (int) app(BillingSettings::class)->get('due_days'),
            ],
            'tab' => (string) $request->query('tab', 'overview'),
            'openRequest' => $request->integer('request') ?: null,
        ]);
    }

    public function update(Request $request, ClientProject $project): RedirectResponse
    {
        $data = $request->validate([
            ...$this->projectRules(),
            'status' => ['required', Rule::in(ClientProjectStatus::values())],
            'progress_mode' => ['required', Rule::in(['auto', 'manual'])],
            'progress' => ['nullable', 'integer', 'min:0', 'max:100'],
        ], $this->messages(), ['title' => 'judul project']);

        $this->projects->update($project, $this->projectData($data) + [
            'status' => $data['status'],
            'progress_mode' => $data['progress_mode'],
            'progress' => $data['progress'] ?? null,
        ]);

        return back()->with('status', 'Project disimpan.');
    }

    public function destroy(ClientProject $project): RedirectResponse
    {
        // Riwayat tagihan harus utuh (pembukuan): project dengan invoice terbit tidak dihapus.
        if (Invoice::query()->where('client_project_id', $project->id)->where('status', '!=', 'draft')->exists()) {
            return back()->with('error', 'Project ini sudah punya invoice terbit. Ubah statusnya menjadi "Dibatalkan" saja.');
        }

        DB::transaction(function () use ($project) {
            Invoice::query()->where('client_project_id', $project->id)->where('status', 'draft')->delete();
            $project->lead()->update(['client_project_id' => null]);
            Storage::disk(ProjectFile::DISK)->deleteDirectory('projects/'.$project->code);
            $project->delete();
        });

        return redirect()->route('app.projects.index')->with('status', "Project {$project->code} dihapus.");
    }

    public function postUpdate(Request $request, ClientProject $project): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:10000'],
            'visible_to_client' => ['boolean'],
            'notify' => ['boolean'],
        ], [], ['title' => 'judul', 'body' => 'isi']);

        $this->projects->postUpdate($project, $request->user(), $data);

        return back()->with('status', ($data['notify'] ?? true) && ($data['visible_to_client'] ?? true) ? 'Kabar diposting & dikirim ke email klien.' : 'Kabar diposting.');
    }

    public function syncSheet(ClientProject $project, GoogleSheets $google): RedirectResponse
    {
        if (! $google->connected()) {
            return back()->with('error', 'Akun Google belum terhubung. Hubungkan di Pengaturan → Integrasi.');
        }

        SyncProjectSheet::dispatch($project->id);

        return back()->with('status', 'Sinkronisasi spreadsheet dijadwalkan.');
    }

    /** Salin project selesai ke portfolio publik (sebagai draft, dilengkapi di CMS). */
    public function publish(ClientProject $project): RedirectResponse
    {
        $project->load('client');

        $portfolio = $project->portfolio_project_id ? Project::query()->find($project->portfolio_project_id) : null;

        $portfolio ??= Project::query()->create([
            'title' => ['id' => $project->title, 'en' => $project->title],
            'slug' => Slug::unique(Project::class, Slug::from($project->title) ?: 'project'),
            'summary' => ['id' => Str::limit((string) $project->description, 280)],
            'category' => $project->service ? ['id' => $project->service, 'en' => $project->service] : [],
            'status' => $project->status->portfolioStatus(),
            'progress' => $project->progress,
            'client' => $project->client->company ?: $project->client->name,
            'year' => ($project->finished_at ?? now())->year,
            'started_at' => $project->start_date,
            'finished_at' => $project->finished_at,
            'is_published' => false,
            'sort_order' => 0,
        ]);

        $project->forceFill(['portfolio_project_id' => $portfolio->id])->save();

        return redirect()->route('admin.projects.edit', $portfolio)->with('status', 'Draft portfolio dibuat. Lengkapi gambar & deskripsi, lalu aktifkan "Tampilkan di situs".');
    }

    protected function projectRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'service' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:5000'],
            'contract_value' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'start_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'trello_url' => ['nullable', 'url:https', 'max:500', 'regex:#^https://(www\.)?trello\.com/#i'],
            'manager_id' => ['nullable', Rule::exists('users', 'id')],
        ];
    }

    protected function messages(): array
    {
        return ['trello_url.regex' => 'Link harus berupa link Trello (https://trello.com/…).'];
    }

    protected function projectData(array $data): array
    {
        return [
            'title' => $data['title'],
            'service' => $data['service'] ?? null,
            'description' => $data['description'] ?? null,
            'contract_value' => (int) ($data['contract_value'] ?? 0),
            'start_date' => $data['start_date'] ?? null,
            'due_date' => $data['due_date'] ?? null,
            'trello_url' => $data['trello_url'] ?? null,
            'manager_id' => $data['manager_id'] ?? null,
        ];
    }

    protected function users(): array
    {
        return User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email'])
            ->map(fn (User $u) => Present::user($u))->all();
    }
}
