<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\ErrorReport;
use App\Models\User;
use App\Services\Billing\BillingException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Perbaikan hasil audit portal klien (pesan error yang jelas, bahasa, status project). */
class PortalPolishTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function client(string $locale = 'id'): Client
    {
        return Client::query()->create([
            'name' => 'Sari Wijaya', 'email' => 'sari@klien.co', 'locale' => $locale,
            'password' => 'rahasia123', 'activated_at' => now(),
        ]);
    }

    private function project(Client $client, string $status = 'in_progress', string $code = 'CDV-2611-001'): ClientProject
    {
        return ClientProject::query()->create(['code' => $code, 'client_id' => $client->id, 'title' => 'Website PT Maju', 'status' => $status]);
    }

    public function test_missing_pages_in_the_portal_show_a_portal_page_not_the_public_site(): void
    {
        $client = $this->client('en');

        $this->actingAs($client, 'client')->get('/portal/projects/TIDAK-ADA')->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page->component('Error')
                ->where('status', 404)
                ->where('title', 'Page not found')
                ->where('reference', null)
                ->where('home.url', route('portal.dashboard')));
    }

    public function test_too_many_requests_in_the_portal_becomes_a_message_not_a_raw_page(): void
    {
        $client = $this->client();
        $project = $this->project($client);
        RateLimiter::for('portal-actions', fn () => Limit::perMinute(1)->by('uji'));

        $this->actingAs($client, 'client')->from(route('portal.projects.show', $project))
            ->post(route('portal.requests.store', $project), ['title' => 'Revisi 1', 'type' => 'revision', 'priority' => 'normal'], ['X-Inertia' => 'true']);
        $this->post(route('portal.requests.store', $project), ['title' => 'Revisi 2', 'type' => 'revision', 'priority' => 'normal'], ['X-Inertia' => 'true'])
            ->assertRedirect(route('portal.projects.show', $project))
            ->assertSessionHas('error', __('errors.status.429.text'));
    }

    public function test_project_history_is_translated_for_english_clients(): void
    {
        $client = $this->client('en');
        $project = $this->project($client);
        Activity::query()->create([
            'client_project_id' => $project->id, 'client_id' => $client->id, 'event' => 'payment.verified',
            'description' => 'Pembayaran Rp 1.000.000 untuk INV-2611-001 diterima', 'visible_to_client' => true,
            'properties' => ['number' => 'INV-2611-001', 'amount' => 'Rp 1.000.000'],
        ]);

        $this->actingAs($client, 'client')->get(route('portal.projects.show', $project))
            ->assertInertia(fn (Assert $page) => $page->where('activities.0.description', 'Payment of Rp 1.000.000 for INV-2611-001 received'));
    }

    public function test_cancelled_projects_are_not_counted_as_done_and_hide_client_actions(): void
    {
        $client = $this->client();
        $this->project($client, 'done', 'CDV-2611-001');
        $cancelled = $this->project($client, 'cancelled', 'CDV-2611-002');
        $this->project($client, 'in_progress', 'CDV-2611-003');

        $this->actingAs($client, 'client')->get(route('portal.dashboard'))
            ->assertInertia(fn (Assert $page) => $page->where('stats.done', 1)->where('stats.active', 1));

        $this->post(route('portal.files.store', $cancelled), ['files' => [UploadedFile::fake()->create('logo.png', 10, 'image/png')]])
            ->assertSessionHas('error', __('portal.project.cancelled_locked'));
        $this->assertSame(0, $cancelled->files()->count());
    }

    public function test_upload_rules_are_shared_so_the_browser_can_check_files_first(): void
    {
        $client = $this->client();
        $project = $this->project($client);

        $this->actingAs($client, 'client')->get(route('portal.projects.show', $project))
            ->assertInertia(fn (Assert $page) => $page->where('options.upload.max_mb', 10)->where('options.upload.max_count', 5)
                ->where('options.upload.extensions', fn ($ext) => collect($ext)->contains('pdf')));
    }

    public function test_changing_language_confirms_in_the_new_language(): void
    {
        $client = $this->client('id');

        $this->actingAs($client, 'client')->put(route('portal.profile.update'), ['name' => 'Sari Wijaya', 'locale' => 'en'], ['X-Inertia' => 'true'])
            ->assertStatus(409);
        $this->assertSame(trans('portal.profile.saved', [], 'en'), session('status'));
    }

    public function test_business_rule_messages_are_not_logged_as_errors(): void
    {
        Route::middleware('web')->post('/__aturan', fn () => throw new BillingException('Invoice ini sudah lunas.'));

        $this->from('/id')->post('/__aturan')->assertRedirect('/id')->assertSessionHas('error', 'Invoice ini sudah lunas.');
        $this->assertSame(0, ErrorReport::query()->count());
    }

    public function test_invoice_form_offers_terms_in_both_languages(): void
    {
        $founder = User::factory()->create(['role' => 'founder']);

        $this->actingAs($founder, 'web')->get(route('app.invoices.create'))
            ->assertInertia(fn (Assert $page) => $page->has('termsByLocale.id')->where('termsByLocale.en', fn ($terms) => str_contains($terms, 'Payment by transfer')));
    }
}
