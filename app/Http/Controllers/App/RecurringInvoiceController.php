<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\App\Concerns\ValidatesBillingDocuments;
use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\RecurringInvoice;
use App\Services\Billing\BillingSettings;
use App\Services\Billing\RecurringInvoiceService;
use App\Support\PresentBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Invoice berulang (maintenance, langganan, retainer). */
class RecurringInvoiceController extends Controller
{
    use ValidatesBillingDocuments;

    public function __construct(protected RecurringInvoiceService $recurring) {}

    public function index(BillingSettings $settings): Response
    {
        $templates = RecurringInvoice::query()->with(['client', 'project'])->withCount('invoices')
            ->orderByDesc('is_active')->orderBy('next_issue_date')->get();

        return Inertia::render('App/Recurring/Index', [
            'templates' => $templates->map(fn (RecurringInvoice $r) => [
                'id' => $r->id,
                'title' => $r->title,
                'client_id' => $r->client_id,
                'client' => $r->client->company ?: $r->client->name,
                'client_project_id' => $r->client_project_id,
                'project' => $r->project?->code,
                'items' => $r->items,
                'discount' => $r->discount,
                'ppn' => $r->ppn,
                'every_months' => $r->every_months,
                'interval' => $r->intervalLabel(),
                'next_issue_date' => $r->next_issue_date->toDateString(),
                'end_date' => $r->end_date?->toDateString(),
                'due_days' => $r->due_days,
                'auto_send' => $r->auto_send,
                'is_active' => $r->is_active,
                'notes' => $r->notes,
                'amount' => $r->subtotal() - $r->discount,
                'invoices_count' => $r->invoices_count,
                'last_issued_at' => $r->last_issued_at?->toIso8601String(),
                'recent' => $r->invoices()->limit(3)->get()->map(fn ($i) => PresentBilling::invoice($i, full: false))->all(),
            ])->all(),
            'monthlyRecurring' => (int) $templates->where('is_active', true)->sum(fn ($r) => intdiv($r->subtotal() - $r->discount, max($r->every_months, 1))),
            'clients' => Client::query()->orderBy('name')->get(['id', 'name', 'company'])->map(fn ($c) => ['value' => $c->id, 'label' => $c->company ? "{$c->name} — {$c->company}" : $c->name])->all(),
            'projects' => ClientProject::query()->latest('id')->get(['id', 'code', 'title', 'client_id'])->toArray(),
            'intervals' => collect(RecurringInvoice::INTERVALS)->map(fn ($label, $months) => ['value' => $months, 'label' => $label])->values()->all(),
            'ppnEnabled' => $settings->ppnEnabled(),
            'ppnRate' => $settings->ppnRate(),
            'dueDays' => (int) $settings->get('due_days'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $recurring = $this->recurring->save(null, $this->validated($request, true));

        return back()->with('status', "Jadwal \"{$recurring->title}\" dibuat. Invoice pertama terbit {$recurring->next_issue_date->locale('id')->translatedFormat('j F Y')}.");
    }

    public function update(Request $request, RecurringInvoice $recurring): RedirectResponse
    {
        $this->recurring->save($recurring, $this->validated($request, false));

        return back()->with('status', 'Jadwal disimpan. Invoice yang sudah terbit tidak berubah.');
    }

    public function toggle(RecurringInvoice $recurring): RedirectResponse
    {
        $recurring->update(['is_active' => ! $recurring->is_active]);

        return back()->with('status', $recurring->is_active ? 'Jadwal dilanjutkan.' : 'Jadwal dijeda.');
    }

    /** Terbitkan periode berikutnya sekarang (tanpa menunggu tanggalnya). */
    public function issueNow(RecurringInvoice $recurring): RedirectResponse
    {
        $invoice = $this->recurring->issue($recurring);

        return redirect()->route('app.invoices.show', $invoice)->with('status', $recurring->auto_send ? "Invoice {$invoice->number} diterbitkan & dikirim." : 'Draf invoice dibuat.');
    }

    public function destroy(RecurringInvoice $recurring): RedirectResponse
    {
        if ($recurring->invoices()->exists()) {
            $recurring->update(['is_active' => false]);

            return back()->with('status', 'Jadwal sudah pernah menerbitkan invoice, jadi dihentikan (tidak dihapus).');
        }

        $recurring->delete();

        return back()->with('status', 'Jadwal dihapus.');
    }

    protected function validated(Request $request, bool $creating): array
    {
        $data = $this->validateDocument($request, [
            'client_id' => [$creating ? 'required' : 'nullable', Rule::exists('clients', 'id')->whereNull('deleted_at')],
            'client_project_id' => ['nullable', Rule::exists('client_projects', 'id')->whereNull('deleted_at')],
            'every_months' => ['required', Rule::in(array_keys(RecurringInvoice::INTERVALS))],
            'next_issue_date' => ['required', 'date', $creating ? 'after_or_equal:today' : 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:next_issue_date'],
            'due_days' => ['required', 'integer', 'min:0', 'max:120'],
            'auto_send' => ['boolean'],
            'is_active' => ['boolean'],
        ]);
        $data['auto_send'] = $request->boolean('auto_send', true);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }
}
