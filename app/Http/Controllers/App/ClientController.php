<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\Invoice;
use App\Models\RecurringInvoice;
use App\Services\Business\LeadService;
use App\Support\Present;
use App\Support\PresentBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ClientController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('q'));
        $like = '%'.addcslashes($search, '%_\\').'%';

        $clients = Client::query()
            ->withCount(['projects', 'projects as active_projects_count' => fn ($q) => $q->active()])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('company', 'like', $like)))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        return Inertia::render('App/Clients/Index', [
            'clients' => $clients->through(fn (Client $c) => Present::client($c) + [
                'projects_count' => $c->projects_count,
                'active_projects_count' => $c->active_projects_count,
            ]),
            'search' => $search,
        ]);
    }

    public function show(Request $request, Client $client): Response
    {
        $client->load(['projects' => fn ($q) => $q->withCount(['requests as open_requests_count' => fn ($q) => $q->whereNotIn('status', ['done', 'rejected'])])]);

        return Inertia::render('App/Clients/Show', [
            'client' => Present::client($client),
            'projects' => $client->projects->map(fn (ClientProject $p) => Present::projectSummary($p))->all(),
            'activationUrl' => $client->isActivated() ? null : $client->activationUrl(),
            'invoices' => ! $request->user('web')->canManageFinance() ? [] : Invoice::query()->where('client_id', $client->id)->with('project')->latest('id')->limit(100)->get()
                ->map(fn (Invoice $i) => PresentBilling::invoice($i, full: false))->all(),
            'billingStats' => $request->user('web')->canManageFinance() ? PresentBilling::invoiceStats($client->id) : null,
        ]);
    }

    public function update(Request $request, Client $client): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'company' => ['nullable', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', Rule::unique('clients', 'email')->ignore($client->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'locale' => ['required', Rule::in(['id', 'en'])],
            'address' => ['nullable', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $client->update($data);

        return back()->with('status', 'Data klien disimpan.');
    }

    /** Kirim ulang email aktivasi (untuk klien yang belum mengaktifkan akun). */
    public function invite(Client $client, LeadService $leads): RedirectResponse
    {
        if ($client->isActivated()) {
            return back()->with('error', 'Akun klien sudah aktif. Klien bisa memakai "Lupa password" bila lupa.');
        }

        $project = $client->projects()->first();

        if (! $project) {
            return back()->with('error', 'Klien belum punya project.');
        }

        $leads->invite($client, $project);

        return back()->with('status', "Email aktivasi dikirim ulang ke {$client->email}.");
    }

    public function destroy(Client $client): RedirectResponse
    {
        // Project di tempat sampah juga dihitung: project tidak boleh kehilangan kliennya.
        if ($client->projects()->withTrashed()->exists()) {
            return back()->with('error', 'Klien masih punya project (termasuk yang ada di tempat sampah). Hapus project-nya dulu.');
        }

        if (Invoice::query()->where('client_id', $client->id)->exists()) {
            return back()->with('error', 'Klien ini punya riwayat invoice, jadi tidak bisa dihapus.');
        }

        if (RecurringInvoice::query()->where('client_id', $client->id)->exists()) {
            return back()->with('error', 'Klien ini punya jadwal invoice berulang. Hapus jadwalnya dulu.');
        }

        $client->delete();

        return redirect()->route('app.clients.index')->with('status', 'Klien dipindah ke tempat sampah (bisa dipulihkan founder selama 30 hari).');
    }
}
