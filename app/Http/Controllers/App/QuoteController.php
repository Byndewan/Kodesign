<?php

namespace App\Http\Controllers\App;

use App\Enums\QuoteStatus;
use App\Http\Controllers\App\Concerns\ValidatesBillingDocuments;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\Lead;
use App\Models\Quote;
use App\Services\Billing\BillingService;
use App\Services\Billing\BillingSettings;
use App\Services\Billing\PdfRenderer;
use App\Support\Present;
use App\Support\PresentBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class QuoteController extends Controller
{
    use ValidatesBillingDocuments;

    public function __construct(protected BillingService $billing, protected BillingSettings $settings) {}

    public function index(Request $request): Response
    {
        $filter = (string) $request->query('status', 'all');
        $search = trim((string) $request->query('q'));
        $like = '%'.addcslashes($search, '%_\\').'%';

        $quotes = Quote::query()
            ->with(['lead', 'client', 'project'])
            ->when(in_array($filter, QuoteStatus::values(), true), fn ($q) => $q->where('status', $filter))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('number', 'like', $like)->orWhere('title', 'like', $like)
                ->orWhere('recipient_name', 'like', $like)->orWhere('recipient_company', 'like', $like)))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return Inertia::render('App/Quotes/Index', [
            'quotes' => $quotes->through(fn (Quote $q) => PresentBilling::quote($q, full: false)),
            'filter' => $filter,
            'search' => $search,
            'statuses' => QuoteStatus::options(),
            'stats' => [
                'open' => Quote::query()->where('status', QuoteStatus::Sent->value)->sum('total'),
                'open_count' => Quote::query()->where('status', QuoteStatus::Sent->value)->count(),
                'accepted_month' => Quote::query()->where('status', QuoteStatus::Accepted->value)->where('responded_at', '>=', now()->startOfMonth())->sum('total'),
            ],
        ]);
    }

    /** Form penawaran baru — untuk lead (?lead=), klien (?client=), atau project (?project=). */
    public function create(Request $request): Response
    {
        $lead = $request->filled('lead') ? Lead::query()->find($request->integer('lead')) : null;
        $project = $request->filled('project') ? ClientProject::query()->with('client')->where('code', $request->query('project'))->first() : null;
        $client = $project?->client ?? ($request->filled('client') ? Client::query()->find($request->integer('client')) : null);
        $locale = $client?->preferredLocale() ?? 'id';

        return Inertia::render('App/Quotes/Form', [
            'quote' => null,
            'defaults' => [
                'lead_id' => $lead?->id,
                'client_id' => $client?->id,
                'client_project_id' => $project?->id,
                'title' => $project?->title ?? ($lead?->service ? "{$lead->service} — ".($lead->company ?: $lead->name) : ''),
                'recipient_name' => $client?->name ?? $lead?->name ?? '',
                'recipient_email' => $client?->email ?? $lead?->email ?? '',
                'recipient_company' => $client?->company ?? $lead?->company ?? '',
                'locale' => $locale,
                'issue_date' => today()->toDateString(),
                'valid_until' => today()->addDays((int) $this->settings->get('quote_valid_days'))->toDateString(),
                'items' => [['description' => $lead?->service ?? '', 'qty' => 1, 'unit' => null, 'price' => $lead?->estimated_value ?? 0]],
                'discount' => 0,
                'ppn' => false,
                'notes' => $lead?->notes ?? '',
                'terms' => $this->settings->quoteTerms($locale),
            ],
            'context' => [
                'lead' => $lead ? ['id' => $lead->id, 'name' => $lead->name] : null,
                'client' => $client ? ['id' => $client->id, 'name' => $client->name] : null,
                'project' => $project ? ['code' => $project->code, 'title' => $project->title] : null,
            ],
            'ppnEnabled' => $this->settings->ppnEnabled(),
            'ppnRate' => $this->settings->ppnRate(),
            'termsByLocale' => ['id' => $this->settings->quoteTerms('id'), 'en' => $this->settings->quoteTerms('en')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateDocument($request, $this->quoteRules() + [
            'lead_id' => ['nullable', Rule::exists('leads', 'id')->whereNull('deleted_at')],
            'client_id' => ['nullable', Rule::exists('clients', 'id')->whereNull('deleted_at')],
            'client_project_id' => ['nullable', Rule::exists('client_projects', 'id')->whereNull('deleted_at')],
        ]);

        $quote = $this->billing->createQuote(
            $data,
            isset($data['lead_id']) ? Lead::query()->find($data['lead_id']) : null,
            isset($data['client_id']) ? Client::query()->find($data['client_id']) : null,
            isset($data['client_project_id']) ? ClientProject::query()->find($data['client_project_id']) : null,
        );

        if ($request->boolean('send')) {
            $this->billing->sendQuote($quote);

            return redirect()->route('app.quotes.show', $quote)->with('status', "Penawaran {$quote->number} dikirim ke {$quote->recipient_email}.");
        }

        return redirect()->route('app.quotes.show', $quote)->with('status', 'Penawaran draf disimpan.');
    }

    public function show(Quote $quote): Response
    {
        $quote->load(['lead', 'client', 'project', 'invoices']);

        return Inertia::render('App/Quotes/Show', [
            'quote' => PresentBilling::quote($quote),
            'invoices' => $quote->invoices->map(fn ($i) => PresentBilling::invoice($i, full: false))->all(),
            'activities' => Activity::query()->with('causer')->where('subject_type', 'quote')->where('subject_id', $quote->id)
                ->latest('id')->limit(30)->get()->map(fn ($a) => Present::activity($a))->all(),
        ]);
    }

    public function edit(Quote $quote): Response
    {
        $quote->load(['lead', 'client', 'project']);

        return Inertia::render('App/Quotes/Form', [
            'quote' => PresentBilling::quote($quote),
            'defaults' => null,
            'context' => [
                'lead' => $quote->lead ? ['id' => $quote->lead->id, 'name' => $quote->lead->name] : null,
                'client' => $quote->client ? ['id' => $quote->client->id, 'name' => $quote->client->name] : null,
                'project' => $quote->project ? ['code' => $quote->project->code, 'title' => $quote->project->title] : null,
            ],
            'ppnEnabled' => $this->settings->ppnEnabled(),
            'ppnRate' => $this->settings->ppnRate(),
            'termsByLocale' => ['id' => $this->settings->quoteTerms('id'), 'en' => $this->settings->quoteTerms('en')],
        ]);
    }

    public function update(Request $request, Quote $quote): RedirectResponse
    {
        $data = $this->validateDocument($request, $this->quoteRules());
        $this->billing->updateQuote($quote, $data);

        if ($request->boolean('send')) {
            $this->billing->sendQuote($quote);

            return redirect()->route('app.quotes.show', $quote)->with('status', "Penawaran {$quote->number} dikirim ke {$quote->recipient_email}.");
        }

        return redirect()->route('app.quotes.show', $quote)->with('status', 'Penawaran disimpan.');
    }

    public function destroy(Quote $quote): RedirectResponse
    {
        $this->billing->deleteQuote($quote);

        return redirect()->route('app.quotes.index')->with('status', 'Penawaran dihapus.');
    }

    public function send(Quote $quote): RedirectResponse
    {
        $this->billing->sendQuote($quote);

        return back()->with('status', "Penawaran {$quote->number} dikirim ke {$quote->recipient_email}.");
    }

    /** Dicatat manual oleh tim (mis. klien menyetujui lewat WhatsApp). */
    public function respond(Request $request, Quote $quote): RedirectResponse
    {
        $data = $request->validate([
            'accept' => ['required', 'boolean'],
            'name' => ['nullable', 'string', 'max:150'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->billing->respondQuote($quote, (bool) $data['accept'], $data['name'] ?? null, $data['reason'] ?? null);

        return back()->with('status', $data['accept'] ? 'Penawaran ditandai diterima.' : 'Penawaran ditandai ditolak.');
    }

    public function duplicate(Quote $quote): RedirectResponse
    {
        $copy = $this->billing->createQuote([
            'title' => $quote->title,
            'recipient_name' => $quote->recipient_name,
            'recipient_email' => $quote->recipient_email,
            'recipient_company' => $quote->recipient_company,
            'locale' => $quote->locale,
            'items' => $quote->items,
            'discount' => $quote->discount,
            'ppn' => $quote->ppn_rate > 0,
            'notes' => $quote->notes,
            'terms' => $quote->terms,
        ], $quote->lead, $quote->client, $quote->project);

        return redirect()->route('app.quotes.edit', $copy)->with('status', 'Penawaran diduplikat sebagai draf baru.');
    }

    public function pdf(Quote $quote, PdfRenderer $pdf)
    {
        return response($pdf->quote($quote), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdf->filename($quote).'"',
        ]);
    }

    protected function quoteRules(): array
    {
        return [
            'recipient_name' => ['required', 'string', 'max:150'],
            'recipient_email' => ['required', 'email', 'max:255'],
            'recipient_company' => ['nullable', 'string', 'max:150'],
            'locale' => ['required', Rule::in(['id', 'en'])],
            'valid_until' => ['nullable', 'date', 'after_or_equal:issue_date'],
        ];
    }
}
