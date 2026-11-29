<?php

namespace App\Http\Controllers\App;

use App\Enums\LeadSource;
use App\Enums\LeadStage;
use App\Enums\QuoteStatus;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\ChatConversation;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\User;
use App\Services\Business\LeadService;
use App\Support\Present;
use App\Support\PresentBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class LeadController extends Controller
{
    public function __construct(protected LeadService $leads) {}

    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q'));
        $like = '%'.addcslashes($search, '%_\\').'%';

        $leads = Lead::query()
            ->with(['owner', 'project:id,code'])
            ->where(fn ($q) => $q->open()->orWhere(fn ($q) => $q
                ->whereIn('stage', [LeadStage::Won->value, LeadStage::Lost->value])
                ->where('updated_at', '>=', now()->subDays(30))))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('company', 'like', $like)))
            ->orderBy('sort_order')->latest('id')
            ->limit(500)
            ->get();

        return Inertia::render('App/Leads/Index', [
            'leads' => $leads->map(fn (Lead $l) => Present::lead($l))->values()->all(),
            'stages' => LeadStage::options(),
            'sources' => LeadSource::options(),
            'users' => $this->users(),
            'search' => $search,
        ]);
    }

    public function show(Request $request, Lead $lead): Response
    {
        $lead->load(['owner', 'project:id,code,title', 'conversation:id,public_id', 'contactMessage']);

        $quotes = $request->user('web')->canManageFinance()
            ? Quote::query()->where('lead_id', $lead->id)->latest('id')->get()
            : collect();
        $accepted = $quotes->first(fn (Quote $q) => $q->status === QuoteStatus::Accepted);

        return Inertia::render('App/Leads/Show', [
            'quotes' => $quotes->map(fn (Quote $q) => PresentBilling::quote($q, full: false))->all(),
            'lead' => Present::lead($lead) + [
                // Deal memakai nilai penawaran yang diterima (sebelum PPN) sebagai nilai kontrak.
                'accepted_quote_value' => $accepted?->dpp(),
                'contact_message' => $lead->contactMessage ? [
                    'id' => $lead->contactMessage->id,
                    'subject' => $lead->contactMessage->subject,
                    'message' => $lead->contactMessage->message,
                ] : null,
            ],
            'activities' => Activity::query()->with('causer')->where('lead_id', $lead->id)->latest('id')->limit(100)->get()
                ->map(fn (Activity $a) => $a->toTimeline())->all(),
            'stages' => LeadStage::options(),
            'sources' => LeadSource::options(),
            'users' => $this->users(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $lead = $this->leads->create($this->validated($request));

        return redirect()->route('app.leads.show', $lead)->with('status', 'Lead ditambahkan.');
    }

    public function update(Request $request, Lead $lead): RedirectResponse
    {
        $data = $this->validated($request, partial: true);

        if (($data['stage'] ?? null) === LeadStage::Won->value && ! $lead->client_project_id) {
            return back()->with('error', 'Gunakan tombol "Deal" agar klien & project otomatis dibuat.');
        }

        $this->leads->update($lead, $data);

        return back()->with('status', 'Lead disimpan.');
    }

    public function move(Request $request, Lead $lead): RedirectResponse
    {
        $data = $request->validate([
            'stage' => ['required', Rule::in(LeadStage::values())],
            'ids' => ['array', 'max:500'],
            'ids.*' => ['integer'],
        ]);

        $stage = LeadStage::from($data['stage']);

        if ($stage === LeadStage::Won && ! $lead->client_project_id) {
            return back()->with('error', 'Gunakan tombol "Deal" agar klien & project otomatis dibuat.');
        }

        $this->leads->move($lead, $stage, $data['ids'] ?? []);

        return back();
    }

    public function convert(Request $request, Lead $lead): RedirectResponse
    {
        $data = $request->validate([
            'client.name' => ['required', 'string', 'max:150'],
            'client.email' => ['required', 'email', 'max:255'],
            'client.company' => ['nullable', 'string', 'max:150'],
            'client.phone' => ['nullable', 'string', 'max:30'],
            'client.locale' => ['required', Rule::in(['id', 'en'])],
            'project.title' => ['required', 'string', 'max:200'],
            'project.service' => ['nullable', 'string', 'max:100'],
            'project.description' => ['nullable', 'string', 'max:5000'],
            'project.contract_value' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'project.start_date' => ['nullable', 'date'],
            'project.due_date' => ['nullable', 'date', 'after_or_equal:project.start_date'],
            'project.trello_url' => ['nullable', 'url:https', 'max:500', 'regex:#^https://(www\.)?trello\.com/#i'],
            'project.manager_id' => ['nullable', Rule::exists('users', 'id')],
            'template' => ['boolean'],
        ], [
            'project.trello_url.regex' => 'Link harus berupa link Trello (https://trello.com/…).',
        ], [
            'client.name' => 'nama klien', 'client.email' => 'email klien', 'project.title' => 'judul project',
            'project.due_date' => 'target selesai', 'project.start_date' => 'tanggal mulai', 'project.trello_url' => 'link Trello',
        ]);

        [, $project] = $this->leads->convert($lead, $data['client'], array_filter($data['project'], fn ($v) => $v !== null), (bool) ($data['template'] ?? false));

        return redirect()->route('app.projects.show', $project)->with('status', "Deal! Project {$project->code} dibuat & undangan portal dikirim ke {$data['client']['email']}.");
    }

    public function destroy(Lead $lead): RedirectResponse
    {
        $lead->delete();

        return redirect()->route('app.leads.index')->with('status', 'Lead dipindah ke tempat sampah (bisa dipulihkan founder selama 30 hari).');
    }

    /** Dari halaman Live Chat (CMS): jadikan percakapan sebagai lead. */
    public function fromChat(ChatConversation $conversation): RedirectResponse
    {
        $lead = $this->leads->fromChat($conversation, $conversation->messages()->where('sender', 'visitor')->orderBy('id')->value('body'));

        return redirect()->route('app.leads.show', $lead)->with('status', 'Lead dari chat siap ditindaklanjuti.');
    }

    protected function validated(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        $data = $request->validate([
            'name' => [$required, 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'company' => ['nullable', 'string', 'max:150'],
            'source' => [$partial ? 'sometimes' : 'nullable', Rule::in(LeadSource::values())],
            'stage' => ['sometimes', Rule::in(LeadStage::values())],
            'service' => ['nullable', 'string', 'max:100'],
            'estimated_value' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'owner_id' => ['nullable', Rule::exists('users', 'id')],
            'next_follow_up_at' => ['nullable', 'date'],
            'lost_reason' => ['nullable', 'string', 'max:300'],
        ], [], ['name' => 'nama', 'estimated_value' => 'estimasi nilai']);

        if (array_key_exists('estimated_value', $data)) {
            $data['estimated_value'] = (int) ($data['estimated_value'] ?? 0);
        }

        if (! $partial) {
            $data['source'] ??= LeadSource::Manual->value;
        }

        return $data;
    }

    protected function users(): array
    {
        return User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email'])
            ->map(fn (User $u) => Present::user($u))->all();
    }
}
