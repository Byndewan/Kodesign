<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientProject;
use App\Models\Payment;
use App\Models\ProjectFile;
use App\Models\User;
use App\Realtime\Realtime;
use App\Rules\SafeUrl;
use App\Services\Billing\BillingService;
use App\Services\Business\ProjectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Regresi hasil audit keamanan. */
class SecurityTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
    }

    protected function project(): ClientProject
    {
        $client = Client::query()->create([
            'name' => 'Sari', 'email' => 'sari@klien.co', 'locale' => 'id', 'notes' => 'RAHASIA: klien sering telat bayar',
            'password' => 'rahasia123', 'activated_at' => now(),
        ]);

        return app(ProjectService::class)->create($client, ['title' => 'Website Sari', 'contract_value' => 10_000_000]);
    }

    // ================================================================ peran

    public function test_roles_limit_finance_profit_sharing_and_team_management(): void
    {
        $founder = User::factory()->create(['role' => 'founder']);
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create(['role' => 'staff']);
        $project = $this->project();

        $finance = ['/app/invoices', '/app/quotes', '/app/payments', '/app/recurring', '/app/accounting', '/app/accounting/journals', '/app/accounting/tax', '/app/settings/billing', '/app/settings/integrations'];
        $founderOnly = ['/app/profit', '/app/team'];
        $everyone = ['/app', '/app/leads', '/app/projects', "/app/projects/{$project->code}", '/app/reviews', '/app/cms', '/app/cms/pages', '/app/cms/chat'];

        foreach ($everyone as $url) {
            $this->actingAs($staff, 'web')->get($url)->assertOk();
        }
        foreach ([...$finance, ...$founderOnly] as $url) {
            $this->actingAs($staff, 'web')->get($url)->assertForbidden();
        }
        foreach ($finance as $url) {
            $this->actingAs($admin, 'web')->get($url)->assertOk();
        }
        foreach ($founderOnly as $url) {
            $this->actingAs($admin, 'web')->get($url)->assertForbidden();
            $this->actingAs($founder, 'web')->get($url)->assertOk();
        }

        // Staf tidak bisa menaikkan perannya sendiri (rute tim hanya founder).
        $this->actingAs($staff, 'web')->put(route('app.team.update', $staff), ['name' => 'X', 'role' => 'founder', 'is_active' => true])->assertForbidden();
        $this->assertSame('staff', $staff->fresh()->role);

        // Data keuangan tidak ikut terkirim ke staf; menu disaring.
        $this->actingAs($staff, 'web')->get("/app/projects/{$project->code}")->assertInertia(fn (Assert $p) => $p
            ->where('invoices', [])->where('quotes', [])->where('can.finance', false)->where('can.founder', false));
        $this->actingAs($admin, 'web')->get('/app')->assertInertia(fn (Assert $p) => $p->where('can.finance', true)->where('can.founder', false));
    }

    public function test_at_least_one_active_founder_always_remains(): void
    {
        $founder = User::factory()->create(['role' => 'founder']);
        $other = User::factory()->create(['role' => 'founder']);
        // Founder bawaan seeder dinonaktifkan agar skenario "founder terakhir" benar-benar terjadi.
        User::query()->whereKeyNot([$founder->id, $other->id])->update(['is_active' => false]);

        $this->actingAs($founder, 'web')->put(route('app.team.update', $other), ['name' => $other->name, 'role' => 'admin', 'is_active' => true])->assertSessionHas('status');
        // Sekarang tinggal satu founder → tidak boleh menurunkan diri sendiri.
        $this->put(route('app.team.update', $founder), ['name' => $founder->name, 'role' => 'admin', 'is_active' => true])->assertSessionHas('error');
        $this->assertSame('founder', $founder->fresh()->role);
    }

    // ================================================================ kebocoran data ke klien

    public function test_portal_does_not_leak_internal_notes_or_hidden_files(): void
    {
        $founder = User::factory()->create(['role' => 'founder']);
        $project = $this->project();
        $client = $project->client;

        // Lampiran permintaan yang disembunyikan tim.
        $this->actingAs($founder, 'web');
        $request = app(ProjectService::class)->createRequest($project, $founder, ['title' => 'Revisi', 'type' => 'revision', 'priority' => 'normal'], [UploadedFile::fake()->create('internal.pdf', 10, 'application/pdf')]);
        ProjectFile::query()->where('project_request_id', $request->id)->update(['visible_to_client' => false]);

        // Pembayaran dicatat tim dengan catatan internal.
        $billing = app(BillingService::class);
        $invoice = $billing->issueInvoice($billing->createInvoice($client, ['title' => 'DP', 'items' => [['description' => 'x', 'qty' => 1, 'price' => 1_000_000]]], $project));
        $billing->recordPayment($invoice, $founder, ['amount' => 500_000, 'method' => 'bank', 'paid_at' => today()->toDateString(), 'notes' => 'INTERNAL: cek mutasi BCA']);
        auth('web')->logout();

        $this->actingAs($client, 'client')->get(route('portal.profile'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->missing('client.notes'))
            ->assertDontSee('RAHASIA');
        $this->get(route('portal.projects.show', $project))->assertInertia(fn (Assert $p) => $p->where('requests.0.files', []));
        $this->get(route('portal.invoices.show', $invoice))->assertInertia(fn (Assert $p) => $p->where('payments.0.notes', null))
            ->assertDontSee('INTERNAL');
        $this->assertSame(1, Payment::query()->count());
    }

    public function test_deactivated_team_members_lose_realtime_channels(): void
    {
        $channels = Broadcast::getChannels();
        $active = User::factory()->create(['role' => 'staff']);
        $inactive = User::factory()->create(['role' => 'founder', 'is_active' => false]);

        foreach (['admin', 'chat.{publicId}', 'client-project.{projectId}', 'client.{clientId}', Realtime::PRESENCE_CHANNEL] as $name) {
            $callback = $channels[$name];
            $this->assertNotEmpty($callback($active, 1), $name);
            $this->assertEmpty($callback($inactive, 1), $name);
        }

        // Daftar presence terlihat pengunjung → tanpa nama/email admin.
        $this->assertSame(['id' => 'admin-'.$active->id, 'type' => 'admin'], $channels[Realtime::PRESENCE_CHANNEL]($active));

        // Klien hanya channel miliknya.
        $project = $this->project();
        $this->assertTrue($channels['client.{clientId}']($project->client, $project->client_id));
        $this->assertFalse($channels['client.{clientId}']($project->client, $project->client_id + 1));
        $this->assertFalse($channels['client-project.{projectId}']($project->client, $project->id + 1));
    }

    // ================================================================ input & header

    public function test_safe_url_rejects_protocol_relative_and_script_urls(): void
    {
        foreach (['//evil.com', '/\\evil.com', 'javascript:alert(1)', 'data:text/html,x', 'https://ok.com/a b'] as $bad) {
            $this->assertFalse(SafeUrl::isValid($bad), $bad);
        }
        foreach (['/projects', '#contact', 'mailto:a@b.co', 'https://kodesign.id/x'] as $good) {
            $this->assertTrue(SafeUrl::isValid($good), $good);
        }
    }

    public function test_security_headers_and_admin_login_rate_limit(): void
    {
        $this->get('/id')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertStringContainsString("object-src 'none'", $this->get('/id')->headers->get('Content-Security-Policy'));

        // Banyak email berbeda dari satu IP → dibatasi per IP.
        for ($i = 0; $i < 20; $i++) {
            $this->post('/admin/login', ['email' => "coba{$i}@x.co", 'password' => 'salah']);
        }
        $this->post('/admin/login', ['email' => 'lain@x.co', 'password' => 'salah'])->assertStatus(429);
    }

    public function test_admin_login_lockout_counts_only_failures_per_email_across_ips(): void
    {
        $user = User::factory()->create(['email' => 'tim@kodesign.id', 'password' => 'BenarSekali123']);
        $login = fn (string $ip, string $password) => $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->post('/admin/login', ['email' => 'tim@kodesign.id', 'password' => $password]);

        // Login sukses berulang kali tidak pernah terkunci.
        for ($i = 0; $i < 12; $i++) {
            $login('10.0.0.1', 'BenarSekali123')->assertRedirect(route('app.dashboard'));
            auth('web')->logout();
        }

        // 10 tebakan gagal dari 10 IP berbeda → email terkunci, bahkan dengan sandi benar dari IP baru.
        for ($i = 0; $i < 10; $i++) {
            $login("10.0.1.{$i}", 'salah')->assertSessionHasErrors('email');
        }
        $login('10.0.2.1', 'BenarSekali123')->assertSessionHasErrors('email');
        $this->assertGuest('web');
        $this->assertNotNull($user->fresh());
    }
}
