<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Jobs\SyncProjectSheet;
use App\Models\ClientProject;
use App\Services\Sheets\GoogleSheets;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Throwable;

class IntegrationController extends Controller
{
    public function __construct(protected GoogleSheets $google) {}

    public function edit(): Response
    {
        $config = $this->google->config();

        return Inertia::render('App/Settings/Integrations', [
            'google' => [
                'client_id' => $config['client_id'],
                'has_secret' => filled($config['client_secret']),
                'connected' => $this->google->connected(),
                'email' => $config['email'],
                'connected_at' => $config['connected_at'],
                'redirect_uri' => $this->google->redirectUri(),
                'projects' => ClientProject::query()->count(),
                'synced' => ClientProject::query()->whereNotNull('sheet_synced_at')->count(),
                'errors' => ClientProject::query()->whereNotNull('sheet_sync_error')->count(),
            ],
        ]);
    }

    public function saveGoogle(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'client_id' => ['required', 'string', 'max:255', 'regex:/^[\w.-]+\.apps\.googleusercontent\.com$/'],
            'client_secret' => [$this->google->hasCredentials() ? 'nullable' : 'required', 'string', 'max:255'],
        ], ['client_id.regex' => 'Client ID tidak valid (harus berakhiran .apps.googleusercontent.com).'], ['client_secret' => 'client secret']);

        $this->google->saveCredentials($data['client_id'], $data['client_secret'] ?? null);

        return back()->with('status', 'Kredensial Google disimpan. Lanjutkan dengan "Hubungkan akun Google".');
    }

    public function connect(Request $request): SymfonyResponse
    {
        if (! $this->google->hasCredentials()) {
            return back()->with('error', 'Isi Client ID & Client Secret terlebih dahulu.');
        }

        $state = Str::random(40);
        $request->session()->put('google_oauth_state', $state);

        return Inertia::location($this->google->authUrl($state));
    }

    public function callback(Request $request): RedirectResponse
    {
        $expected = $request->session()->pull('google_oauth_state');

        if (! $expected || ! hash_equals($expected, (string) $request->query('state'))) {
            return redirect()->route('app.integrations.edit')->with('error', 'Sesi koneksi Google tidak valid. Coba lagi.');
        }

        if ($request->filled('error') || ! $request->filled('code')) {
            return redirect()->route('app.integrations.edit')->with('error', 'Koneksi Google dibatalkan.');
        }

        try {
            $this->google->handleCallback((string) $request->query('code'));
        } catch (Throwable $e) {
            return redirect()->route('app.integrations.edit')->with('error', $e->getMessage());
        }

        return redirect()->route('app.integrations.edit')->with('status', 'Akun Google terhubung. Klik "Buat & sinkronkan semua" untuk membuat spreadsheet semua project.');
    }

    public function disconnect(): RedirectResponse
    {
        $this->google->disconnect();

        return back()->with('status', 'Akun Google diputus. Spreadsheet yang sudah ada tetap tersimpan di Google Drive.');
    }

    public function syncAll(): RedirectResponse
    {
        if (! $this->google->connected()) {
            return back()->with('error', 'Akun Google belum terhubung.');
        }

        $count = 0;

        ClientProject::query()->select('id')->chunkById(100, function ($projects) use (&$count) {
            foreach ($projects as $project) {
                SyncProjectSheet::dispatch($project->id);
                $count++;
            }
        });

        return back()->with('status', "{$count} project dijadwalkan untuk dibuat/disinkronkan ke Google Sheets.");
    }
}
