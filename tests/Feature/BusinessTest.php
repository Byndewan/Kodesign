<?php

namespace Tests\Feature;

use App\Enums\ClientProjectStatus;
use App\Enums\LeadStage;
use App\Enums\MilestoneStatus;
use App\Enums\TaskStatus;
use App\Mail\ClientNotification;
use App\Mail\TeamNotification;
use App\Models\Activity;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectFile;
use App\Models\ProjectRequest;
use App\Models\User;
use App\Notifications\ClientResetPassword;
use App\Services\Business\ProjectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BusinessTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected User $founder;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('local');
        $this->founder = User::factory()->create(['name' => 'Raka Founder']);
    }

    /** Deal lewat pipeline → [lead, client, project]. */
    protected function deal(array $client = [], array $project = []): array
    {
        $lead = Lead::query()->create(['name' => 'Sari Wijaya', 'email' => 'sari@klien.co', 'company' => 'PT Maju', 'source' => 'manual', 'stage' => 'negotiation', 'estimated_value' => 25_000_000]);

        $this->actingAs($this->founder, 'web')->post(route('app.leads.convert', $lead), [
            'client' => $client + ['name' => 'Sari Wijaya', 'email' => 'sari@klien.co', 'company' => 'PT Maju', 'phone' => '0812', 'locale' => 'id'],
            'project' => $project + ['title' => 'Website PT Maju', 'service' => 'Website', 'contract_value' => 25_000_000, 'start_date' => '2026-11-01', 'due_date' => '2026-12-31', 'trello_url' => 'https://trello.com/b/abc/maju'],
            'template' => true,
        ])->assertSessionHasNoErrors();

        $lead->refresh();

        return [$lead, Client::query()->where('email', 'sari@klien.co')->firstOrFail(), ClientProject::query()->latest('id')->firstOrFail()];
    }

    protected function activate(Client $client): Client
    {
        $client->forceFill(['password' => 'rahasia123', 'activated_at' => now()])->save();

        return $client->refresh();
    }

    // ================================================================ CRM

    public function test_leads_are_captured_from_contact_form_and_chat_without_duplicates(): void
    {
        $this->from('/id')->post('/id/contact', ['name' => 'Budi', 'email' => 'budi@x.co', 'subject' => 'Website toko', 'message' => 'Mau bikin website toko online.']);
        $this->assertSame(1, Lead::query()->count());
        $lead = Lead::query()->firstOrFail();
        $this->assertSame('contact', $lead->source->value);
        $this->assertSame('Website toko', $lead->service);

        // Chat dari email yang sama → lead yang sama, tertaut ke percakapan.
        $this->postJson('/chat/start', ['name' => 'Budi', 'email' => 'BUDI@x.co', 'body' => 'Halo, lanjut soal website', 'visitor_id' => (string) Str::uuid()])->assertCreated();
        $this->assertSame(1, Lead::query()->count());
        $this->assertNotNull($lead->fresh()->chat_conversation_id);

        // Email baru → lead baru.
        $this->postJson('/chat/start', ['name' => 'Ani', 'email' => 'ani@y.co', 'body' => 'Halo', 'visitor_id' => (string) Str::uuid()])->assertCreated();
        $this->assertSame(2, Lead::query()->count());
    }

    public function test_back_office_screens_render(): void
    {
        [$lead, $client, $project] = $this->deal();
        $this->actingAs($this->founder, 'web');

        $this->get('/app')->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Dashboard')->where('stats.active_projects', 1)->has('pipeline', 4));
        $this->get('/app/leads')->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Leads/Index')->has('leads', 1)->has('stages', 6));
        $this->get("/app/leads/{$lead->id}")->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Leads/Show')->where('lead.project_code', $project->code));
        $this->get('/app/clients')->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Clients/Index')->has('clients.data', 1));
        $this->get("/app/clients/{$client->id}")->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Clients/Show')->has('projects', 1)->whereNot('activationUrl', null));
        $this->get('/app/projects?status=all&q=maju')->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Projects/Index')->has('projects.data', 1));
        $this->get("/app/projects/{$project->code}?tab=requests")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('App/Projects/Show')->where('tab', 'requests')->has('milestones', 5)->where('project.trello_url', 'https://trello.com/b/abc/maju')->where('google.connected', false));
        $this->get('/app/settings/integrations')->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Settings/Integrations'));
        $this->get('/app/team')->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Settings/Team'));
    }

    public function test_guests_and_clients_cannot_open_back_office(): void
    {
        $this->get('/app')->assertRedirect('/admin/login');
        $this->get('/app/leads')->assertRedirect('/admin/login');

        [, $client] = $this->deal();
        auth('web')->logout();
        $this->actingAs($this->activate($client), 'client')->get('/app')->assertRedirect('/admin/login');
    }

    public function test_kanban_move_and_won_requires_deal(): void
    {
        $this->actingAs($this->founder, 'web');
        $a = Lead::query()->create(['name' => 'A', 'stage' => 'new', 'source' => 'manual']);
        $b = Lead::query()->create(['name' => 'B', 'stage' => 'proposal', 'source' => 'manual']);

        $this->post(route('app.leads.move', $a), ['stage' => 'proposal', 'ids' => [$a->id, $b->id]])->assertSessionHasNoErrors();
        $this->assertSame(LeadStage::Proposal, $a->fresh()->stage);
        $this->assertSame([0, 1], [$a->fresh()->sort_order, $b->fresh()->sort_order]);
        $this->assertDatabaseHas('activities', ['lead_id' => $a->id, 'event' => 'lead.stage']);

        $this->post(route('app.leads.move', $a), ['stage' => 'won'])->assertSessionHas('error');
        $this->put(route('app.leads.update', $a), ['stage' => 'won'])->assertSessionHas('error');
        $this->assertSame(LeadStage::Proposal, $a->fresh()->stage);

        $this->put(route('app.leads.update', $a), ['stage' => 'lost', 'lost_reason' => 'Budget'])->assertSessionHasNoErrors();
        $this->assertNotNull($a->fresh()->lost_at);
    }

    // ================================================================ Deal → klien + project + undangan

    public function test_deal_creates_client_project_and_sends_invitation(): void
    {
        [$lead, $client, $project] = $this->deal();

        $this->assertSame(LeadStage::Won, $lead->stage);
        $this->assertSame($project->id, $lead->client_project_id);
        $this->assertMatchesRegularExpression('/^CDV-\d{4}-001$/', $project->code);
        $this->assertSame(ClientProjectStatus::Planning, $project->status);
        $this->assertSame(5, $project->milestones()->count());
        $this->assertFalse($client->isActivated());
        $this->assertNotNull($client->invited_at);

        Mail::assertQueued(ClientNotification::class, fn (ClientNotification $mail) => $mail->hasTo('sari@klien.co')
            && $mail->type === 'invite'
            && str_contains($mail->actionUrl, '/portal/activate/'.$client->id));

        // Deal kedua untuk klien yang sudah aktif → tidak ada klien baru, email "project baru".
        $this->activate($client);
        Mail::fake();
        $lead2 = Lead::query()->create(['name' => 'Sari', 'email' => 'sari@klien.co', 'stage' => 'proposal', 'source' => 'manual']);
        $this->post(route('app.leads.convert', $lead2), [
            'client' => ['name' => 'Sari', 'email' => 'SARI@klien.co', 'locale' => 'id'],
            'project' => ['title' => 'Aplikasi Mobile'],
            'template' => false,
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, Client::query()->count());
        $this->assertSame(2, $client->projects()->count());
        Mail::assertQueued(ClientNotification::class, fn ($mail) => $mail->type === 'new_project');

        // Tidak bisa di-deal dua kali (mis. klik ganda) → pesan jelas, tidak ada project/klien ganda.
        $this->post(route('app.leads.convert', $lead2), ['client' => ['name' => 'x', 'email' => 'x@x.co', 'locale' => 'id'], 'project' => ['title' => 'x']])
            ->assertSessionHas('error', fn ($msg) => str_contains($msg, 'sudah dikonversi'));
        $this->assertSame(2, $client->projects()->count());
        $this->assertSame(1, Client::query()->count());
    }

    public function test_deal_validates_trello_link(): void
    {
        $lead = Lead::query()->create(['name' => 'X', 'stage' => 'new', 'source' => 'manual']);

        $this->actingAs($this->founder, 'web')->post(route('app.leads.convert', $lead), [
            'client' => ['name' => 'X', 'email' => 'x@x.co', 'locale' => 'id'],
            'project' => ['title' => 'P', 'trello_url' => 'https://evil.com/trello.com'],
        ])->assertSessionHasErrors('project.trello_url');

        $this->assertSame(0, ClientProject::query()->count());
    }

    // ================================================================ Portal: aktivasi & login

    public function test_client_activation_and_login_flow(): void
    {
        [, $client, $project] = $this->deal();
        auth('web')->logout();

        // Link palsu/kedaluwarsa → diarahkan ke "lupa password" dengan penjelasan (bukan halaman 403 mentah).
        $this->get(route('portal.activate', ['client' => $client->id, 'hash' => 'x']))
            ->assertRedirect(route('portal.password.request'))->assertSessionHas('error', __('errors.link_expired.activation'));
        $this->get(str_replace('hash=', 'hash=x', $client->activationUrl()))->assertRedirect(route('portal.password.request'));
        $old = $client->activationUrl(); // berlaku 7 hari
        $this->travel(8)->days();
        $this->get($old)->assertRedirect(route('portal.password.request'));
        $this->travelBack();

        $url = $client->activationUrl();
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component('Portal/Auth/Activate')->where('client.email', 'sari@klien.co'));

        // Belum aktif → login ditolak dengan pesan jelas.
        $this->post(route('portal.login.store'), ['email' => 'sari@klien.co', 'password' => 'apapun'])->assertSessionHasErrors('email');

        $this->post($url, ['password' => 'rahasia123', 'password_confirmation' => 'beda'])->assertSessionHasErrors('password');
        // Pesan mengikuti bahasa klien, bukan bahasa browser.
        $other = $client->preferredLocale() === 'id' ? 'en' : 'id';
        $this->withHeader('Accept-Language', $other)
            ->post($url, ['password' => 'rahasia123', 'password_confirmation' => 'rahasia123'])
            ->assertRedirect(route('portal.dashboard'))
            ->assertSessionHas('status', trans('portal.auth.activated', [], $client->preferredLocale()));
        $this->assertNotSame(trans('portal.auth.activated', [], 'id'), trans('portal.auth.activated', [], 'en'));
        $this->assertAuthenticatedAs($client->fresh(), 'client');
        $this->assertTrue($client->fresh()->isActivated());

        $this->get('/portal')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Portal/Dashboard')->has('projects', 1)->where('stats.active', 1)->has('i18n.dashboard'));
        $this->get("/portal/projects/{$project->code}")->assertOk()->assertInertia(fn (Assert $page) => $page->component('Portal/Project')
            ->where('project.code', $project->code)->missing('project.contract_value')->has('milestones', 5));

        // Logout lalu login lagi (dengan "Ingat saya").
        $this->post(route('portal.logout'))->assertRedirect(route('portal.login'));
        $this->assertGuest('client');
        $this->post(route('portal.login.store'), ['email' => 'sari@klien.co', 'password' => 'salah'])->assertSessionHasErrors('email');
        $this->post(route('portal.login.store'), ['email' => 'Sari@Klien.co', 'password' => 'rahasia123', 'remember' => true])->assertRedirect(route('portal.dashboard'));
        $this->assertAuthenticated('client');
    }

    public function test_portal_guest_redirect_and_password_reset(): void
    {
        $this->get('/portal')->assertRedirect('/portal/login');
        $this->get('/portal/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Portal/Auth/Login'));

        [, $client] = $this->deal();
        auth('web')->logout();

        Notification::fake();

        $this->post(route('portal.password.email'), ['email' => 'tidak@ada.co'])->assertSessionHas('status');
        $this->post(route('portal.password.email'), ['email' => 'sari@klien.co'])->assertSessionHas('status');

        $token = null;
        Notification::assertSentToTimes($client, ClientResetPassword::class, 1);
        Notification::assertSentTo($client, ClientResetPassword::class, function (ClientResetPassword $notification) use (&$token, $client) {
            $token = $notification->token;
            $mail = $notification->toMail($client);

            return $mail->type === 'reset' && $mail->hasTo('sari@klien.co') && str_contains($mail->actionUrl, '/portal/reset-password/'.$token);
        });

        $this->post(route('portal.password.store'), ['token' => 'salah', 'email' => 'sari@klien.co', 'password' => 'baru12345', 'password_confirmation' => 'baru12345'])->assertSessionHasErrors('email');
        $this->post(route('portal.password.store'), ['token' => $token, 'email' => 'sari@klien.co', 'password' => 'baru12345', 'password_confirmation' => 'baru12345'])->assertRedirect(route('portal.login'));

        $this->assertTrue($client->fresh()->isActivated());
        $this->post(route('portal.login.store'), ['email' => 'sari@klien.co', 'password' => 'baru12345'])->assertRedirect(route('portal.dashboard'));
    }

    public function test_client_cannot_see_other_clients_projects(): void
    {
        [, $client, $project] = $this->deal();
        $other = Client::query()->create(['name' => 'Lain', 'email' => 'lain@x.co', 'password' => 'rahasia123', 'activated_at' => now()]);
        $otherProject = app(ProjectService::class)->create($other, ['title' => 'Rahasia']);
        $milestone = $otherProject->milestones()->create(['title' => 'M', 'status' => 'review']);
        auth('web')->logout();

        $this->actingAs($this->activate($client), 'client');
        $this->get("/portal/projects/{$otherProject->code}")->assertNotFound();
        $this->post("/portal/projects/{$otherProject->code}/requests", ['title' => 'x', 'type' => 'bug', 'priority' => 'low'])->assertNotFound();
        $this->post("/portal/milestones/{$milestone->id}/approve")->assertNotFound();
        $this->get("/portal/projects/{$project->code}")->assertOk();
    }

    // ================================================================ Progress, tahapan, persetujuan

    public function test_progress_milestone_review_and_client_approval(): void
    {
        [, $client, $project] = $this->deal();
        $milestones = $project->milestones()->get(); // bobot 1,2,4,2,1 = 10

        $this->put(route('app.milestones.update', $milestones[0]), ['status' => 'approved']);
        $this->assertSame(10, $project->fresh()->progress);

        // Development (bobot 4) punya 2 task, 1 selesai → 4 × 0,95 × ½ = 1,9
        $this->post(route('app.tasks.store', $project->code), ['title' => 'API', 'milestone_id' => $milestones[2]->id]);
        $this->post(route('app.tasks.store', $project->code), ['title' => 'UI', 'milestone_id' => $milestones[2]->id]);
        $task = $project->tasks()->where('title', 'API')->firstOrFail();
        $this->put(route('app.tasks.update', $task), ['status' => 'done'])->assertSessionHasNoErrors();
        $this->assertSame(TaskStatus::Done, $task->fresh()->status);
        $this->assertSame(29, $project->fresh()->progress);

        // Minta persetujuan klien → email.
        $this->put(route('app.milestones.update', $milestones[1]), ['status' => 'review']);
        Mail::assertQueued(ClientNotification::class, fn ($mail) => $mail->type === 'milestone_review' && $mail->params['title'] === 'Desain UI/UX');

        auth('web')->logout();
        $this->actingAs($this->activate($client), 'client');
        $this->post(route('portal.milestones.approve', $milestones[1]))->assertSessionHas('status');
        $this->assertSame(MilestoneStatus::Approved, $milestones[1]->fresh()->status);
        $this->assertSame(49, $project->fresh()->progress); // 10 + 20 + 19
        Mail::assertQueued(TeamNotification::class, fn ($mail) => str_contains($mail->title, 'Tahapan disetujui'));

        // Tidak bisa menyetujui tahapan yang tidak sedang ditinjau (atau sudah disetujui / klik ganda)
        // → pesan jelas di halaman semula, bukan halaman error.
        $this->post(route('portal.milestones.approve', $milestones[3]))->assertSessionHas('error', __('portal.project.not_awaiting'));
        $this->post(route('portal.milestones.approve', $milestones[1]))->assertSessionHas('error');
        $this->assertSame(MilestoneStatus::Pending, $milestones[3]->fresh()->status);

        // Project dibatalkan → tidak bisa menyetujui / mengirim permintaan / mengunggah.
        $project->forceFill(['status' => 'cancelled'])->save();
        $milestones[3]->update(['status' => 'review']);
        $this->post(route('portal.milestones.approve', $milestones[3]))->assertSessionHas('error', __('portal.project.cancelled_locked'));
        $this->post(route('portal.requests.store', $project->code), ['title' => 'Revisi', 'type' => 'revision', 'priority' => 'normal'])->assertSessionHas('error');
        $this->assertSame(0, $project->requests()->count());
    }

    public function test_status_done_and_manual_progress(): void
    {
        [, , $project] = $this->deal();

        $payload = ['title' => $project->title, 'status' => 'in_progress', 'progress_mode' => 'manual', 'progress' => 42];
        $this->put(route('app.projects.update', $project->code), $payload)->assertSessionHasNoErrors();
        $this->assertSame(42, $project->fresh()->progress);
        Mail::assertQueued(ClientNotification::class, fn ($mail) => $mail->type === 'status' && $mail->params['status'] === 'Dikerjakan');

        $this->put(route('app.projects.update', $project->code), ['status' => 'done', 'progress_mode' => 'auto'] + $payload)->assertSessionHasNoErrors();
        $fresh = $project->fresh();
        $this->assertSame(100, $fresh->progress);
        $this->assertNotNull($fresh->finished_at);
        Mail::assertQueued(ClientNotification::class, fn ($mail) => $mail->type === 'done');
        $this->assertDatabaseHas('activities', ['client_project_id' => $project->id, 'event' => 'project.status', 'visible_to_client' => true]);
    }

    // ================================================================ Permintaan & diskusi

    public function test_request_lifecycle_between_client_and_team(): void
    {
        [, $client, $project] = $this->deal();
        auth('web')->logout();
        $this->actingAs($this->activate($client), 'client');

        $this->post(route('portal.requests.store', $project->code), [
            'title' => 'Ganti warna tombol',
            'description' => 'Tombol di hero jadi hijau',
            'type' => 'revision',
            'priority' => 'high',
            'files' => [UploadedFile::fake()->image('ss.png')],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $request = ProjectRequest::query()->firstOrFail();
        $this->assertSame(1, $request->number);
        $this->assertSame(1, $request->files()->count());
        Mail::assertQueued(TeamNotification::class, fn ($mail) => str_contains($mail->title, 'Permintaan baru #1'));

        $this->post(route('portal.requests.comment', $request), ['body' => 'Hijau seperti logo ya'])->assertSessionHasNoErrors();
        auth('client')->logout();

        $this->actingAs($this->founder, 'web');
        $this->put(route('app.requests.status', $request), ['status' => 'in_progress'])->assertSessionHasNoErrors();
        Mail::assertQueued(ClientNotification::class, fn ($mail) => $mail->type === 'request_status' && $mail->params['status'] === 'Dikerjakan');

        $this->post(route('app.requests.comment', $request), ['body' => 'Siap, kami kerjakan.'])->assertSessionHasNoErrors();
        Mail::assertQueued(ClientNotification::class, fn ($mail) => $mail->type === 'request_comment' && $mail->body === 'Siap, kami kerjakan.');

        $this->put(route('app.requests.status', $request), ['status' => 'done']);
        $this->assertNotNull($request->fresh()->resolved_at);
        $this->assertSame(2, $request->comments()->count());

        // Timeline klien memakai bahasa klien & hanya kejadian yang boleh dilihat.
        $this->actingAs($client->fresh(), 'client')->get("/portal/projects/{$project->code}?tab=requests&request={$request->id}")
            ->assertInertia(fn (Assert $page) => $page->where('openRequest', $request->id)->has('requests.0.comments', 2)
                ->where('activities.0.description', 'Permintaan #1: Selesai'));
    }

    // ================================================================ File & kabar

    public function test_files_visibility_and_signed_download(): void
    {
        [, $client, $project] = $this->deal();

        $this->post(route('app.files.store', $project->code), ['files' => [UploadedFile::fake()->create('desain.pdf', 100, 'application/pdf')], 'category' => 'deliverable', 'visible_to_client' => true])->assertSessionHasNoErrors();
        $this->post(route('app.files.store', $project->code), ['files' => [UploadedFile::fake()->create('internal.pdf', 10, 'application/pdf')], 'category' => 'document', 'visible_to_client' => false])->assertSessionHasNoErrors();
        $this->post(route('app.files.store', $project->code), ['files' => [UploadedFile::fake()->create('virus.exe', 10)], 'category' => 'document'])->assertSessionHasErrors('files.0');

        $public = ProjectFile::query()->where('name', 'desain.pdf')->firstOrFail();
        $this->get($public->url())->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        // Link tanpa tanda tangan / kedaluwarsa → kembali ke dashboard dengan penjelasan.
        $this->get(route('files.download', $public))->assertRedirect(route('app.dashboard'))->assertSessionHas('error', __('errors.link_expired.download'));

        auth('web')->logout();
        $this->actingAs($this->activate($client), 'client')->get("/portal/projects/{$project->code}")
            ->assertInertia(fn (Assert $page) => $page->has('files', 1)->where('files.0.name', 'desain.pdf'));
    }

    public function test_posting_update_emails_client_with_body(): void
    {
        [, , $project] = $this->deal();

        $this->post(route('app.projects.updates.store', $project->code), ['title' => 'Desain selesai', 'body' => 'Silakan cek.', 'visible_to_client' => true, 'notify' => true])->assertSessionHasNoErrors();
        Mail::assertQueued(ClientNotification::class, fn ($mail) => $mail->type === 'update' && str_contains($mail->body, 'Silakan cek.'));
        $this->assertNotNull($project->updates()->first()->emailed_at);

        Mail::fake();
        $this->post(route('app.projects.updates.store', $project->code), ['title' => 'Catatan internal', 'visible_to_client' => false, 'notify' => true]);
        Mail::assertNothingQueued();
    }

    public function test_client_email_is_rendered_in_client_language(): void
    {
        $mail = new ClientNotification('invite', ['name' => 'John', 'project' => 'App', 'site' => 'codevas'], 'https://example.test/activate', null, 'en');
        $html = $mail->render();

        $this->assertStringContainsString('Hi John,', $html);
        $this->assertStringContainsString('Activate account', $html);
        $this->assertStringContainsString('valid for 7 days', $html);
    }

    // ================================================================ Lain-lain

    public function test_publish_to_portfolio_creates_hidden_draft(): void
    {
        [, , $project] = $this->deal();

        $this->post(route('app.projects.publish', $project->code))->assertRedirect();
        $portfolio = Project::query()->findOrFail($project->fresh()->portfolio_project_id);

        $this->assertFalse($portfolio->is_published);
        $this->assertSame('PT Maju', $portfolio->client);
        $this->assertSame('Website PT Maju', $portfolio->translate('title', 'id'));
    }

    public function test_team_management_and_deactivation(): void
    {
        $this->actingAs($this->founder, 'web');

        $this->post(route('app.team.store'), ['name' => 'Dina', 'email' => 'dina@codevas.id', 'role' => 'founder', 'password' => 'pendek'])->assertSessionHasErrors('password');
        $this->post(route('app.team.store'), ['name' => 'Dina', 'email' => 'dina@codevas.id', 'role' => 'founder', 'password' => 'rahasia123'])->assertSessionHasNoErrors();
        $dina = User::query()->where('email', 'dina@codevas.id')->firstOrFail();

        $this->put(route('app.team.update', $this->founder), ['name' => 'Raka', 'role' => 'founder', 'is_active' => false])->assertSessionHas('error');
        $this->put(route('app.team.update', $dina), ['name' => 'Dina', 'role' => 'admin', 'is_active' => false])->assertSessionHasNoErrors();

        auth('web')->logout();
        $this->post('/admin/login', ['email' => 'dina@codevas.id', 'password' => 'rahasia123'])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Sesi yang masih ada langsung diputus saat akun dinonaktifkan.
        $this->actingAs($dina->fresh(), 'web')->get('/app')->assertRedirect(route('admin.login'));
    }

    public function test_every_change_is_recorded_in_history(): void
    {
        [, , $project] = $this->deal();

        $this->post(route('app.milestones.store', $project->code), ['title' => 'Bonus', 'weight' => 1]);
        $this->post(route('app.projects.updates.store', $project->code), ['title' => 'Kabar', 'notify' => false]);

        $events = Activity::query()->where('client_project_id', $project->id)->pluck('event')->all();

        $this->assertContains('project.created', $events);
        $this->assertContains('milestone.created', $events);
        $this->assertContains('update.posted', $events);
        $this->assertTrue(Activity::query()->where('client_project_id', $project->id)->where('causer_id', $this->founder->id)->exists());
    }
}
