<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Backup;
use App\Services\Backup\BackupDrive;
use App\Services\Backup\BackupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/** Pengaturan → Backup (hanya founder). */
class BackupController extends Controller
{
    public const VERIFY_FLAG = 'backup:verify-requested';

    public function __construct(protected BackupService $backups, protected BackupDrive $drive) {}

    public function index(): Response
    {
        $last = Backup::query()->where('status', 'success')->latest('finished_at')->first();

        return Inertia::render('App/Settings/Backup', [
            'drive' => $this->drive->summary(),
            'problems' => $this->backups->problems(),
            'schedule' => [
                'time' => config('codevas.backup.time'),
                'keep' => config('codevas.backup.keep'),
                'folder' => config('codevas.backup.folder'),
            ],
            'last' => $last ? ['at' => $last->finished_at->toIso8601String(), 'size' => $last->size] : null,
            'pending' => Backup::query()->whereIn('status', ['requested', 'running'])->exists(),
            'verifyPending' => Cache::has(self::VERIFY_FLAG),
            'backups' => Backup::query()->with('requester:id,name')->latest('id')->limit(40)->get()->map(fn (Backup $b) => [
                'id' => $b->id,
                'filename' => $b->filename,
                'status' => $b->status,
                'status_label' => Backup::STATUSES[$b->status] ?? $b->status,
                'trigger' => $b->trigger,
                'by' => $b->requester?->name,
                'size' => $b->size,
                'tables' => $b->manifest ? count($b->manifest['database']['tables'] ?? []) : null,
                'rows' => $b->manifest ? array_sum($b->manifest['database']['tables'] ?? []) : null,
                'files' => $b->manifest['files']['count'] ?? null,
                'method' => $b->manifest['database']['method'] ?? null,
                'error' => $b->error,
                'created_at' => $b->created_at->toIso8601String(),
                'finished_at' => $b->finished_at?->toIso8601String(),
                'verify_status' => $b->verify_status,
                'verified_at' => $b->verified_at?->toIso8601String(),
                'verify_error' => $b->verify_error,
                'pruned' => $b->pruned_at !== null,
            ])->all(),
        ]);
    }

    public function connect(Request $request): SymfonyResponse
    {
        if (! $this->drive->hasCredentials()) {
            return back()->with('error', 'Isi Client ID & Client Secret Google dulu di Pengaturan → Integrasi.');
        }

        $state = Str::random(40);
        $request->session()->put('google_oauth_state', $state);
        $request->session()->put('google_oauth_target', 'backup');

        return Inertia::location($this->drive->authUrl($state));
    }

    public function disconnect(): RedirectResponse
    {
        $this->drive->disconnect();

        return back()->with('status', 'Akun Google backup diputus. Backup yang sudah ada tetap tersimpan di Google Drive akun tersebut.');
    }

    public function run(Request $request): RedirectResponse
    {
        if ($problems = $this->backups->problems()) {
            return back()->with('error', 'Backup belum bisa dijalankan: '.implode(' ', $problems));
        }

        $this->backups->request($request->user('web'));

        return back()->with('status', 'Backup dijadwalkan dan mulai dalam ±1 menit (dijalankan oleh cron server).');
    }

    public function verify(): RedirectResponse
    {
        if (! Backup::query()->available()->exists()) {
            return back()->with('error', 'Belum ada backup yang berhasil untuk dicek.');
        }

        Cache::put(self::VERIFY_FLAG, true, now()->addHour());

        return back()->with('status', 'Pengecekan backup terbaru dijadwalkan dan mulai dalam ±1 menit.');
    }
}
