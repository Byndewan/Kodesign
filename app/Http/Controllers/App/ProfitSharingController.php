<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ClientProject;
use App\Models\ProfitDistribution;
use App\Models\ProfitShare;
use App\Models\ProfitShareScheme;
use App\Models\User;
use App\Services\Accounting\ProfitSharingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Bagi hasil: skema, pembagian (per project / per bulan), persetujuan, dan pencairan. */
class ProfitSharingController extends Controller
{
    public function __construct(protected ProfitSharingService $profit) {}

    public function index(Request $request): Response
    {
        $userId = $request->user('web')->id;
        $status = (string) $request->query('status', 'all');

        $distributions = ProfitDistribution::query()->with(['project', 'shares'])
            ->when(in_array($status, ['draft', 'approved', 'paid', 'cancelled'], true), fn ($q) => $q->where('status', $status))
            ->latest('id')->paginate(30)->withQueryString();

        $myShares = ProfitShare::query()->where('user_id', $userId)
            ->whereHas('distribution', fn ($q) => $q->whereIn('status', ['approved', 'paid']));

        return Inertia::render('App/Profit/Index', [
            'distributions' => $distributions->through(fn (ProfitDistribution $d) => $this->present($d, false)),
            'status' => $status,
            'schemes' => ProfitShareScheme::query()->with('members.user')->orderByDesc('is_default')->orderBy('name')->get()
                ->map(fn ($s) => $this->presentScheme($s))->all(),
            'mine' => [
                'received' => (int) (clone $myShares)->whereNotNull('paid_at')->sum('amount'),
                'pending' => (int) (clone $myShares)->whereNull('paid_at')->sum('amount'),
                'year' => (int) (clone $myShares)->whereNotNull('paid_at')->whereYear('paid_at', now()->year)->sum('amount'),
            ],
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['value' => $u->id, 'label' => $u->name])->all(),
            'projects' => ClientProject::query()->latest('id')->get(['id', 'code', 'title'])->map(fn ($p) => ['value' => $p->id, 'label' => "{$p->code} — {$p->title}"])->all(),
        ]);
    }

    /** Pratinjau perhitungan (JSON) sebelum membuat pembagian. */
    public function preview(Request $request): JsonResponse
    {
        $data = $this->validateTarget($request);
        $project = $data['basis'] === 'project' ? ClientProject::query()->findOrFail($data['client_project_id']) : null;

        return response()->json($this->profit->calculate($data['basis'], $project, $data['year'] ?? null, $data['month'] ?? null));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateTarget($request) + $request->validate([
            'scheme_id' => ['required', Rule::exists('profit_share_schemes', 'id')],
            'amount' => ['nullable', 'integer', 'min:1', 'max:100000000000'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [], ['scheme_id' => 'skema', 'amount' => 'nominal', 'notes' => 'catatan']);

        $distribution = $this->profit->create($data);

        if ($request->boolean('approve')) {
            $this->profit->approve($distribution, $request->user('web'));
        }

        return redirect()->route('app.profit.show', $distribution)->with('status', "Pembagian {$distribution->number} dibuat".($request->boolean('approve') ? ' & disetujui.' : ' sebagai draf.'));
    }

    public function show(ProfitDistribution $distribution): Response
    {
        $distribution->load(['project', 'shares.user', 'shares.paidFrom', 'approver', 'creator']);

        return Inertia::render('App/Profit/Show', [
            'distribution' => $this->present($distribution, true),
            'cashAccounts' => Account::query()->active()->cash()->ordered()->get()->map(fn ($a) => ['value' => $a->id, 'label' => $a->name])->all(),
        ]);
    }

    public function approve(Request $request, ProfitDistribution $distribution): RedirectResponse
    {
        $this->profit->approve($distribution, $request->user('web'));

        return back()->with('status', 'Pembagian disetujui. Tiap founder menerima email berisi bagiannya.');
    }

    public function cancel(ProfitDistribution $distribution): RedirectResponse
    {
        $this->profit->cancel($distribution);

        return back()->with('status', 'Pembagian dibatalkan.');
    }

    public function pay(Request $request, ProfitShare $share): RedirectResponse
    {
        $data = $request->validate([
            'paid_at' => ['required', 'date', 'before_or_equal:today'],
            'account_id' => ['required', Rule::exists('accounts', 'id')],
            'reference' => ['nullable', 'string', 'max:120'],
        ], [], ['paid_at' => 'tanggal transfer', 'account_id' => 'akun']);

        $this->profit->payShare($share, Carbon::parse($data['paid_at']), Account::query()->findOrFail($data['account_id']), $data['reference'] ?? null);

        return back()->with('status', "Pencairan untuk {$share->label} dicatat.");
    }

    public function unpay(ProfitShare $share): RedirectResponse
    {
        $this->profit->unpayShare($share);

        return back()->with('status', 'Pencairan dibatalkan.');
    }

    // ================================================================ skema

    public function storeScheme(Request $request): RedirectResponse
    {
        $this->profit->saveScheme(null, $this->validateScheme($request));

        return back()->with('status', 'Skema bagi hasil disimpan.');
    }

    public function updateScheme(Request $request, ProfitShareScheme $scheme): RedirectResponse
    {
        $this->profit->saveScheme($scheme, $this->validateScheme($request));

        return back()->with('status', 'Skema bagi hasil diperbarui. Pembagian yang sudah dibuat tidak berubah.');
    }

    public function destroyScheme(ProfitShareScheme $scheme): RedirectResponse
    {
        if ($scheme->distributions()->exists()) {
            $scheme->update(['is_active' => false, 'is_default' => false]);

            return back()->with('status', 'Skema sudah pernah dipakai, jadi dinonaktifkan (tidak dihapus).');
        }

        $scheme->delete();

        return back()->with('status', 'Skema dihapus.');
    }

    // ================================================================ util

    protected function validateTarget(Request $request): array
    {
        return $request->validate([
            'basis' => ['required', Rule::in(['project', 'monthly'])],
            'client_project_id' => ['required_if:basis,project', 'nullable', Rule::exists('client_projects', 'id')->whereNull('deleted_at')],
            'year' => ['required_if:basis,monthly', 'nullable', 'integer', 'min:2020', 'max:'.now()->year],
            'month' => ['required_if:basis,monthly', 'nullable', 'integer', 'between:1,12'],
        ], [], ['client_project_id' => 'project', 'year' => 'tahun', 'month' => 'bulan']);
    }

    protected function validateScheme(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'basis' => ['required', Rule::in(['project', 'monthly', 'any'])],
            'is_default' => ['boolean'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'members' => ['required', 'array', 'min:1', 'max:20'],
            'members.*.user_id' => ['nullable', Rule::exists('users', 'id')],
            'members.*.label' => ['nullable', 'string', 'max:120'],
            'members.*.percent' => ['required', 'numeric', 'min:0', 'max:100'],
        ], [], ['name' => 'nama skema', 'members' => 'penerima', 'members.*.percent' => 'persentase']);

        $data['is_default'] = $request->boolean('is_default');
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }

    protected function presentScheme(ProfitShareScheme $scheme): array
    {
        return [
            'id' => $scheme->id,
            'name' => $scheme->name,
            'basis' => $scheme->basis,
            'is_default' => $scheme->is_default,
            'is_active' => $scheme->is_active,
            'notes' => $scheme->notes,
            'members' => $scheme->members->map(fn ($m) => [
                'user_id' => $m->user_id,
                'label' => $m->label,
                'name' => $m->displayName(),
                'percent' => $m->percent,
                'retained' => $m->isRetained(),
            ])->all(),
        ];
    }

    protected function present(ProfitDistribution $d, bool $full): array
    {
        $data = [
            'id' => $d->id,
            'number' => $d->number,
            'basis' => $d->basis,
            'period' => $d->periodLabel(),
            'project_code' => $d->project?->code,
            'scheme_name' => $d->scheme_name,
            'amount' => $d->amount,
            'payout' => $d->payoutTotal(),
            'paid' => (int) $d->shares->where('retained', false)->whereNotNull('paid_at')->sum('amount'),
            'status' => $d->status,
            'created_at' => $d->created_at?->toIso8601String(),
            'approved_at' => $d->approved_at?->toIso8601String(),
        ];

        if (! $full) {
            return $data;
        }

        return $data + [
            'calculation' => $d->calculation,
            'suggested_amount' => $d->suggested_amount,
            'notes' => $d->notes,
            'approver' => $d->approver?->name,
            'creator' => $d->creator?->name,
            'shares' => $d->shares->map(fn (ProfitShare $s) => [
                'id' => $s->id,
                'label' => $s->label,
                'user_id' => $s->user_id,
                'percent' => $s->percent,
                'amount' => $s->amount,
                'retained' => $s->retained,
                'paid_at' => $s->paid_at?->toDateString(),
                'paid_from' => $s->paidFrom?->name,
                'reference' => $s->reference,
            ])->all(),
        ];
    }
}
