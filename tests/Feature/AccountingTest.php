<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\TaxPeriod;
use App\Models\User;
use App\Services\Accounting\Ledger;
use App\Services\Accounting\Reports;
use App\Services\Accounting\TaxService;
use App\Services\Billing\BillingService;
use App\Services\Billing\BillingSettings;
use App\Services\Business\ProjectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AccountingTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected User $founder;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        Storage::fake('uploads');
        $this->founder = User::factory()->create();
        $this->actingAs($this->founder, 'web');
    }

    protected function account(string $key): Account
    {
        return app(Ledger::class)->account($key);
    }

    protected function balance(string|Account $account): int
    {
        $account = is_string($account) ? $this->account($account) : $account;

        return app(Reports::class)->balanceOf($account);
    }

    protected function project(): ClientProject
    {
        $client = Client::query()->firstOrCreate(['email' => 'sari@klien.co'], ['name' => 'Sari', 'company' => 'PT Maju', 'locale' => 'id']);

        return app(ProjectService::class)->create($client, ['title' => 'Website PT Maju', 'contract_value' => 10_000_000]);
    }

    protected function invoice(?ClientProject $project = null, int $price = 10_000_000, array $extra = []): Invoice
    {
        $project ??= $this->project();
        $billing = app(BillingService::class);
        $invoice = $billing->createInvoice($project->client, ['title' => 'DP', 'items' => [['description' => 'Jasa', 'qty' => 1, 'price' => $price]]] + $extra, $project);

        return $billing->issueInvoice($invoice);
    }

    protected function pay(Invoice $invoice, int $amount, int $withholding = 0, string $type = 'pph23', ?int $accountId = null, ?string $date = null): Payment
    {
        return app(BillingService::class)->recordPayment($invoice, $this->founder, [
            'amount' => $amount, 'withholding_amount' => $withholding, 'withholding_type' => $type,
            'method' => 'bank', 'payment_account_id' => $accountId, 'paid_at' => $date ?? today()->toDateString(),
        ]);
    }

    protected function assertBooksBalanced(): void
    {
        $tb = app(Reports::class)->trialBalance(null, today()->addYear());
        $this->assertSame($tb['total_debit'], $tb['total_credit'], 'Total debit = total kredit');
        $this->assertTrue(app(Reports::class)->balanceSheet(today()->addYear())['balanced'], 'Neraca seimbang');
    }

    // ================================================================ jurnal otomatis dari tagihan

    public function test_invoice_and_payment_post_balanced_journals_with_project_tags(): void
    {
        $bca = PaymentAccount::query()->create(['type' => 'bank', 'provider' => 'BCA', 'account_name' => 'Kodesign', 'account_number' => '123-456-7890']);
        $ledgerBca = app(Ledger::class)->ledgerFor($bca);
        $this->assertTrue($ledgerBca->is_cash);
        $this->assertSame('Bank BCA 7890', $ledgerBca->name);

        $invoice = $this->invoice();
        $this->assertSame(10_000_000, $this->balance('receivable'));
        $this->assertSame(10_000_000, $this->balance('revenue'));

        // Klien memotong PPh 23 2% → kas 9,8 jt + kredit pajak 200 rb.
        $this->pay($invoice, 9_800_000, 200_000, 'pph23', $bca->id);
        $this->assertSame(0, $this->balance('receivable'));
        $this->assertSame(9_800_000, $this->balance($ledgerBca));
        $this->assertSame(200_000, $this->balance('pph23_prepaid'));

        // Baris pendapatan ditandai project → laba per project.
        $profit = app(Reports::class)->projectProfit(now()->startOfYear(), today());
        $this->assertSame(10_000_000, $profit[0]['revenue']);
        $this->assertSame($invoice->project->code, $profit[0]['code']);
        $this->assertBooksBalanced();

        // Idempoten: sinkron ulang tidak menambah jurnal.
        $count = JournalEntry::query()->count();
        $this->artisan('kodesign:ledger-sync')->assertSuccessful();
        $this->assertSame($count, JournalEntry::query()->count());
    }

    public function test_revisions_voids_and_reversals_are_corrected_with_reversing_entries(): void
    {
        $invoice = $this->invoice();
        $billing = app(BillingService::class);

        // Revisi nilai → jurnal lama dibalik, jurnal baru diposting.
        $billing->updateInvoice($invoice, ['title' => 'DP', 'due_date' => today()->addDays(7)->toDateString(), 'items' => [['description' => 'Jasa', 'qty' => 1, 'price' => 12_000_000]]]);
        $this->assertSame(12_000_000, $this->balance('revenue'));
        $this->assertSame(3, JournalEntry::query()->where('source_type', 'invoice')->count());
        $this->assertSame(1, JournalEntry::query()->where('source_type', 'invoice')->active()->count());

        // Pembayaran lalu dibatalkan verifikasinya → piutang kembali.
        $payment = $this->pay($invoice, 5_000_000);
        $this->assertSame(7_000_000, $this->balance('receivable'));
        $billing->reversePayment($payment, 'salah catat');
        $this->assertSame(12_000_000, $this->balance('receivable'));

        // Void → pendapatan & piutang hilang.
        $billing->voidInvoice($invoice->fresh(), 'batal');
        $this->assertSame(0, $this->balance('receivable'));
        $this->assertSame(0, $this->balance('revenue'));
        $this->assertBooksBalanced();

        // Jurnal otomatis tidak bisa dibalik manual.
        $auto = JournalEntry::query()->whereNotNull('source_type')->first();
        $this->post(route('app.accounting.journals.reverse', $auto))->assertSessionHas('error');
    }

    public function test_ppn_is_booked_as_liability_when_enabled(): void
    {
        app(BillingSettings::class)->save(['ppn_enabled' => true, 'ppn_rate' => 11] + app(BillingSettings::class)->all());
        $this->invoice(null, 10_000_000, ['ppn' => true]);

        $this->assertSame(11_100_000, $this->balance('receivable'));
        $this->assertSame(10_000_000, $this->balance('revenue'));
        $this->assertSame(1_100_000, $this->balance('ppn_out'));
        $this->assertBooksBalanced();
    }

    // ================================================================ pengeluaran & jurnal manual

    public function test_expenses_are_journaled_updated_and_reversed_on_delete(): void
    {
        $project = $this->project();
        $software = Account::query()->where('code', '5-2000')->firstOrFail();
        $bank = $this->account('bank');

        // Modal awal lewat jurnal manual.
        $this->post(route('app.accounting.journals.store'), [
            'date' => today()->toDateString(), 'description' => 'Setoran modal awal',
            'lines' => [['account_id' => $bank->id, 'debit' => 50_000_000], ['account_id' => $this->account('owner_capital')->id, 'credit' => 49_000_000]],
        ])->assertSessionHas('error'); // tidak seimbang

        $this->post(route('app.accounting.journals.store'), [
            'date' => today()->toDateString(), 'description' => 'Setoran modal awal',
            'lines' => [['account_id' => $bank->id, 'debit' => 50_000_000], ['account_id' => $this->account('owner_capital')->id, 'credit' => 50_000_000]],
        ])->assertSessionHas('status');
        $this->assertSame(50_000_000, $this->balance('bank'));

        // Pengeluaran ke akun kas wajib akun beban; sumber dana wajib akun kas.
        $this->post(route('app.accounting.expenses.store'), [
            'date' => today()->toDateString(), 'account_id' => $bank->id, 'paid_from_account_id' => $bank->id, 'amount' => 1, 'description' => 'x',
        ])->assertSessionHas('error');

        $this->post(route('app.accounting.expenses.store'), [
            'date' => today()->toDateString(), 'account_id' => $software->id, 'paid_from_account_id' => $bank->id,
            'amount' => 1_500_000, 'vendor' => 'Figma', 'description' => 'Langganan Figma tahunan', 'client_project_id' => $project->id,
            'attachment' => UploadedFile::fake()->create('nota.pdf', 100, 'application/pdf'),
        ])->assertSessionHas('status');

        $expense = Expense::query()->firstOrFail();
        Storage::disk('local')->assertExists($expense->attachment_path);
        $this->assertSame(48_500_000, $this->balance('bank'));
        $this->assertSame(1_500_000, $this->balance($software));
        $this->get($expense->attachmentUrl())->assertOk();

        $this->post(route('app.accounting.expenses.update', $expense), [
            'date' => today()->toDateString(), 'account_id' => $software->id, 'paid_from_account_id' => $bank->id,
            'amount' => 2_000_000, 'description' => 'Langganan Figma tahunan', 'client_project_id' => $project->id,
        ])->assertSessionHas('status');
        $this->assertSame(48_000_000, $this->balance('bank'));

        $profit = app(Reports::class)->projectProfit(now()->startOfYear(), today());
        $this->assertSame(2_000_000, $profit[0]['expense']);

        $this->delete(route('app.accounting.expenses.destroy', $expense))->assertSessionHas('status');
        $this->assertSame(50_000_000, $this->balance('bank'));
        $this->assertSame(0, $this->balance($software));
        $this->assertBooksBalanced();

        // Jurnal manual bisa dibalik.
        $manual = JournalEntry::query()->whereNull('source_type')->whereNull('reverses_id')->firstOrFail();
        $this->post(route('app.accounting.journals.reverse', $manual), ['reason' => 'salah'])->assertSessionHas('status');
        $this->assertSame(0, $this->balance('bank'));
        $this->post(route('app.accounting.journals.reverse', $manual))->assertSessionHas('error');
    }

    public function test_locked_period_blocks_manual_entries_and_shifts_automatic_ones(): void
    {
        $this->put(route('app.accounting.lock'), ['lock_date' => today()->subDay()->toDateString()])->assertSessionHas('status');

        $this->post(route('app.accounting.journals.store'), [
            'date' => today()->subDays(3)->toDateString(), 'description' => 'Telat',
            'lines' => [['account_id' => $this->account('cash')->id, 'debit' => 100], ['account_id' => $this->account('owner_capital')->id, 'credit' => 100]],
        ])->assertSessionHas('error');

        // Invoice bertanggal di periode terkunci → jurnal digeser ke hari pertama periode terbuka.
        $project = $this->project();
        $billing = app(BillingService::class);
        $invoice = $billing->createInvoice($project->client, ['title' => 'Lama', 'issue_date' => today()->subDays(5)->toDateString(), 'due_date' => today()->toDateString(), 'items' => [['description' => 'x', 'qty' => 1, 'price' => 1_000]]], $project);
        $billing->issueInvoice($invoice);
        $entry = JournalEntry::query()->where('source_type', 'invoice')->firstOrFail();
        $this->assertSame(today()->toDateString(), $entry->date->toDateString());
    }

    // ================================================================ PPh Final

    public function test_pph_final_cash_basis_with_client_withholding_and_settlement(): void
    {
        Carbon::setTestNow('2026-11-20 10:00:00');
        $invoiceA = $this->invoice(null, 40_000_000);
        // Klien A memotong PPh Final 0,5% (Suket PP 55) di bulan Oktober.
        $this->pay($invoiceA, 39_800_000, 200_000, 'pph_final', null, '2026-10-10');

        $tax = app(TaxService::class);
        $october = $tax->compute(2026, 10);
        $this->assertSame(40_000_000, $october['turnover']);
        $this->assertSame(200_000, $october['tax_amount']);
        $this->assertSame(200_000, $october['withheld_amount']);

        $this->post(route('app.accounting.tax.accrue'), ['year' => 2026, 'month' => 10])->assertSessionHas('status');
        $period = TaxPeriod::query()->firstOrFail();
        $this->assertSame(0, $period->payable(), 'Sudah dipotong klien seluruhnya');
        $this->assertSame(200_000, $this->balance('pph_final_expense'));
        $this->assertSame(0, $this->balance('pph_final_payable'));

        // November: dibayar tanpa potongan → harus disetor sendiri.
        $invoiceB = $this->invoice(null, 20_000_000);
        $this->pay($invoiceB, 20_000_000);
        $this->post(route('app.accounting.tax.accrue'), ['year' => 2026, 'month' => 11])->assertSessionHas('status');
        $november = TaxPeriod::query()->where('month', 11)->firstOrFail();
        $this->assertSame(100_000, $november->payable());
        $this->assertSame(100_000, $this->balance('pph_final_payable'));

        // Catat ulang → tidak dobel.
        $this->post(route('app.accounting.tax.accrue'), ['year' => 2026, 'month' => 11]);
        $this->assertSame(100_000, $this->balance('pph_final_payable'));

        // Setor (NTPN) → utang lunas, kas berkurang; tidak bisa dihitung ulang sebelum setoran dibatalkan.
        $this->post(route('app.accounting.tax.pay', $november), ['paid_at' => '2026-11-20', 'account_id' => $this->account('bank')->id, 'amount' => 100_000, 'reference' => 'NTPN123'])
            ->assertSessionHas('status');
        $this->assertSame(0, $this->balance('pph_final_payable'));
        $this->post(route('app.accounting.tax.accrue'), ['year' => 2026, 'month' => 11])->assertSessionHas('error');
        $this->delete(route('app.accounting.tax.unpay', $november))->assertSessionHas('status');
        $this->assertSame(100_000, $this->balance('pph_final_payable'));
        $this->assertBooksBalanced();

        $this->get(route('app.accounting.tax', ['year' => 2026]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('App/Accounting/Tax')->has('rows', 11)->where('rows.9.recorded.withheld_amount', 200_000));
        Carbon::setTestNow();
    }

    public function test_pph_final_threshold_and_accrual_basis(): void
    {
        Carbon::setTestNow('2026-03-15 10:00:00');
        $settings = app(BillingSettings::class);
        $settings->save(['pph_final_basis' => 'accrual', 'pph_final_threshold' => 500_000_000] + $settings->all());

        $billing = app(BillingService::class);
        $project = $this->project();
        foreach ([1 => 300_000_000, 2 => 300_000_000] as $month => $amount) {
            $invoice = $billing->createInvoice($project->client, ['title' => "M{$month}", 'issue_date' => "2026-0{$month}-05", 'due_date' => "2026-0{$month}-20", 'items' => [['description' => 'x', 'qty' => 1, 'price' => $amount]]], $project);
            $billing->issueInvoice($invoice);
        }

        $tax = app(TaxService::class);
        $this->assertSame(0, $tax->compute(2026, 1)['tax_amount'], 'Masih di bawah Rp 500 jt');
        $february = $tax->compute(2026, 2);
        $this->assertSame(100_000_000, $february['taxable_turnover'], 'Hanya bagian di atas Rp 500 jt');
        $this->assertSame(500_000, $february['tax_amount']);
        Carbon::setTestNow();
    }

    // ================================================================ layar & ekspor

    public function test_accounting_screens_render_and_csv_export_is_safe(): void
    {
        $invoice = $this->invoice();
        $this->pay($invoice, 10_000_000);
        Expense::query()->count();

        $this->get(route('app.accounting.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('App/Accounting/Dashboard')->where('month.revenue', 10_000_000)->where('totalCash', 10_000_000)->has('monthly', 12));
        $this->get(route('app.accounting.reports', ['type' => 'pl']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('report.net', 10_000_000));
        $this->get(route('app.accounting.reports', ['type' => 'bs']))->assertOk()->assertInertia(fn (Assert $page) => $page->where('report.balanced', true));
        $this->get(route('app.accounting.reports', ['type' => 'tb']))->assertOk();
        $this->get(route('app.accounting.reports', ['type' => 'projects', 'from' => 'bukan-tanggal']))->assertOk();
        $this->get(route('app.accounting.ledger', ['account' => $this->account('bank')->id]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('App/Accounting/Ledger')->where('ledger.closing', 10_000_000));
        $this->get(route('app.accounting.journals.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('entries.data', 2));
        $this->get(route('app.accounting.expenses.index'))->assertOk();
        $this->get(route('app.accounting.accounts.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Accounting/Accounts'));

        // Ekspor CSV: deskripsi berawalan "=" dinetralkan (anti formula injection).
        $this->post(route('app.accounting.journals.store'), [
            'date' => today()->toDateString(), 'description' => '=HYPERLINK("http://jahat")',
            'lines' => [['account_id' => $this->account('cash')->id, 'debit' => 1000], ['account_id' => $this->account('owner_capital')->id, 'credit' => 1000]],
        ]);
        $csv = $this->get(route('app.accounting.export', ['type' => 'ledger', 'account' => $this->account('cash')->id]))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('Saldo awal', $csv);
        $pl = $this->get(route('app.accounting.export', ['type' => 'pl']))->streamedContent();
        $this->assertStringContainsString('LABA BERSIH', $pl);

        // Akun baru: kode mengikuti tipe; akun sistem/terpakai tidak bisa dihapus.
        $this->post(route('app.accounting.accounts.store'), ['type' => 'expense', 'code' => '1-9999', 'name' => 'Salah'])->assertSessionHas('error');
        $this->post(route('app.accounting.accounts.store'), ['type' => 'expense', 'name' => 'Beban Pelatihan'])->assertSessionHas('status');
        $this->assertNotNull(Account::query()->where('name', 'Beban Pelatihan')->where('code', 'like', '5-9%')->first());
        $this->delete(route('app.accounting.accounts.destroy', $this->account('bank')))->assertSessionHas('error');
        $this->put(route('app.accounting.accounts.update', $this->account('bank')), ['name' => 'Bank', 'is_active' => false])->assertSessionHas('error');

        // Klien tidak bisa mengakses pembukuan.
        auth('web')->logout();
        $this->actingAs($invoice->client, 'client')->get(route('app.accounting.dashboard'))->assertRedirect('/admin/login');
    }
}
