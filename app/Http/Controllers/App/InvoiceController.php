<?php

namespace App\Http\Controllers\App;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Http\Controllers\App\Concerns\ValidatesBillingDocuments;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\Invoice;
use App\Models\PaymentAccount;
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

class InvoiceController extends Controller
{
    use ValidatesBillingDocuments;

    public function __construct(protected BillingService $billing, protected BillingSettings $settings) {}

    public function index(Request $request): Response
    {
        $filter = (string) $request->query('status', 'open');
        $search = trim((string) $request->query('q'));
        $like = '%'.addcslashes($search, '%_\\').'%';

        $invoices = Invoice::query()
            ->with(['client', 'project'])
            ->withCount(['payments as pending_payments_count' => fn ($q) => $q->where('status', PaymentStatus::Pending->value)])
            ->when($filter === 'open', fn ($q) => $q->outstanding())
            ->when($filter === 'overdue', fn ($q) => $q->overdue())
            ->when(in_array($filter, InvoiceStatus::values(), true), fn ($q) => $q->where('status', $filter))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('number', 'like', $like)->orWhere('title', 'like', $like)
                ->orWhereHas('client', fn ($c) => $c->where('name', 'like', $like)->orWhere('company', 'like', $like))))
            ->orderByRaw("case when status = 'draft' then 0 else 1 end")
            ->orderBy('due_date')
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return Inertia::render('App/Invoices/Index', [
            'invoices' => $invoices->through(fn (Invoice $i) => PresentBilling::invoice($i, full: false)),
            'stats' => PresentBilling::invoiceStats(),
            'filter' => $filter,
            'search' => $search,
        ]);
    }

    /** Form invoice baru — bisa diawali dari klien, project, atau penawaran. */
    public function create(Request $request): Response
    {
        $project = $request->filled('project') ? ClientProject::query()->where('code', $request->query('project'))->first() : null;
        $client = $project?->client ?? ($request->filled('client') ? Client::query()->find($request->integer('client')) : null);
        $locale = $client?->preferredLocale() ?? 'id';

        return Inertia::render('App/Invoices/Form', [
            'invoice' => null,
            'defaults' => [
                'client_id' => $client?->id,
                'client_project_id' => $project?->id,
                'title' => $project ? $project->title : '',
                'issue_date' => today()->toDateString(),
                'due_date' => today()->addDays((int) $this->settings->get('due_days'))->toDateString(),
                'items' => [['description' => $project?->title ?? '', 'qty' => 1, 'unit' => null, 'price' => $project?->contract_value ?? 0]],
                'discount' => 0,
                'ppn' => false,
                'notes' => '',
                'terms' => $this->settings->terms($locale),
            ],
            ...$this->formOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateDocument($request, [
            'client_id' => ['required', Rule::exists('clients', 'id')->whereNull('deleted_at')],
            'client_project_id' => ['nullable', Rule::exists('client_projects', 'id')->whereNull('deleted_at')],
            'due_date' => ['required', 'date', 'after_or_equal:issue_date'],
        ]);

        $client = Client::query()->findOrFail($data['client_id']);
        $project = isset($data['client_project_id']) ? ClientProject::query()->findOrFail($data['client_project_id']) : null;

        $invoice = $this->billing->createInvoice($client, $data, $project);

        if ($request->boolean('issue')) {
            $this->billing->issueInvoice($invoice);

            return redirect()->route('app.invoices.show', $invoice)->with('status', "Invoice {$invoice->number} diterbitkan & dikirim ke {$client->email}.");
        }

        return redirect()->route('app.invoices.show', $invoice)->with('status', 'Invoice draf disimpan.');
    }

    public function show(Invoice $invoice): Response
    {
        $invoice->load(['client', 'project', 'quote', 'payments.account', 'payments.submittedBy', 'payments.verifier']);

        return Inertia::render('App/Invoices/Show', [
            'invoice' => PresentBilling::invoice($invoice),
            'payments' => $invoice->payments->map(fn ($p) => PresentBilling::payment($p))->all(),
            'locked' => $invoice->hasVerifiedPayments(),
            'accounts' => PaymentAccount::query()->active()->get()->map(fn ($a) => PresentBilling::account($a))->all(),
            'methods' => PaymentMethod::options(),
            'pph23Rate' => $this->settings->pph23Rate(),
            'pphFinalRate' => (float) $this->settings->get('pph_final_rate'),
            'activities' => Activity::query()->with('causer')
                ->where('subject_type', 'invoice')->where('subject_id', $invoice->id)
                ->orWhere(fn ($q) => $q->where('subject_type', 'payment')->whereIn('subject_id', $invoice->payments->pluck('id')))
                ->latest('id')->limit(50)->get()
                ->map(fn ($a) => Present::activity($a))->all(),
        ]);
    }

    public function edit(Invoice $invoice): Response
    {
        $invoice->load(['client', 'project']);

        return Inertia::render('App/Invoices/Form', [
            'invoice' => PresentBilling::invoice($invoice) + [
                'client_id' => $invoice->client_id,
                'client_project_id' => $invoice->client_project_id,
                'locked' => $invoice->hasVerifiedPayments(),
            ],
            'defaults' => null,
            ...$this->formOptions(),
        ]);
    }

    public function update(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $this->validateDocument($request, [
            'due_date' => ['required', 'date', 'after_or_equal:issue_date'],
        ]);

        $this->billing->updateInvoice($invoice, $data);

        if ($request->boolean('issue') && $invoice->status === InvoiceStatus::Draft) {
            $this->billing->issueInvoice($invoice);

            return redirect()->route('app.invoices.show', $invoice)->with('status', "Invoice {$invoice->number} diterbitkan & dikirim.");
        }

        return redirect()->route('app.invoices.show', $invoice)->with('status', 'Invoice disimpan.');
    }

    public function destroy(Invoice $invoice): RedirectResponse
    {
        $this->billing->deleteInvoice($invoice);

        return redirect()->route('app.invoices.index')->with('status', 'Invoice draf dihapus.');
    }

    public function issue(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->billing->issueInvoice($invoice, $request->boolean('email', true));

        return back()->with('status', "Invoice {$invoice->number} diterbitkan".($request->boolean('email', true) ? " & dikirim ke {$invoice->client->email}." : '.'));
    }

    public function remind(Invoice $invoice): RedirectResponse
    {
        $this->billing->remind($invoice);

        return back()->with('status', "Pengingat dikirim ke {$invoice->client->email}.");
    }

    public function void(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']], [], ['reason' => 'alasan']);
        $this->billing->voidInvoice($invoice, $data['reason']);

        return back()->with('status', "Invoice {$invoice->number} dibatalkan.");
    }

    public function duplicate(Invoice $invoice): RedirectResponse
    {
        $copy = $this->billing->duplicateInvoice($invoice);

        return redirect()->route('app.invoices.edit', $copy)->with('status', 'Invoice diduplikat sebagai draf baru.');
    }

    /** Termin pembayaran untuk project (DP, pelunasan, dll.). */
    public function installments(Request $request, ClientProject $project): RedirectResponse
    {
        $data = $request->validate([
            'base' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'ppn' => ['boolean'],
            'rows' => ['required', 'array', 'min:1', 'max:12'],
            'rows.*.label' => ['required', 'string', 'max:100'],
            'rows.*.percent' => ['required', 'numeric', 'min:0.01', 'max:100'],
            'rows.*.due_date' => ['required', 'date'],
        ], [], ['rows.*.label' => 'nama termin', 'rows.*.percent' => 'persentase', 'rows.*.due_date' => 'jatuh tempo', 'base' => 'nilai dasar']);

        $invoices = $this->billing->createInstallments($project, (int) $data['base'], $data['rows'], $request->boolean('ppn'));

        return back()->with('status', $invoices->count().' invoice termin dibuat sebagai draf. Terbitkan satu per satu saat waktunya menagih.');
    }

    /** Penawaran diterima → satu invoice draf penuh, atau beberapa invoice termin (DP + pelunasan, dst.). */
    public function fromQuote(Request $request, Quote $quote): RedirectResponse
    {
        if ($request->input('mode') === 'installments') {
            $data = $request->validate([
                'rows' => ['required', 'array', 'min:1', 'max:12'],
                'rows.*.label' => ['required', 'string', 'max:100'],
                'rows.*.percent' => ['required', 'numeric', 'min:0.01', 'max:100'],
                'rows.*.due_date' => ['required', 'date'],
            ], [], ['rows.*.label' => 'nama termin', 'rows.*.percent' => 'persentase', 'rows.*.due_date' => 'jatuh tempo']);

            $invoices = $this->billing->installmentsFromQuote($quote, $data['rows']);
            $project = $invoices->first()->project;

            return redirect()->route('app.projects.show', ['project' => $project->code, 'tab' => 'finance'])
                ->with('status', $invoices->count().' invoice termin dibuat sebagai draf dari penawaran. Terbitkan satu per satu saat waktunya menagih.');
        }

        $invoice = $this->billing->invoiceFromQuote($quote);

        return redirect()->route('app.invoices.edit', $invoice)->with('status', 'Invoice draf dibuat dari penawaran. Periksa lalu terbitkan.');
    }

    public function pdf(Invoice $invoice, PdfRenderer $pdf)
    {
        return response($pdf->invoice($invoice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdf->filename($invoice).'"',
        ]);
    }

    protected function formOptions(): array
    {
        return [
            'clients' => Client::query()->orderBy('name')->get(['id', 'name', 'company', 'email', 'locale'])->toArray(),
            'projects' => ClientProject::query()->latest('id')->get(['id', 'code', 'title', 'client_id', 'contract_value'])->toArray(),
            'ppnEnabled' => $this->settings->ppnEnabled(),
            'ppnRate' => $this->settings->ppnRate(),
            // Syarat default per bahasa: ikut berganti saat klien (dengan bahasa lain) dipilih.
            'termsByLocale' => ['id' => $this->settings->terms('id'), 'en' => $this->settings->terms('en')],
        ];
    }
}
