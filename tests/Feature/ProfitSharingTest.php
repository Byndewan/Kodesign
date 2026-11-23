<?php

namespace Tests\Feature;

use App\Mail\TeamNotification;
use App\Models\Account;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\Expense;
use App\Models\ProfitDistribution;
use App\Models\ProfitShareScheme;
use App\Models\User;
use App\Services\Accounting\Ledger;
use App\Services\Accounting\Reports;
use App\Services\Billing\BillingService;
use App\Services\Business\ProjectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ProfitSharingTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected User $raka;

    protected User $dina;

    protected User $budi;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        $this->raka = User::factory()->create(['name' => 'Raka', 'email' => 'raka@kodesign.id']);
        $this->dina = User::factory()->create(['name' => 'Dina', 'email' => 'dina@kodesign.id']);
        $this->budi = User::factory()->create(['name' => 'Budi', 'email' => 'budi@kodesign.id']);
        $this->actingAs($this->raka, 'web');
    }

    protected function balance(string $key): int
    {
        return app(Reports::class)->balanceOf(app(Ledger::class)->account($key));
    }

    protected function scheme(): ProfitShareScheme
    {
        $this->post(route('app.profit.schemes.store'), [
            'name' => 'Standar founder', 'basis' => 'any', 'is_default' => true,
            'members' => [
                ['user_id' => $this->raka->id, 'percent' => 30],
                ['user_id' => $this->dina->id, 'percent' => 30],
                ['user_id' => $this->budi->id, 'percent' => 20],
                ['user_id' => null, 'label' => 'Dana cadangan', 'percent' => 20],
            ],
        ])->assertSessionHas('status');

        return ProfitShareScheme::query()->firstOrFail();
    }

    /** Project dengan invoice 20 jt yang sudah dibayar penuh + beban project 2 jt. */
    protected function paidProject(int $price = 20_000_000): ClientProject
    {
        $client = Client::query()->firstOrCreate(['email' => 'sari@klien.co'], ['name' => 'Sari', 'locale' => 'id']);
        $project = app(ProjectService::class)->create($client, ['title' => 'Website Sari', 'contract_value' => $price]);
        $billing = app(BillingService::class);
        $invoice = $billing->issueInvoice($billing->createInvoice($client, ['title' => 'Lunas', 'items' => [['description' => 'Jasa', 'qty' => 1, 'price' => $price]]], $project));
        $billing->recordPayment($invoice, $this->raka, ['amount' => $price, 'method' => 'bank', 'paid_at' => today()->toDateString()]);

        $this->post(route('app.accounting.expenses.store'), [
            'date' => today()->toDateString(), 'account_id' => Account::query()->where('code', '5-1100')->value('id'),
            'paid_from_account_id' => app(Ledger::class)->account('bank')->id, 'amount' => 2_000_000,
            'description' => 'Freelancer ilustrasi', 'client_project_id' => $project->id,
        ])->assertSessionHas('status');

        return $project;
    }

    public function test_scheme_must_total_100_percent_with_unique_members(): void
    {
        $this->post(route('app.profit.schemes.store'), ['name' => 'X', 'basis' => 'any', 'members' => [
            ['user_id' => $this->raka->id, 'percent' => 60], ['user_id' => $this->dina->id, 'percent' => 30],
        ]])->assertSessionHas('error');

        $this->post(route('app.profit.schemes.store'), ['name' => 'X', 'basis' => 'any', 'members' => [
            ['user_id' => $this->raka->id, 'percent' => 50], ['user_id' => $this->raka->id, 'percent' => 50],
        ]])->assertSessionHas('error');

        $scheme = $this->scheme();
        $this->assertCount(4, $scheme->members);
        $this->assertTrue($scheme->is_default);

        // Skema kedua jadi default → yang lama bukan default lagi.
        $this->post(route('app.profit.schemes.store'), ['name' => 'Rata', 'basis' => 'monthly', 'is_default' => true, 'members' => [
            ['user_id' => $this->raka->id, 'percent' => 33.34], ['user_id' => $this->dina->id, 'percent' => 33.33], ['user_id' => $this->budi->id, 'percent' => 33.33],
        ]])->assertSessionHas('status');
        $this->assertFalse($scheme->fresh()->is_default);
    }

    public function test_project_distribution_flow_with_journals_payouts_and_no_double_counting(): void
    {
        $scheme = $this->scheme();
        $project = $this->paidProject();

        // Usulan = 20 jt diterima − 2 jt beban − PPh Final 0,5% (100 rb) = 17,9 jt.
        $preview = $this->getJson(route('app.profit.preview', ['basis' => 'project', 'client_project_id' => $project->id]))->assertOk()->json();
        $this->assertSame(17_900_000, $preview['suggested']);

        // Nominal manual tanpa catatan ditolak.
        $this->post(route('app.profit.store'), ['basis' => 'project', 'client_project_id' => $project->id, 'scheme_id' => $scheme->id, 'amount' => 10_000_000])
            ->assertSessionHas('error');

        $this->post(route('app.profit.store'), ['basis' => 'project', 'client_project_id' => $project->id, 'scheme_id' => $scheme->id])->assertRedirect();
        $distribution = ProfitDistribution::query()->with('shares')->firstOrFail();
        $this->assertSame('draft', $distribution->status);
        $this->assertSame(17_900_000, $distribution->shares->sum('amount'), 'Total porsi = nominal (pembulatan masuk dana cadangan)');
        $this->assertSame([5_370_000, 5_370_000, 3_580_000, 3_580_000], $distribution->shares->pluck('amount')->all());

        // Draf belum dijurnal; setujui → Dr Pembagian Laba / Cr Utang Bagi Hasil (porsi founder saja).
        $this->assertSame(0, $this->balance('profit_share_payable'));
        $this->post(route('app.profit.approve', $distribution))->assertSessionHas('status');
        $this->assertSame(14_320_000, $this->balance('profit_share_payable'));
        $this->assertSame(-14_320_000, $this->balance('profit_distribution'));
        Mail::assertQueued(TeamNotification::class, fn ($mail) => $mail->hasTo('dina@kodesign.id') && str_contains($mail->title, '5.370.000'));
        Mail::assertNotQueued(TeamNotification::class, fn ($mail) => $mail->hasTo('raka@kodesign.id') && str_contains($mail->title, '3.580.000'));

        // Setelah disetujui, usulan berikutnya untuk project yang sama = 0 (tidak dobel).
        $again = $this->getJson(route('app.profit.preview', ['basis' => 'project', 'client_project_id' => $project->id]))->json();
        $this->assertSame(0, $again['suggested']);
        $this->post(route('app.profit.store'), ['basis' => 'project', 'client_project_id' => $project->id, 'scheme_id' => $scheme->id])->assertSessionHas('error');

        // Cairkan semua porsi founder → status "paid", kas berkurang.
        $bankBefore = $this->balance('bank');
        $bank = app(Ledger::class)->account('bank');
        $retained = $distribution->shares->firstWhere('retained', true);
        $this->post(route('app.profit.shares.pay', $retained), ['paid_at' => today()->toDateString(), 'account_id' => $bank->id])->assertSessionHas('error');

        foreach ($distribution->shares->where('retained', false) as $share) {
            $this->post(route('app.profit.shares.pay', $share), ['paid_at' => today()->toDateString(), 'account_id' => $bank->id, 'reference' => 'TRF'])->assertSessionHas('status');
        }
        $this->assertSame('paid', $distribution->fresh()->status);
        $this->assertSame(0, $this->balance('profit_share_payable'));
        $this->assertSame($bankBefore - 14_320_000, $this->balance('bank'));
        $this->assertTrue(app(Reports::class)->balanceSheet(today())['balanced']);

        // Tidak bisa dibatalkan selama ada yang cair; batalkan pencairan dulu.
        $this->post(route('app.profit.cancel', $distribution))->assertSessionHas('error');
        foreach ($distribution->shares->where('retained', false) as $share) {
            $this->delete(route('app.profit.shares.unpay', $share))->assertSessionHas('status');
        }
        $this->assertSame('approved', $distribution->fresh()->status);
        $this->post(route('app.profit.cancel', $distribution))->assertSessionHas('status');
        $this->assertSame(0, $this->balance('profit_share_payable'));
        $this->assertSame(0, $this->balance('profit_distribution'));
        $this->assertSame($bankBefore, $this->balance('bank'));

        // Setelah dibatalkan, laba project bisa dibagi lagi.
        $this->assertSame(17_900_000, $this->getJson(route('app.profit.preview', ['basis' => 'project', 'client_project_id' => $project->id]))->json('suggested'));
    }

    public function test_monthly_distribution_subtracts_project_distributions_and_pending_tax(): void
    {
        $scheme = $this->scheme();
        $project = $this->paidProject();
        $year = now()->year;
        $month = now()->month;

        // Laba bulan ini 18 jt; PPh Final belum dicatat → estimasi 100 rb dikurangi.
        $monthly = $this->getJson(route('app.profit.preview', ['basis' => 'monthly', 'year' => $year, 'month' => $month]))->json();
        $this->assertSame(17_900_000, $monthly['suggested']);

        // Pembagian per project disetujui bulan ini → tidak boleh dibagi lagi lewat pembagian bulanan.
        $this->post(route('app.profit.store'), ['basis' => 'project', 'client_project_id' => $project->id, 'scheme_id' => $scheme->id, 'approve' => true])->assertRedirect();
        $this->assertSame(0, $this->getJson(route('app.profit.preview', ['basis' => 'monthly', 'year' => $year, 'month' => $month]))->json('suggested'));

        // Bulan yang belum berjalan ditolak.
        $this->getJson(route('app.profit.preview', ['basis' => 'monthly', 'year' => $year + 1, 'month' => 1]))->assertStatus(422);
    }

    public function test_approval_is_blocked_when_numbers_changed_since_draft(): void
    {
        $scheme = $this->scheme();
        $project = $this->paidProject();

        $this->post(route('app.profit.store'), ['basis' => 'project', 'client_project_id' => $project->id, 'scheme_id' => $scheme->id]);
        $this->post(route('app.profit.store'), ['basis' => 'project', 'client_project_id' => $project->id, 'scheme_id' => $scheme->id]);
        [$first, $second] = ProfitDistribution::query()->orderBy('id')->get();

        $this->post(route('app.profit.approve', $first))->assertSessionHas('status');
        $this->post(route('app.profit.approve', $second))->assertSessionHas('error');
        $this->assertSame('draft', $second->fresh()->status);
    }

    public function test_screens_render_and_scheme_in_use_is_deactivated_not_deleted(): void
    {
        $scheme = $this->scheme();
        $project = $this->paidProject();
        $this->post(route('app.profit.store'), ['basis' => 'project', 'client_project_id' => $project->id, 'scheme_id' => $scheme->id, 'approve' => true]);
        $distribution = ProfitDistribution::query()->firstOrFail();

        $this->get(route('app.profit.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('App/Profit/Index')->has('distributions.data', 1)->has('schemes', 1)->where('mine.pending', 5_370_000));
        $this->get(route('app.profit.show', $distribution))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('App/Profit/Show')->has('distribution.shares', 4)->has('distribution.calculation.lines'));

        $this->delete(route('app.profit.schemes.destroy', $scheme))->assertSessionHas('status');
        $this->assertFalse($scheme->fresh()->is_active);

        // Jurnal bagi hasil tampil dengan link ke pembagiannya.
        $this->get(route('app.accounting.journals.index'))->assertInertia(fn (Assert $page) => $page
            ->where('entries.data', fn ($entries) => collect($entries)->contains(fn ($e) => ($e['source']['label'] ?? null) === 'Bagi hasil')));
        Expense::query()->count();
    }
}
