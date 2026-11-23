<?php

namespace Tests\Feature;

use App\Jobs\SyncProjectSheet;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\Setting;
use App\Models\User;
use App\Services\Business\ProjectService;
use App\Services\Sheets\GoogleSheets;
use App\Services\Sheets\ProjectSheetBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class GoogleSheetsTest extends TestCase
{
    use RefreshDatabase;

    protected User $founder;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->founder = User::factory()->create();
    }

    /** Http::fake menumpuk stub; ganti factory agar stub baru benar-benar dipakai. */
    protected function fakeHttp(array $stubs): void
    {
        Http::swap(new HttpFactory);
        Http::fake($stubs);
    }

    protected function connect(): GoogleSheets
    {
        $google = app(GoogleSheets::class);
        $google->saveCredentials('123-abc.apps.googleusercontent.com', 'secret-xyz');

        $this->fakeHttp([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'at-1', 'refresh_token' => 'rt-1', 'expires_in' => 3600]),
            'openidconnect.googleapis.com/*' => Http::response(['email' => 'studio@kodesign.id']),
        ]);

        $google->handleCallback('auth-code');

        return app(GoogleSheets::class);
    }

    protected function project(): ClientProject
    {
        $client = Client::query()->create(['name' => 'Sari', 'email' => 'sari@klien.co', 'locale' => 'en']);

        return app(ProjectService::class)->create($client, ['title' => 'Website Maju', 'trello_url' => 'https://trello.com/b/x'], withTemplate: true);
    }

    public function test_credentials_are_encrypted_and_connect_flow_works(): void
    {
        $this->actingAs($this->founder, 'web');

        $this->put(route('app.integrations.google.save'), ['client_id' => 'bukan-client-id', 'client_secret' => 'x'])->assertSessionHasErrors('client_id');
        $this->put(route('app.integrations.google.save'), ['client_id' => '123-abc.apps.googleusercontent.com', 'client_secret' => 'super-secret'])->assertSessionHasNoErrors();

        $raw = json_encode(Setting::query()->where('key', GoogleSheets::SETTING_KEY)->value('value'));
        $this->assertStringNotContainsString('super-secret', $raw);
        $this->assertSame('super-secret', app(GoogleSheets::class)->config()['client_secret']);

        // Connect → redirect ke Google dengan scope minimal.
        $response = $this->get(route('app.integrations.google.connect'));
        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        $this->assertStringContainsString(urlencode('https://www.googleapis.com/auth/drive.file'), $location);
        $this->assertStringNotContainsString(urlencode('auth/drive '), $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);

        // State salah ditolak.
        $this->get(route('app.integrations.google.callback', ['state' => 'palsu', 'code' => 'x']))->assertSessionHas('error');

        $this->fakeHttp([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'at', 'refresh_token' => 'rt', 'expires_in' => 3600]),
            'openidconnect.googleapis.com/*' => Http::response(['email' => 'studio@kodesign.id']),
        ]);

        $this->get(route('app.integrations.google.connect'));
        $state = session('google_oauth_state');
        $this->get(route('app.integrations.google.callback', ['state' => $state, 'code' => 'kode']))->assertSessionHas('status');

        $google = app(GoogleSheets::class);
        $this->assertTrue($google->connected());
        $this->assertSame('studio@kodesign.id', $google->config()['email']);
        $this->assertStringNotContainsString('"rt"', json_encode(Setting::query()->where('key', GoogleSheets::SETTING_KEY)->value('value')));
    }

    public function test_changes_queue_sync_only_when_connected(): void
    {
        Bus::fake([SyncProjectSheet::class]);
        $project = $this->project();
        Bus::assertNotDispatched(SyncProjectSheet::class);

        $this->connect();
        app(ProjectService::class)->addMilestone($project, ['title' => 'Extra']);
        Bus::assertDispatched(SyncProjectSheet::class, fn ($job) => $job->projectId === $project->id);
    }

    public function test_job_creates_shares_and_fills_spreadsheet_in_client_language(): void
    {
        $project = $this->project();
        $this->connect();

        $this->fakeHttp([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'at-2', 'expires_in' => 3600]),
            'sheets.googleapis.com/v4/spreadsheets' => Http::response(['spreadsheetId' => 'sheet-123', 'spreadsheetUrl' => 'https://docs.google.com/spreadsheets/d/sheet-123']),
            'www.googleapis.com/drive/v3/files/sheet-123/permissions*' => Http::response(['id' => 'perm']),
            'sheets.googleapis.com/v4/spreadsheets/sheet-123/values:batchClear' => Http::response([]),
            'sheets.googleapis.com/v4/spreadsheets/sheet-123/values:batchUpdate' => Http::response([]),
        ]);

        (new SyncProjectSheet($project->id))->handle(app(GoogleSheets::class), app(ProjectSheetBuilder::class));

        $project->refresh();
        $this->assertSame('sheet-123', $project->spreadsheet_id);
        $this->assertSame('https://docs.google.com/spreadsheets/d/sheet-123', $project->spreadsheet_url);
        $this->assertNotNull($project->sheet_synced_at);
        $this->assertNull($project->sheet_sync_error);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://sheets.googleapis.com/v4/spreadsheets'
            && $r['sheets'][0]['properties']['title'] === 'Summary' // bahasa klien: English
            && count($r['sheets']) === 5);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/permissions') && $r['type'] === 'anyone' && $r['role'] === 'reader');
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'values:batchUpdate')
            && $r['data'][0]['range'] === "'Summary'!A1"
            && in_array(['Project code', $project->code], $r['data'][0]['values'], true)
            && ! str_contains(json_encode($r['data']), 'contract'));
    }

    public function test_deleted_spreadsheet_is_recreated_and_errors_are_recorded(): void
    {
        $project = $this->project();
        $project->forceFill(['spreadsheet_id' => 'old-sheet', 'spreadsheet_url' => 'https://x'])->save();
        $this->connect();

        $this->fakeHttp([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'at', 'expires_in' => 3600]),
            'sheets.googleapis.com/v4/spreadsheets/old-sheet*' => Http::response(['error' => ['message' => 'not found']], 404),
            'sheets.googleapis.com/v4/spreadsheets' => Http::response(['spreadsheetId' => 'new-sheet', 'spreadsheetUrl' => 'https://new']),
            '*' => Http::response([]),
        ]);

        (new SyncProjectSheet($project->id))->handle(app(GoogleSheets::class), app(ProjectSheetBuilder::class));
        $this->assertSame('new-sheet', $project->fresh()->spreadsheet_id);

        // Google error → dicatat di project (tidak membuat situs error).
        $this->fakeHttp(['*' => Http::response(['error' => ['message' => 'Quota exceeded']], 429)]);
        $job = new SyncProjectSheet($project->id);
        $job->tries = 1;
        $job->handle(app(GoogleSheets::class), app(ProjectSheetBuilder::class));
        $this->assertStringContainsString('Quota exceeded', (string) $project->fresh()->sheet_sync_error);
    }

    public function test_revoked_access_disconnects_automatically(): void
    {
        $project = $this->project();
        $this->connect();
        cache()->forget('google.access_token');

        $this->fakeHttp(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant', 'error_description' => 'Token has been revoked'], 400)]);

        $job = new SyncProjectSheet($project->id);
        $job->tries = 1;
        $job->handle(app(GoogleSheets::class), app(ProjectSheetBuilder::class));

        $this->assertFalse(app(GoogleSheets::class)->connected());
        $this->assertStringContainsString('revoked', (string) $project->fresh()->sheet_sync_error);
    }
}
