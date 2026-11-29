<?php

namespace App\Services\Sheets;

use App\Models\Setting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Integrasi Google (OAuth + Sheets + Drive) memakai REST API langsung.
 *
 * Izin yang diminta hanya "drive.file": aplikasi hanya bisa mengakses file yang
 * dibuatnya sendiri — bukan seluruh Google Drive. Kredensial disimpan terenkripsi.
 */
class GoogleSheets
{
    public const SETTING_KEY = 'integration.google';

    public const SCOPES = ['https://www.googleapis.com/auth/drive.file', 'openid', 'email'];

    protected ?array $config = null;

    // ================================================================ konfigurasi

    public function config(): array
    {
        if ($this->config !== null) {
            return $this->config;
        }

        $raw = Setting::query()->where('key', self::SETTING_KEY)->value('value');
        $raw = is_array($raw) ? $raw : (is_string($raw) ? (json_decode($raw, true) ?: []) : []);

        return $this->config = [
            'client_id' => $raw['client_id'] ?? null,
            'client_secret' => $this->decrypt($raw['client_secret'] ?? null),
            'refresh_token' => $this->decrypt($raw['refresh_token'] ?? null),
            'email' => $raw['email'] ?? null,
            'connected_at' => $raw['connected_at'] ?? null,
        ];
    }

    public function saveCredentials(string $clientId, ?string $clientSecret): void
    {
        $current = $this->config();
        $secretChanged = filled($clientSecret) && $clientSecret !== $current['client_secret'];
        $idChanged = $clientId !== $current['client_id'];

        $this->store([
            'client_id' => trim($clientId),
            'client_secret' => filled($clientSecret) ? trim($clientSecret) : $current['client_secret'],
            // Ganti kredensial = harus menghubungkan ulang.
            'refresh_token' => ($secretChanged || $idChanged) ? null : $current['refresh_token'],
            'email' => ($secretChanged || $idChanged) ? null : $current['email'],
            'connected_at' => ($secretChanged || $idChanged) ? null : $current['connected_at'],
        ]);
    }

    public function disconnect(): void
    {
        $current = $this->config();
        $this->store(['refresh_token' => null, 'email' => null, 'connected_at' => null] + $current);
        Cache::forget('google.access_token');
    }

    protected function store(array $config): void
    {
        Setting::query()->updateOrCreate(['key' => self::SETTING_KEY], ['value' => [
            'client_id' => $config['client_id'] ?? null,
            'client_secret' => filled($config['client_secret'] ?? null) ? Crypt::encryptString($config['client_secret']) : null,
            'refresh_token' => filled($config['refresh_token'] ?? null) ? Crypt::encryptString($config['refresh_token']) : null,
            'email' => $config['email'] ?? null,
            'connected_at' => $config['connected_at'] ?? null,
        ]]);

        $this->config = null;
    }

    public function hasCredentials(): bool
    {
        $config = $this->config();

        return filled($config['client_id']) && filled($config['client_secret']);
    }

    public function connected(): bool
    {
        return $this->hasCredentials() && filled($this->config()['refresh_token']);
    }

    public function redirectUri(): string
    {
        return route('app.integrations.google.callback');
    }

    // ================================================================ OAuth

    public function authUrl(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $this->config()['client_id'],
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]);
    }

    public function handleCallback(string $code): void
    {
        $tokens = $this->exchangeCode($code);

        Cache::put('google.access_token', $tokens['access_token'], now()->addSeconds($tokens['ttl']));

        $this->store([
            'refresh_token' => $tokens['refresh_token'],
            'email' => $tokens['email'],
            'connected_at' => now()->toIso8601String(),
        ] + $this->config());
    }

    /**
     * Tukar kode OAuth dengan token (dipakai juga oleh akun Google khusus backup, yang memakai
     * Client ID/Secret yang sama tapi akun Google berbeda).
     *
     * @return array{refresh_token: string, access_token: string, ttl: int, email: ?string}
     */
    public function exchangeCode(string $code): array
    {
        $config = $this->config();

        $response = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'redirect_uri' => $this->redirectUri(),
            'grant_type' => 'authorization_code',
        ]);

        if ($response->failed() || ! $response->json('refresh_token')) {
            throw new RuntimeException('Google menolak koneksi: '.($response->json('error_description') ?? $response->json('error') ?? 'refresh token tidak diberikan'));
        }

        $email = Http::withToken($response->json('access_token'))->timeout(15)
            ->get('https://openidconnect.googleapis.com/v1/userinfo')->json('email');

        return [
            'refresh_token' => $response->json('refresh_token'),
            'access_token' => $response->json('access_token'),
            'ttl' => max(60, (int) $response->json('expires_in', 3600) - 120),
            'email' => $email,
        ];
    }

    /**
     * Access token baru dari refresh token.
     *
     * @return array{access_token: string, ttl: int}
     *
     * @throws GoogleAccessRevoked bila akses sudah dicabut dari akun Google
     */
    public function refreshAccessToken(string $refreshToken): array
    {
        $config = $this->config();

        $response = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
            'client_id' => $config['client_id'],
            'client_secret' => $config['client_secret'],
            'refresh_token' => $refreshToken,
            'grant_type' => 'refresh_token',
        ]);

        if ($response->failed()) {
            $message = 'Gagal memperbarui token Google: '.($response->json('error_description') ?? $response->status());

            throw $response->json('error') === 'invalid_grant' ? new GoogleAccessRevoked($message) : new RuntimeException($message);
        }

        return ['access_token' => $response->json('access_token'), 'ttl' => max(60, (int) $response->json('expires_in', 3600) - 120)];
    }

    public function accessToken(): string
    {
        if ($token = Cache::get('google.access_token')) {
            return $token;
        }

        try {
            $tokens = $this->refreshAccessToken((string) $this->config()['refresh_token']);
        } catch (GoogleAccessRevoked $e) {
            // Akses dicabut dari akun Google → minta hubungkan ulang.
            $this->disconnect();

            throw $e;
        }

        Cache::put('google.access_token', $tokens['access_token'], now()->addSeconds($tokens['ttl']));

        return $tokens['access_token'];
    }

    protected function api(): PendingRequest
    {
        return Http::withToken($this->accessToken())->acceptJson()->timeout(30)->retry(2, 500, throw: false);
    }

    // ================================================================ Sheets & Drive

    /**
     * @param  list<string>  $tabs
     * @return array{id: string, url: string}
     */
    public function createSpreadsheet(string $title, array $tabs): array
    {
        $response = $this->api()->post('https://sheets.googleapis.com/v4/spreadsheets', [
            'properties' => ['title' => $title, 'locale' => 'id_ID', 'timeZone' => config('app.timezone', 'Asia/Jakarta')],
            'sheets' => array_map(fn ($tab, $i) => ['properties' => [
                'title' => $tab,
                'index' => $i,
                'gridProperties' => ['frozenRowCount' => 1],
            ]], $tabs, array_keys($tabs)),
        ]);

        $this->ensureOk($response, 'membuat spreadsheet');

        return ['id' => $response->json('spreadsheetId'), 'url' => $response->json('spreadsheetUrl')];
    }

    /** Siapa pun yang punya link bisa melihat (link hanya dibagikan lewat portal klien). */
    public function shareByLink(string $spreadsheetId): void
    {
        $response = $this->api()->post("https://www.googleapis.com/drive/v3/files/{$spreadsheetId}/permissions", [
            'role' => 'reader',
            'type' => 'anyone',
        ]);

        $this->ensureOk($response, 'membagikan spreadsheet');
    }

    /** Beri akses lihat ke email klien (bila punya akun Google). Gagal = diabaikan. */
    public function shareWith(string $spreadsheetId, string $email): void
    {
        try {
            $this->api()->post("https://www.googleapis.com/drive/v3/files/{$spreadsheetId}/permissions?sendNotificationEmail=false", [
                'role' => 'reader',
                'type' => 'user',
                'emailAddress' => $email,
            ]);
        } catch (Throwable) {
            // Email tanpa akun Google tidak bisa diundang langsung — link tetap berfungsi.
        }
    }

    /** @return list<string> judul tab yang ada */
    public function tabs(string $spreadsheetId): array
    {
        $response = $this->api()->get("https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheetId}", ['fields' => 'sheets.properties.title']);

        if ($response->status() === 404) {
            throw new SpreadsheetMissing("Spreadsheet {$spreadsheetId} tidak ditemukan.");
        }

        $this->ensureOk($response, 'membaca spreadsheet');

        return array_map(fn ($s) => $s['properties']['title'], $response->json('sheets', []));
    }

    /** @param  list<string>  $tabs */
    public function addTabs(string $spreadsheetId, array $tabs): void
    {
        if ($tabs === []) {
            return;
        }

        $response = $this->api()->post("https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheetId}:batchUpdate", [
            'requests' => array_map(fn ($tab) => ['addSheet' => ['properties' => ['title' => $tab, 'gridProperties' => ['frozenRowCount' => 1]]]], $tabs),
        ]);

        $this->ensureOk($response, 'menambah tab');
    }

    /**
     * Ganti seluruh isi setiap tab.
     *
     * @param  array<string, list<list<scalar|null>>>  $data  tab => baris
     */
    public function replaceAll(string $spreadsheetId, array $data): void
    {
        $clear = $this->api()->post("https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheetId}/values:batchClear", [
            'ranges' => array_map(fn ($tab) => "'".str_replace("'", "''", $tab)."'", array_keys($data)),
        ]);
        $this->ensureOk($clear, 'mengosongkan tab');

        $update = $this->api()->post("https://sheets.googleapis.com/v4/spreadsheets/{$spreadsheetId}/values:batchUpdate", [
            'valueInputOption' => 'RAW',
            'data' => array_map(fn ($tab, $rows) => [
                'range' => "'".str_replace("'", "''", $tab)."'!A1",
                'values' => $rows,
            ], array_keys($data), array_values($data)),
        ]);
        $this->ensureOk($update, 'menulis data');
    }

    protected function ensureOk($response, string $action): void
    {
        if ($response->successful()) {
            return;
        }

        $message = $response->json('error.message') ?? $response->body();

        throw new RuntimeException("Google gagal {$action} ({$response->status()}): ".mb_substr((string) $message, 0, 300));
    }

    protected function decrypt(?string $value): ?string
    {
        if (! filled($value)) {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (Throwable) {
            return null;
        }
    }
}
