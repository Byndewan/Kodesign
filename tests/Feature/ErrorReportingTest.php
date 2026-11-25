<?php

namespace Tests\Feature;

use App\Mail\TeamNotification;
use App\Models\Client;
use App\Models\ErrorGroup;
use App\Models\ErrorReport;
use App\Models\User;
use App\Support\Errors\ErrorReporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

/** Error teknis: pengguna hanya melihat kode referensi; detail tersimpan untuk Mode Developer. */
class ErrorReportingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $boom = fn () => throw new RuntimeException('SQL rahasia: select * from clients');
        Route::middleware('web')->match(['get', 'post'], '/id/__boom', $boom);
        Route::middleware(['web', 'portal.locale', 'inertia'])->match(['get', 'post'], '/portal/__boom', $boom);
        Route::middleware(['web', 'auth:web', 'inertia'])->get('/app/__boom', $boom);
        Route::middleware('web')->get('/__other', fn () => throw new \LogicException('jenis lain'));
    }

    private function client(string $locale = 'id'): Client
    {
        return Client::query()->create([
            'name' => 'Sari Wijaya', 'email' => 'sari@klien.co', 'locale' => $locale,
            'password' => 'rahasia123', 'activated_at' => now(),
        ]);
    }

    private function developer(): User
    {
        return User::factory()->create(['email' => 'dev@test.local', 'role' => 'founder', 'is_developer' => true]);
    }

    public function test_public_error_shows_only_a_reference_code_and_stores_the_details(): void
    {
        $response = $this->get('/id/__boom')->assertStatus(500);

        $report = ErrorReport::query()->with('group')->sole();
        $this->assertMatchesRegularExpression('/^ERR-\d{4}-[A-Z0-9]{5}$/', $report->code);
        $response->assertSee($report->code)->assertSee('Maaf, ada kendala di sistem kami')
            ->assertDontSee('SQL rahasia')->assertDontSee('RuntimeException');

        $this->assertSame('public', $report->area);
        $this->assertSame(RuntimeException::class, $report->group->exception);
        $this->assertSame('SQL rahasia: select * from clients', $report->group->message);
        $this->assertStringContainsString('tests/Feature/ErrorReportingTest.php', $report->group->file);
        $this->assertNotEmpty($report->trace);
    }

    public function test_portal_page_error_renders_the_error_page_in_the_clients_language(): void
    {
        $client = $this->client('en');

        $this->actingAs($client, 'client')->get('/portal/__boom')->assertStatus(500)
            ->assertInertia(fn (Assert $page) => $page->component('Error')
                ->where('title', 'Sorry, something went wrong on our side')
                ->where('reference.code', ErrorReport::query()->value('code'))
                ->where('home.url', route('portal.dashboard')));

        $report = ErrorReport::query()->sole();
        $this->assertSame('portal', $report->area);
        $this->assertSame(['client', $client->id, 'Sari Wijaya'], [$report->actor_type, $report->actor_id, $report->actor_name]);
    }

    public function test_failed_portal_action_returns_to_the_page_with_a_coded_toast_and_hides_secrets(): void
    {
        $client = $this->client();
        $this->actingAs($client, 'client')->from(route('portal.dashboard'))
            ->post('/portal/__boom', ['note' => 'Halo', 'password' => 'rahasia123', 'nested' => ['api_key' => 'abc']], ['X-Inertia' => 'true'])
            ->assertRedirect(route('portal.dashboard'))
            ->assertSessionHas('error_code', ErrorReport::query()->value('code'));

        $report = ErrorReport::query()->sole();
        $this->assertSame('Halo', $report->input['note']);
        $this->assertSame('[disensor]', $report->input['password']);
        $this->assertSame('[disensor]', $report->input['nested']['api_key']);

        // Halaman berikutnya membawa kode + tombol WhatsApp (nomor dari pengaturan kontak).
        $this->get(route('portal.dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('flash.error_ref.code', $report->code)
            ->where('flash.error_ref.whatsapp_url', fn ($url) => str_starts_with($url, 'https://wa.me/') && str_contains(urldecode($url), $report->code))
            ->where('flash.error_ref.details_url', null));
    }

    public function test_json_requests_receive_the_code_without_details(): void
    {
        $this->getJson('/id/__boom')->assertStatus(500)
            ->assertJson(['error_code' => ErrorReport::query()->value('code')])
            ->assertJsonMissing(['message' => 'SQL rahasia: select * from clients']);
    }

    public function test_repeated_errors_are_grouped_and_a_resolved_error_that_returns_is_reopened(): void
    {
        $this->get('/id/__boom');
        $this->get('/id/__boom');
        $this->get('/__other');

        $this->assertSame(2, ErrorGroup::query()->count());
        $group = ErrorGroup::query()->where('exception', RuntimeException::class)->sole();
        $this->assertSame(2, $group->occurrences);
        $this->assertSame(2, $group->reports()->count());

        $group->update(['status' => 'resolved', 'resolved_at' => now()]);
        $this->get('/id/__boom');
        $this->assertSame('new', $group->fresh()->status);
        $this->assertNull($group->fresh()->resolved_at);
    }

    public function test_the_user_still_gets_a_code_when_the_error_cannot_be_stored(): void
    {
        Schema::drop('error_reports');

        $response = $this->get('/id/__boom')->assertStatus(500);
        $this->assertMatchesRegularExpression('/ERR-\d{4}-[A-Z0-9]{5}/', $response->getContent());
    }

    public function test_expected_errors_are_not_recorded(): void
    {
        $client = $this->client();
        $this->actingAs($client, 'client')->get('/portal/projects/TIDAK-ADA')->assertNotFound();
        $this->put(route('portal.profile.update'), [])->assertSessionHasErrors('name');

        $this->assertSame(0, ErrorReport::query()->count());
    }

    public function test_developers_are_alerted_once_per_new_client_facing_error(): void
    {
        $this->developer();
        User::factory()->create(['email' => 'bukan-dev@test.local', 'is_developer' => false]);

        $this->get('/id/__boom');
        $this->get('/id/__boom');

        Mail::assertQueued(TeamNotification::class, 1);
        Mail::assertQueued(TeamNotification::class, fn ($mail) => $mail->hasTo('dev@test.local')
            && str_contains($mail->body, ErrorReport::query()->oldest('id')->value('code'))
            // Tanpa pesan error mentah / nama class di email.
            && ! str_contains($mail->title.$mail->intro.$mail->body, 'SQL rahasia')
            && ! str_contains($mail->title.$mail->intro.$mail->body, 'RuntimeException'));
    }

    public function test_an_existing_error_first_hitting_a_client_alerts_developers(): void
    {
        $dev = $this->developer();

        // Pertama dialami tim di panel → hanya badge, tanpa email.
        $this->actingAs($dev, 'web')->get('/app/__boom')->assertStatus(500);
        Mail::assertNothingQueued();

        // Jenis error yang sama kini dialami pengunjung → email.
        auth('web')->logout();
        $this->get('/id/__boom');
        Mail::assertQueued(TeamNotification::class, fn ($mail) => str_contains($mail->title, 'kini dialami klien'));

        // Kejadian berikutnya di situs publik tidak mengirim email lagi.
        $this->get('/id/__boom');
        Mail::assertQueued(TeamNotification::class, 1);
    }

    public function test_stored_urls_and_whatsapp_text_hide_tokens_and_signatures(): void
    {
        $token = str_repeat('a1B2', 12);
        Route::middleware('web')->get('/id/__boom/{token}', fn () => throw new RuntimeException('x'));

        $this->get("/id/__boom/{$token}?signature=abc123&expires=999&page=2")->assertStatus(500);

        $url = ErrorReport::query()->sole()->url;
        $this->assertStringNotContainsString($token, $url);
        $this->assertStringNotContainsString('abc123', $url);
        $this->assertStringContainsString('page=2', $url);
        $this->assertStringContainsString('signature=disensor', $url);

        $this->assertSame('https://contoh.co/q/abcd…?token=disensor', ErrorReporter::safeUrl('https://contoh.co/q/'.str_repeat('abcd', 10).'?token=rahasia'));
    }

    public function test_every_occurrence_is_stored_until_the_hourly_flood_limit(): void
    {
        $this->get('/id/__boom');
        $this->get('/id/__boom');
        $this->assertSame(2, ErrorReport::query()->whereNotNull('trace')->count(), 'Setiap kejadian disimpan lengkap.');

        // Simulasikan banjir: sudah mencapai batas per jam.
        $report = ErrorReport::query()->first();
        $rows = array_map(fn ($i) => ['error_group_id' => $report->error_group_id, 'code' => 'TEST-'.$i, 'area' => 'public', 'created_at' => now()], range(1, ErrorReporter::HOURLY_ROW_LIMIT - 2));
        foreach (array_chunk($rows, 200) as $chunk) {
            ErrorReport::query()->insert($chunk);
        }

        $this->get('/id/__boom')->assertStatus(500);
        $this->assertSame(ErrorReporter::HOURLY_ROW_LIMIT, ErrorReport::query()->count(), 'Di atas batas tidak ditambah baris.');
        $this->assertSame(3, ErrorGroup::query()->sole()->occurrences, 'Jumlah kejadian tetap dihitung.');
    }

    public function test_only_developers_can_open_developer_mode_and_look_up_codes(): void
    {
        $this->get('/id/__boom');
        $report = ErrorReport::query()->sole();

        $founder = User::factory()->create(['role' => 'founder', 'is_developer' => false]);
        $this->actingAs($founder, 'web')->get(route('app.developer.index'))->assertForbidden();

        $dev = $this->developer();
        $this->actingAs($dev, 'web')->get(route('app.developer.index'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('App/Developer/Index')->where('stats.new', 1)->has('checks'));

        $this->get(route('app.developer.lookup', ['code' => strtolower($report->code)]))
            ->assertRedirect(route('app.developer.errors.show', ['group' => $report->error_group_id, 'report' => $report->id]));
        $this->get(route('app.developer.errors.show', ['group' => $report->error_group_id, 'report' => $report->id]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('App/Developer/ErrorShow')->where('report.code', $report->code));

        // Kode yang tidak ada di database → dicari di log.
        $this->get(route('app.developer.lookup', ['code' => 'ERR-2611-ZZZZZ']))->assertRedirect(route('app.developer.logs', ['search' => 'ERR-2611-ZZZZZ', 'level' => 'debug', 'period' => 'all']));

        $this->get(route('app.developer.errors.index'))->assertOk();
        $this->get(route('app.developer.jobs.index'))->assertOk();
        $this->get(route('app.developer.logs'))->assertOk();

        $this->put(route('app.developer.errors.update', $report->error_group_id), ['status' => 'resolved', 'note' => 'Diperbaiki di commit abc'])->assertSessionHas('status');
        $group = $report->group->fresh();
        $this->assertSame('resolved', $group->status);
        $this->assertSame($dev->id, $group->resolved_by);

        // Developer melihat tautan "Lihat detail" pada kode error di panel.
        $this->actingAs($dev, 'web')->get('/app/__boom')->assertStatus(500)
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('reference.details_url', fn ($url) => str_contains($url, '/app/developer/lookup')));
    }

    public function test_founders_grant_developer_access_from_the_team_page(): void
    {
        $founder = User::factory()->create(['role' => 'founder']);
        $member = User::factory()->create(['role' => 'staff', 'name' => 'Raka']);

        $this->actingAs($founder, 'web')->put(route('app.team.update', $member), [
            'name' => 'Raka', 'role' => 'staff', 'is_active' => true, 'is_developer' => true,
        ])->assertSessionHas('status');
        $this->assertTrue($member->fresh()->isDeveloper());

        $this->actingAs($member->fresh(), 'web')->get(route('app.developer.index'))->assertOk();
        $this->get(route('app.dashboard'))->assertInertia(fn (Assert $page) => $page->where('can.developer', true));
    }

    public function test_old_error_records_are_pruned(): void
    {
        $this->get('/id/__boom');
        ErrorReport::query()->update(['created_at' => now()->subDays(91)]);
        ErrorGroup::query()->update(['last_seen_at' => now()->subDays(91)]);

        $this->artisan('codevas:prune-errors')->assertSuccessful();
        $this->assertSame(0, ErrorReport::query()->count());
        $this->assertSame(0, ErrorGroup::query()->count());
    }

    public function test_developer_mode_filters_by_period_but_lookup_and_reminders_ignore_it(): void
    {
        $this->get('/id/__boom');
        $this->get('/__other');
        $old = ErrorReport::query()->whereHas('group', fn ($q) => $q->where('exception', 'LogicException'))->sole();
        $old->forceFill(['created_at' => now()->subDays(10)])->save();

        $dev = $this->developer();
        $this->actingAs($dev, 'web');

        // Default 7 hari: error lama tidak tampil, tapi diingatkan.
        $this->get(route('app.developer.index'))->assertInertia(fn (Assert $page) => $page
            ->where('period.key', '7d')
            ->where('stats.occurrences', 1)
            ->where('outsideOpen', 1)
            ->has('daily', 7)
            ->has('recent', 1));
        $this->get(route('app.developer.errors.index'))->assertInertia(fn (Assert $page) => $page->has('groups.data', 1)->where('outsideOpen', 1));

        // Periode tersimpan di cookie browser.
        $this->withUnencryptedCookie('dev_period', '30d')->get(route('app.developer.errors.index'))
            ->assertInertia(fn (Assert $page) => $page->where('period.key', '30d')->has('groups.data', 2)->where('outsideOpen', 0));

        // Rentang sendiri.
        $day = now()->subDays(10)->toDateString();
        $this->get(route('app.developer.errors.index', ['period' => 'custom', 'from' => $day, 'to' => $day]))
            ->assertInertia(fn (Assert $page) => $page->where('period.key', 'custom')->has('groups.data', 1)
                ->where('groups.data.0.exception', 'LogicException')->where('groups.data.0.period_count', 1));

        // Cari kode tetap menemukan kejadian di luar periode.
        $this->get(route('app.developer.lookup', ['code' => $old->code]))
            ->assertRedirect(route('app.developer.errors.show', ['group' => $old->error_group_id, 'report' => $old->id]));
        $this->get(route('app.developer.errors.show', ['group' => $old->error_group_id, 'report' => $old->id]))
            ->assertInertia(fn (Assert $page) => $page->where('report.code', $old->code)->where('periodTotal', 1)->has('reports', 1));
        $this->get(route('app.developer.errors.show', ['group' => $old->error_group_id, 'report' => $old->id, 'period' => 'today']))
            ->assertInertia(fn (Assert $page) => $page->where('report.code', $old->code)->where('periodTotal', 0)->has('reports', 0));
    }

    public function test_browser_javascript_errors_are_recorded_with_the_right_area(): void
    {
        $client = $this->client();
        $payload = fn (array $extra = []) => $extra + [
            'name' => 'TypeError',
            'message' => "Cannot read properties of undefined (reading 'title')",
            'source' => url('/').'/build/assets/Project-Bx9k2LQa.js',
            'line' => 12,
            'stack' => "TypeError: Cannot read properties of undefined\n    at http://localhost/build/assets/Project-Bx9k2LQa.js:12:30",
            'page' => url('/').'/portal/projects/CDV-1?signature=rahasia',
            'kind' => 'vue',
        ];

        $this->actingAs($client, 'client')->postJson(route('browser-error'), $payload())->assertNoContent();
        // Build berikutnya (hash berbeda) → tetap satu grup.
        $this->postJson(route('browser-error'), $payload(['source' => url('/').'/build/assets/Project-Zz8k2LQa.js']))->assertNoContent();

        $group = ErrorGroup::query()->sole();
        $this->assertSame('Browser\TypeError', $group->exception);
        $this->assertSame('TypeError (browser)', $group->shortException());
        $this->assertSame('portal', $group->area);
        $this->assertSame('/build/assets/Project.js', $group->file);
        $this->assertSame(2, $group->occurrences);

        $report = ErrorReport::query()->latest('id')->first();
        $this->assertSame('client', $report->actor_type);
        $this->assertStringNotContainsString('rahasia', $report->url);
        $this->assertStringContainsString('Project-Bx9k2LQa.js:12', $report->trace);

        // Skrip pihak ketiga / ekstensi, halaman situs lain, dan noise browser diabaikan.
        $this->postJson(route('browser-error'), $payload(['source' => 'chrome-extension://abc/content.js']))->assertNoContent();
        $this->postJson(route('browser-error'), $payload(['page' => 'https://evil.test/portal']))->assertNoContent();
        $this->postJson(route('browser-error'), $payload(['message' => 'ResizeObserver loop completed with undelivered notifications.', 'line' => 99]))->assertNoContent();
        $this->assertSame(1, ErrorGroup::query()->count());
        $this->assertSame(2, ErrorReport::query()->count());
    }

    public function test_reference_codes_are_readable(): void
    {
        $code = ErrorReporter::newCode();
        $this->assertTrue(ErrorReporter::looksLikeCode($code));
        $this->assertDoesNotMatchRegularExpression('/[01ILOUV]/', substr($code, 9));
    }
}
