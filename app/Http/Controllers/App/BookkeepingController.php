<?php

namespace App\Http\Controllers\App;

use App\Enums\AccountType;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\ClientProject;
use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\TaxPeriod;
use App\Services\Accounting\ExpenseService;
use App\Services\Accounting\Ledger;
use App\Services\Accounting\Reports;
use App\Services\Accounting\TaxService;
use App\Services\Billing\BillingException;
use App\Services\Billing\BillingSettings;
use App\Support\PresentAccounting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Pengeluaran, jurnal manual, bagan akun, PPh Final, dan kunci periode. */
class BookkeepingController extends Controller
{
    public function __construct(protected Ledger $ledger) {}

    // ================================================================ pengeluaran

    public function expenses(Request $request): Response
    {
        $from = rescue(fn () => Carbon::parse((string) $request->query('from')), null, false);
        $to = rescue(fn () => Carbon::parse((string) $request->query('to')), null, false);
        $from = $request->filled('from') && $from ? $from : now()->startOfMonth();
        $to = $request->filled('to') && $to ? $to : today();
        $search = trim((string) $request->query('q'));
        $like = '%'.addcslashes($search, '%_\\').'%';

        $query = Expense::query()
            ->when($search === '', fn ($q) => $q->whereBetween('date', [$from->toDateString(), $to->toDateString()]))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('number', 'like', $like)->orWhere('description', 'like', $like)->orWhere('vendor', 'like', $like)))
            ->when($request->filled('account'), fn ($q) => $q->where('account_id', $request->integer('account')));

        return Inertia::render('App/Accounting/Expenses', [
            'expenses' => (clone $query)->with(['account', 'paidFrom', 'project', 'creator'])->latest('date')->latest('id')->paginate(50)->withQueryString()
                ->through(fn (Expense $e) => PresentAccounting::expense($e)),
            'total' => (int) (clone $query)->sum('amount'),
            'byAccount' => (clone $query)->join('accounts', 'accounts.id', '=', 'expenses.account_id')
                ->groupBy('accounts.name')->selectRaw('accounts.name as name, sum(expenses.amount) as total')
                ->orderByDesc('total')->get()->map(fn ($r) => ['name' => $r->name, 'total' => (int) $r->total])->all(),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'q' => $search, 'account' => $request->integer('account') ?: null],
            'expenseAccounts' => Account::query()->active()->where('is_cash', false)->whereIn('type', [AccountType::Expense->value, AccountType::Asset->value])
                ->where(fn ($q) => $q->whereNull('system_key')->orWhere('system_key', 'bank_fee'))->ordered()->get()
                ->map(fn ($a) => ['value' => $a->id, 'label' => $a->label(), 'type' => $a->type->value])->all(),
            'cashAccounts' => Account::query()->active()->cash()->ordered()->get()->map(fn ($a) => ['value' => $a->id, 'label' => $a->name])->all(),
            'projects' => ClientProject::query()->latest('id')->get(['id', 'code', 'title'])->map(fn ($p) => ['value' => $p->id, 'label' => "{$p->code} — {$p->title}"])->all(),
            'lockDate' => $this->ledger->lockDate()?->toDateString(),
        ]);
    }

    public function saveExpense(Request $request, ExpenseService $expenses, ?Expense $expense = null): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:'.today()->addDays(31)->toDateString()],
            'account_id' => ['required', Rule::exists('accounts', 'id')],
            'paid_from_account_id' => ['required', Rule::exists('accounts', 'id')],
            'amount' => ['required', 'integer', 'min:1', 'max:100000000000'],
            'vendor' => ['nullable', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:255'],
            'client_project_id' => ['nullable', Rule::exists('client_projects', 'id')->whereNull('deleted_at')],
            'attachment' => ['nullable', 'file', 'mimes:'.ExpenseService::ATTACHMENT_MIMES, 'max:10240'],
        ], [], ['account_id' => 'kategori', 'paid_from_account_id' => 'dibayar dari', 'amount' => 'jumlah', 'description' => 'keterangan', 'attachment' => 'nota']);

        $saved = $expenses->save($expense, $data, $request->file('attachment'));

        return back()->with('status', ($expense ? 'Pengeluaran diperbarui' : 'Pengeluaran dicatat').": {$saved->number}.");
    }

    public function updateExpense(Request $request, ExpenseService $expenses, Expense $expense): RedirectResponse
    {
        return $this->saveExpense($request, $expenses, $expense);
    }

    public function destroyExpense(Expense $expense, ExpenseService $expenses): RedirectResponse
    {
        $expenses->delete($expense);

        return back()->with('status', "Pengeluaran {$expense->number} dihapus (jurnalnya dibalik).");
    }

    public function attachment(Expense $expense): StreamedResponse
    {
        abort_unless($expense->attachment_path && Storage::disk(Expense::DISK)->exists($expense->attachment_path), 404);

        return Storage::disk(Expense::DISK)->response($expense->attachment_path, $expense->attachment_name ?: basename($expense->attachment_path), [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
        ]);
    }

    // ================================================================ jurnal

    public function journals(Request $request): Response
    {
        $search = trim((string) $request->query('q'));
        $like = '%'.addcslashes($search, '%_\\').'%';
        $kind = (string) $request->query('kind', 'all');

        $entries = JournalEntry::query()->with(['lines.account', 'creator', 'source'])
            ->when($request->filled('from'), fn ($q) => $q->whereDate('date', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('date', '<=', $request->query('to')))
            ->when($kind === 'manual', fn ($q) => $q->whereNull('source_type'))
            ->when($kind === 'auto', fn ($q) => $q->whereNotNull('source_type'))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('number', 'like', $like)->orWhere('description', 'like', $like)))
            ->latest('date')->latest('id')
            ->paginate(30)->withQueryString();

        return Inertia::render('App/Accounting/Journals', [
            'entries' => $entries->through(fn (JournalEntry $e) => PresentAccounting::entry($e)),
            'filters' => ['from' => $request->query('from'), 'to' => $request->query('to'), 'q' => $search, 'kind' => $kind],
            'accounts' => Account::query()->active()->ordered()->get()->map(fn ($a) => ['value' => $a->id, 'label' => $a->label()])->all(),
            'projects' => ClientProject::query()->latest('id')->get(['id', 'code'])->map(fn ($p) => ['value' => $p->id, 'label' => $p->code])->all(),
            'lockDate' => $this->ledger->lockDate()?->toDateString(),
        ]);
    }

    /** Jurnal manual: modal awal, prive, penyesuaian, saldo awal, dll. */
    public function storeJournal(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2', 'max:30'],
            'lines.*.account_id' => ['required', Rule::exists('accounts', 'id')],
            'lines.*.debit' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'lines.*.credit' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'lines.*.memo' => ['nullable', 'string', 'max:255'],
            'lines.*.project_id' => ['nullable', Rule::exists('client_projects', 'id')->whereNull('deleted_at')],
        ], [], ['description' => 'keterangan', 'lines' => 'baris jurnal']);

        $entry = $this->ledger->post($data['date'], $data['description'], array_map(fn ($l) => [
            'account' => (int) $l['account_id'],
            'debit' => (int) ($l['debit'] ?? 0),
            'credit' => (int) ($l['credit'] ?? 0),
            'memo' => $l['memo'] ?? null,
            'project' => $l['project_id'] ?? null,
        ], $data['lines']));

        return back()->with('status', "Jurnal {$entry->number} disimpan.");
    }

    public function reverseJournal(Request $request, JournalEntry $entry): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:200']]);
        $reversal = $this->ledger->reverse($entry, $data['reason'] ?? null);

        return back()->with('status', "Jurnal {$entry->number} dibalik dengan {$reversal->number}.");
    }

    // ================================================================ bagan akun

    public function accounts(Reports $reports): Response
    {
        $totals = $reports->totals();

        return Inertia::render('App/Accounting/Accounts', [
            'accounts' => Account::query()->ordered()->get()->map(function (Account $a) use ($totals) {
                $t = $totals->get($a->id);

                return PresentAccounting::account($a, $a->signedBalance((int) ($t->debit ?? 0), (int) ($t->credit ?? 0))) + ['used' => $t !== null];
            })->all(),
            'types' => AccountType::options(),
            'settings' => [
                'lock_date' => app(BillingSettings::class)->get('lock_date'),
            ],
        ]);
    }

    public function storeAccount(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::enum(AccountType::class)],
            'code' => ['nullable', 'string', 'max:20', 'regex:/^[0-9][0-9-]*$/', Rule::unique('accounts', 'code')],
            'name' => ['required', 'string', 'max:120'],
            'is_cash' => ['boolean'],
            'taxable_turnover' => ['boolean'],
            'description' => ['nullable', 'string', 'max:255'],
        ], [], ['code' => 'kode', 'name' => 'nama']);

        $type = AccountType::from($data['type']);
        if (isset($data['code']) && ! str_starts_with($data['code'], $type->codePrefix())) {
            throw new BillingException("Kode akun {$type->label()} harus diawali {$type->codePrefix()}.");
        }

        $account = Account::query()->create([
            'type' => $type,
            'code' => $data['code'] ?? $this->ledger->nextCode($type->codePrefix().'-'.($type === AccountType::Asset && $request->boolean('is_cash') ? '11' : '9')),
            'name' => $data['name'],
            'is_cash' => $type === AccountType::Asset && $request->boolean('is_cash'),
            'taxable_turnover' => $type === AccountType::Revenue && $request->boolean('taxable_turnover'),
            'description' => $data['description'] ?? null,
        ]);

        return back()->with('status', "Akun {$account->label()} ditambahkan.");
    }

    public function updateAccount(Request $request, Account $account): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'is_active' => ['boolean'],
            'taxable_turnover' => ['boolean'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        if ($account->system_key && ! $request->boolean('is_active', true)) {
            throw new BillingException('Akun sistem dipakai jurnal otomatis, jadi tidak bisa dinonaktifkan.');
        }

        $account->update([
            'name' => $data['name'],
            'is_active' => $request->boolean('is_active', true),
            'taxable_turnover' => $account->type === AccountType::Revenue && $request->boolean('taxable_turnover'),
            'description' => $data['description'] ?? null,
        ]);

        return back()->with('status', 'Akun disimpan.');
    }

    public function destroyAccount(Account $account): RedirectResponse
    {
        if ($account->system_key || $account->lines()->exists() || Expense::query()->where('account_id', $account->id)->orWhere('paid_from_account_id', $account->id)->exists()) {
            throw new BillingException('Akun sistem atau akun yang sudah dipakai tidak bisa dihapus — nonaktifkan saja.');
        }

        $account->delete();

        return back()->with('status', 'Akun dihapus.');
    }

    /** Kunci periode: jurnal sampai tanggal ini tidak bisa diubah lagi (mis. setelah laporan bulanan final). */
    public function lock(Request $request, BillingSettings $settings): RedirectResponse
    {
        $data = $request->validate(['lock_date' => ['nullable', 'date', 'before_or_equal:today']]);
        $settings->save(['lock_date' => $data['lock_date'] ?? null] + $settings->all());

        return back()->with('status', $data['lock_date'] ? 'Periode sampai '.Carbon::parse($data['lock_date'])->locale('id')->translatedFormat('j F Y').' dikunci.' : 'Kunci periode dibuka.');
    }

    // ================================================================ PPh Final

    public function tax(Request $request, TaxService $tax, BillingSettings $settings): Response
    {
        $year = max(2020, min((int) $request->query('year', now()->year), now()->year));

        return Inertia::render('App/Accounting/Tax', [
            'year' => $year,
            'rows' => $tax->year($year),
            'settings' => [
                'rate' => $tax->rate(),
                'basis' => $tax->basis(),
                'threshold' => (int) $settings->get('pph_final_threshold'),
            ],
            'pph23' => (int) Payment::query()->where('status', 'verified')->where('withholding_type', 'pph23')
                ->whereYear('paid_at', $year)->sum('withholding_amount'),
            'cashAccounts' => Account::query()->active()->cash()->ordered()->get()->map(fn ($a) => ['value' => $a->id, 'label' => $a->name])->all(),
        ]);
    }

    public function taxSettings(Request $request, BillingSettings $settings): RedirectResponse
    {
        $data = $request->validate([
            'pph_final_basis' => ['required', Rule::in(['cash', 'accrual'])],
            'pph_final_threshold' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'pph_final_rate' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);
        $settings->save($data + $settings->all());

        return back()->with('status', 'Pengaturan PPh Final disimpan.');
    }

    public function accrueTax(Request $request, TaxService $tax): RedirectResponse
    {
        $data = $request->validate(['year' => ['required', 'integer', 'min:2020'], 'month' => ['required', 'integer', 'between:1,12']]);
        $period = $tax->accrue((int) $data['year'], (int) $data['month']);

        return back()->with('status', "PPh Final {$period->label()} dicatat.");
    }

    public function payTax(Request $request, TaxService $tax, TaxPeriod $period): RedirectResponse
    {
        $data = $request->validate([
            'paid_at' => ['required', 'date', 'before_or_equal:today'],
            'account_id' => ['required', Rule::exists('accounts', 'id')],
            'amount' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'reference' => ['nullable', 'string', 'max:60'],
        ], [], ['paid_at' => 'tanggal setor', 'amount' => 'jumlah', 'reference' => 'NTPN']);

        $tax->pay($period, Carbon::parse($data['paid_at']), Account::query()->findOrFail($data['account_id']), (int) $data['amount'], $data['reference'] ?? null);

        return back()->with('status', "Setoran PPh Final {$period->label()} dicatat.");
    }

    public function cancelTaxPayment(TaxService $tax, TaxPeriod $period): RedirectResponse
    {
        $tax->cancelPayment($period);

        return back()->with('status', 'Setoran dibatalkan.');
    }
}
