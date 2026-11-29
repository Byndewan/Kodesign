<?php

namespace Tests\Feature;

use App\Mail\TeamNotification;
use App\Models\Backup;
use App\Models\Setting;
use App\Models\User;
use App\Services\Backup\BackupDrive;
use App\Services\Backup\BackupService;
use App\Services\Sheets\GoogleSheets;
use App\Support\Errors\SystemHealth;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BackupTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private string $uploaded;

    private int $fileSeq = 0;

    /** Simulasi: Google Drive menolak semua permintaan (mis. penyimpanan penuh). */
    private bool $driveFull = false;

    /** Simulasi: proses OAuth akun backup baru. */
    private bool $oauthFlow = false;

    /** @var list<string> */
    private array $deleted = [];

    private User $founder;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->root = storage_path('framework/testing/backup-'.uniqid());
        $this->uploaded = $this->root.'/uploaded.zip';
        File::ensureDirectoryExists($this->root.'/private/proofs');
        File::ensureDirectoryExists($this->root.'/uploads');
        file_put_contents($this->root.'/private/proofs/bukti-transfer.png', 'PNGDATA');
        file_put_contents($this->root.'/uploads/logo.png', 'LOGO');

        config([
            'codevas.backup.password' => 'rahasia-backup-123',
            'codevas.backup.directories' => ['storage-private' => $this->root.'/private', 'public-uploads' => $this->root.'/uploads'],
        ]);

        $this->founder = User::factory()->create(['role' => 'founder', 'is_developer' => true, 'email' => 'dev@test.local']);
        app(GoogleSheets::class)->saveCredentials('123-abc.apps.googleusercontent.com', 'secret');
        Setting::query()->updateOrCreate(['key' => BackupDrive::SETTING_KEY], ['value' => [
            'refresh_token' => Crypt::encryptString('refresh-backup'),
            'email' => 'backup@codevas.test',
            'connected_at' => now()->toIso8601String(),
            'folder_id' => null,
        ]]);

        $this->fakeDrive();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function fakeDrive(): void
    {
        Http::fake(function (Request $request) {
            $url = $request->url();

            return match (true) {
                $this->driveFull && ! str_contains($url, 'oauth2.googleapis.com') => Http::response(['error' => ['message' => 'quota', 'errors' => [['reason' => 'storageQuotaExceeded']]]], 403),
                $this->oauthFlow && str_contains($url, 'oauth2.googleapis.com/token') => Http::response(['refresh_token' => 'refresh-new', 'access_token' => 'tok', 'expires_in' => 3600]),
                str_contains($url, 'openidconnect.googleapis.com') => Http::response(['email' => 'backup-baru@codevas.test']),
                str_contains($url, 'oauth2.googleapis.com/token') => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
                $request->method() === 'POST' && $url === 'https://www.googleapis.com/drive/v3/files' => Http::response(['id' => 'folder-1']),
                str_contains($url, 'upload/drive/v3/files') => Http::response([], 200, ['Location' => 'https://upload.test/session']),
                str_starts_with($url, 'https://upload.test/session') => $this->receive($request),
                $request->method() === 'DELETE' => $this->remove($url),
                str_contains($url, 'alt=media') => Http::response(file_get_contents($this->uploaded)),
                str_starts_with($url, 'https://www.googleapis.com/drive/v3/files/folder-1') => Http::response(['id' => 'folder-1', 'trashed' => false]),
                default => Http::response(['error' => ['message' => "tak terduga: {$url}"]], 500),
            };
        });
    }

    private function receive(Request $request)
    {
        file_put_contents($this->uploaded, $request->body());

        return Http::response(['id' => 'file-'.(++$this->fileSeq)]);
    }

    private function remove(string $url)
    {
        $this->deleted[] = basename(parse_url($url, PHP_URL_PATH));

        return Http::response(null, 204);
    }

    public function test_backup_uploads_an_encrypted_zip_with_database_and_files(): void
    {
        $this->artisan('codevas:backup')->assertSuccessful();

        $backup = Backup::query()->sole();
        $this->assertSame('success', $backup->status);
        $this->assertSame('file-1', $backup->drive_file_id);
        $this->assertSame(hash_file('sha256', $this->uploaded), $backup->checksum);
        $this->assertSame(2, $backup->manifest['files']['count']);
        $this->assertArrayHasKey('users', $backup->manifest['database']['tables']);
        $this->assertSame(User::query()->count(), $backup->manifest['database']['tables']['users']);

        // Tanpa password: isi tidak bisa dibaca.
        $zip = new \ZipArchive;
        $zip->open($this->uploaded);
        $this->assertFalse(@$zip->getFromName('manifest.json'));
        $zip->setPassword('salah');
        $this->assertFalse(@$zip->getFromName('manifest.json'));
        $zip->close();

        // Dengan password yang benar: lengkap & cocok.
        $manifest = app(BackupService::class)->extractAndCheck($this->uploaded, $this->root.'/check');
        $this->assertSame('PNGDATA', file_get_contents($this->root.'/check/files/storage-private/proofs/bukti-transfer.png'));
        $this->assertSame('sqlite', $manifest['database']['method']);
    }

    public function test_failed_backup_is_recorded_and_developers_are_emailed(): void
    {
        config(['codevas.backup.password' => null]);

        $this->artisan('codevas:backup')->assertFailed();

        $backup = Backup::query()->sole();
        $this->assertSame('failed', $backup->status);
        $this->assertStringContainsString('BACKUP_PASSWORD', $backup->error);
        Mail::assertSent(TeamNotification::class, fn ($m) => $m->hasTo('dev@test.local') && $m->title === 'Backup gagal');
    }

    public function test_drive_errors_fail_the_backup_with_a_clear_message(): void
    {
        $this->driveFull = true;

        $this->artisan('codevas:backup')->assertFailed();
        $this->assertStringContainsString('penuh', Backup::query()->sole()->error);
    }

    public function test_retention_keeps_7_daily_4_weekly_and_6_monthly(): void
    {
        $start = CarbonImmutable::parse('2026-11-29 02:00', 'Asia/Jakarta');
        $items = [];
        for ($i = 0; $i < 400; $i++) {
            $items[] = ['id' => $i + 1, 'at' => $start->subDays($i)];
        }

        $keep = app(BackupService::class)->keepIds($items);
        sort($keep);

        // 29 Nov 2026 = Minggu. Harian: 29–23 Nov (id 1–7). Mingguan (terbaru per minggu ISO):
        // 29, 22, 15, 8 Nov (id 1, 8, 15, 22). Bulanan (terbaru per bulan): 29 Nov, 31 Okt, 30 Sep,
        // 31 Agu, 31 Jul, 30 Jun (id 1, 30, 61, 91, 122, 153).
        $this->assertSame([1, 2, 3, 4, 5, 6, 7, 8, 15, 22, 30, 61, 91, 122, 153], $keep);
    }

    public function test_old_backups_are_pruned_from_drive(): void
    {
        foreach (range(1, 20) as $i) {
            Backup::query()->create(['status' => 'success', 'trigger' => 'schedule', 'drive_file_id' => "old-{$i}", 'finished_at' => now()->subDays($i)]);
        }

        $this->artisan('codevas:backup')->assertSuccessful();

        $this->assertNotEmpty($this->deleted);
        $this->assertSame(count($this->deleted), Backup::query()->whereNotNull('pruned_at')->count());
        $this->assertNull(Backup::query()->where('drive_file_id', 'file-1')->value('pruned_at'), 'Backup terbaru tidak pernah dihapus.');
        $this->assertNull(Backup::query()->where('drive_file_id', 'old-1')->value('pruned_at'));
    }

    public function test_verify_downloads_and_checks_the_latest_backup(): void
    {
        $this->artisan('codevas:backup')->assertSuccessful();

        $this->artisan('codevas:backup-verify')->assertSuccessful();
        $this->assertSame('ok', Backup::query()->sole()->verify_status);

        // File di Drive rusak → gagal + email.
        file_put_contents($this->uploaded, 'rusak');
        $this->artisan('codevas:backup-verify')->assertFailed();
        $this->assertSame('failed', Backup::query()->sole()->verify_status);
        Mail::assertSent(TeamNotification::class, fn ($m) => $m->title === 'Cek backup gagal');
    }

    public function test_manual_backup_is_requested_from_the_panel_and_run_by_cron(): void
    {
        $this->actingAs($this->founder, 'web')->post(route('app.backups.run'))->assertSessionHas('status');
        $this->assertSame('requested', Backup::query()->sole()->status);

        $this->artisan('codevas:backup --requested')->assertSuccessful();
        $backup = Backup::query()->sole();
        $this->assertSame('success', $backup->status);
        $this->assertSame('manual', $backup->trigger);
        $this->assertSame($this->founder->id, $backup->requested_by);

        // Tanpa permintaan: tidak melakukan apa-apa.
        $this->artisan('codevas:backup --requested')->assertSuccessful();
        $this->assertSame(1, Backup::query()->count());

        $this->get(route('app.backups.index'))->assertInertia(fn (Assert $page) => $page->component('App/Settings/Backup')
            ->where('drive.connected', true)->where('drive.email', 'backup@codevas.test')->has('backups', 1)->where('problems', []));
    }

    public function test_only_founders_can_manage_backups(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin, 'web')->get(route('app.backups.index'))->assertForbidden();
        $this->post(route('app.backups.run'))->assertForbidden();
    }

    public function test_backup_account_is_separate_from_the_sheets_account(): void
    {
        $this->oauthFlow = true;

        $this->actingAs($this->founder, 'web')->get(route('app.backups.connect'));
        $state = session('google_oauth_state');

        $this->get(route('app.integrations.google.callback', ['state' => $state, 'code' => 'kode']))
            ->assertRedirect(route('app.backups.index'));

        $this->assertSame('backup-baru@codevas.test', app(BackupDrive::class)->config()['email']);
        $this->assertSame('refresh-new', app(BackupDrive::class)->config()['refresh_token']);
        $this->assertFalse(app(GoogleSheets::class)->connected(), 'Akun Google Sheets tidak ikut berubah.');
    }

    public function test_health_check_reports_missing_or_stale_backups(): void
    {
        $check = fn () => collect(app(SystemHealth::class)->checks())->firstWhere('key', 'backup');

        $this->assertSame('error', $check()['status']);

        Backup::query()->create(['status' => 'success', 'trigger' => 'schedule', 'drive_file_id' => 'x', 'size' => 1, 'finished_at' => now()->subHour()]);
        $this->assertSame('ok', $check()['status']);

        Backup::query()->create(['status' => 'failed', 'trigger' => 'schedule', 'error' => 'Drive penuh', 'finished_at' => now()]);
        $this->assertSame('error', $check()['status']);
        $this->assertStringContainsString('Drive penuh', $check()['hint']);
    }

    public function test_restore_puts_files_back(): void
    {
        $this->artisan('codevas:backup')->assertSuccessful();

        unlink($this->root.'/private/proofs/bukti-transfer.png');
        app(BackupService::class)->restore($this->uploaded, 'files');

        $this->assertSame('PNGDATA', file_get_contents($this->root.'/private/proofs/bukti-transfer.png'));
    }
}
