<?php

namespace App\Services\Backup;

use App\Models\Setting;
use App\Services\Sheets\GoogleAccessRevoked;
use App\Services\Sheets\GoogleSheets;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Google Drive untuk backup, memakai AKUN GOOGLE KHUSUS BACKUP (terpisah dari akun Google Sheets),
 * tapi Client ID/Secret yang sama (Pengaturan → Integrasi).
 *
 * Izin hanya "drive.file": aplikasi hanya bisa melihat/menghapus file backup yang dibuatnya sendiri.
 */
class BackupDrive
{
    public const SETTING_KEY = 'integration.google_backup';

    private const CACHE_TOKEN = 'google_backup.access_token';

    /** Upload bertahap per 8 MB (kelipatan 256 KB sesuai aturan Google). */
    private const CHUNK = 8 * 1024 * 1024;

    public function __construct(protected GoogleSheets $google) {}

    /** @return array{refresh_token: ?string, email: ?string, connected_at: ?string, folder_id: ?string} */
    public function config(): array
    {
        $raw = Setting::query()->where('key', self::SETTING_KEY)->value('value');
        $raw = is_array($raw) ? $raw : [];

        return [
            'refresh_token' => rescue(fn () => filled($raw['refresh_token'] ?? null) ? Crypt::decryptString($raw['refresh_token']) : null, null, false),
            'email' => $raw['email'] ?? null,
            'connected_at' => $raw['connected_at'] ?? null,
            'folder_id' => $raw['folder_id'] ?? null,
        ];
    }

    private function store(array $config): void
    {
        Setting::query()->updateOrCreate(['key' => self::SETTING_KEY], ['value' => [
            'refresh_token' => filled($config['refresh_token'] ?? null) ? Crypt::encryptString($config['refresh_token']) : null,
            'email' => $config['email'] ?? null,
            'connected_at' => $config['connected_at'] ?? null,
            'folder_id' => $config['folder_id'] ?? null,
        ]]);
    }

    /** Client ID/Secret Google sudah diisi (dipakai bersama dengan integrasi Sheets). */
    public function hasCredentials(): bool
    {
        return $this->google->hasCredentials();
    }

    public function connected(): bool
    {
        return $this->hasCredentials() && filled($this->config()['refresh_token']);
    }

    public function authUrl(string $state): string
    {
        return $this->google->authUrl($state);
    }

    public function handleCallback(string $code): string
    {
        $tokens = $this->google->exchangeCode($code);
        $current = $this->config();

        // Akun berbeda dari sebelumnya → folder lama tidak bisa diakses, buat baru.
        $sameAccount = $current['email'] && $current['email'] === $tokens['email'];

        $this->store([
            'refresh_token' => $tokens['refresh_token'],
            'email' => $tokens['email'],
            'connected_at' => now()->toIso8601String(),
            'folder_id' => $sameAccount ? $current['folder_id'] : null,
        ]);
        Cache::put(self::CACHE_TOKEN, $tokens['access_token'], now()->addSeconds($tokens['ttl']));

        return (string) $tokens['email'];
    }

    public function disconnect(): void
    {
        $this->store(['folder_id' => $this->config()['folder_id']]);
        Cache::forget(self::CACHE_TOKEN);
    }

    // ================================================================ API

    private function accessToken(): string
    {
        if ($token = Cache::get(self::CACHE_TOKEN)) {
            return $token;
        }

        $refresh = $this->config()['refresh_token'];
        if (! $refresh) {
            throw new RuntimeException('Akun Google untuk backup belum terhubung.');
        }

        try {
            $tokens = $this->google->refreshAccessToken($refresh);
        } catch (GoogleAccessRevoked $e) {
            $this->disconnect();

            throw new RuntimeException('Akses Google Drive untuk backup sudah dicabut. Hubungkan ulang akun backup di Pengaturan → Backup.');
        }

        Cache::put(self::CACHE_TOKEN, $tokens['access_token'], now()->addSeconds($tokens['ttl']));

        return $tokens['access_token'];
    }

    private function api(): PendingRequest
    {
        return Http::withToken($this->accessToken())->acceptJson()->timeout(60)->withoutRedirecting();
    }

    /** ID folder backup (dibuat sekali, dibuat ulang bila sudah dihapus dari Drive). */
    public function folderId(): string
    {
        $config = $this->config();

        if ($config['folder_id']) {
            $check = $this->api()->get("https://www.googleapis.com/drive/v3/files/{$config['folder_id']}", ['fields' => 'id,trashed']);
            if ($check->successful() && ! $check->json('trashed')) {
                return $config['folder_id'];
            }
        }

        $response = $this->api()->post('https://www.googleapis.com/drive/v3/files', [
            'name' => config('codevas.backup.folder', 'codevas-backup'),
            'mimeType' => 'application/vnd.google-apps.folder',
        ]);
        $this->ensureOk($response, 'membuat folder backup');

        $this->store(['folder_id' => $response->json('id')] + $config);

        return $response->json('id');
    }

    /** Upload file besar secara bertahap (resumable). @return string ID file di Drive */
    public function upload(string $path, string $name): string
    {
        $size = filesize($path);

        $session = $this->api()->withHeaders([
            'X-Upload-Content-Type' => 'application/zip',
            'X-Upload-Content-Length' => (string) $size,
        ])->post('https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable', [
            'name' => $name,
            'parents' => [$this->folderId()],
            'mimeType' => 'application/zip',
        ]);
        $this->ensureOk($session, 'memulai upload backup');

        $location = $session->header('Location');
        if (! $location) {
            throw new RuntimeException('Google tidak memberikan alamat upload.');
        }

        $handle = fopen($path, 'rb');
        try {
            $offset = 0;
            do {
                $chunk = (string) fread($handle, self::CHUNK);
                $end = $offset + strlen($chunk) - 1;

                $response = Http::withToken($this->accessToken())->timeout(300)->withoutRedirecting()
                    ->withHeaders(['Content-Range' => $size === 0 ? 'bytes */0' : "bytes {$offset}-{$end}/{$size}"])
                    ->withBody($chunk, 'application/zip')
                    ->put($location);

                $offset += strlen($chunk);

                // 308 = bagian diterima, lanjut ke bagian berikutnya.
                if ($response->status() !== 308) {
                    $this->ensureOk($response, 'mengunggah backup');

                    return (string) $response->json('id');
                }
            } while ($offset < $size);
        } finally {
            fclose($handle);
        }

        throw new RuntimeException('Upload backup tidak selesai.');
    }

    /** @return list<array{id: string, name: string, size: int}> */
    public function files(): array
    {
        $response = $this->api()->get('https://www.googleapis.com/drive/v3/files', [
            'q' => "'{$this->folderId()}' in parents and trashed = false",
            'fields' => 'files(id,name,size)',
            'pageSize' => 1000,
        ]);
        $this->ensureOk($response, 'membaca daftar backup');

        return array_map(fn ($f) => ['id' => $f['id'], 'name' => $f['name'], 'size' => (int) ($f['size'] ?? 0)], $response->json('files', []));
    }

    public function delete(string $fileId): void
    {
        $response = $this->api()->delete("https://www.googleapis.com/drive/v3/files/{$fileId}");

        if ($response->status() !== 404) {
            $this->ensureOk($response, 'menghapus backup lama');
        }
    }

    public function download(string $fileId, string $target): void
    {
        $response = Http::withToken($this->accessToken())->timeout(600)->withoutRedirecting()
            ->sink($target)
            ->get("https://www.googleapis.com/drive/v3/files/{$fileId}", ['alt' => 'media']);

        $this->ensureOk($response, 'mengunduh backup');
    }

    private function ensureOk(Response $response, string $action): void
    {
        if ($response->successful()) {
            return;
        }

        $reason = (string) ($response->json('error.errors.0.reason') ?? '');
        $message = match (true) {
            in_array($reason, ['storageQuotaExceeded', 'quotaExceeded'], true) => 'Penyimpanan Google Drive akun backup penuh.',
            $response->status() === 401 => 'Akses Google Drive ditolak (token tidak valid).',
            default => (string) ($response->json('error.message') ?? mb_substr($response->body(), 0, 300)),
        };

        throw new RuntimeException("Google Drive gagal {$action} ({$response->status()}): {$message}");
    }

    /** Ringkasan untuk halaman pengaturan. */
    public function summary(): array
    {
        $config = $this->config();

        return [
            'has_credentials' => $this->hasCredentials(),
            'connected' => $this->connected(),
            'email' => $config['email'],
            'connected_at' => $config['connected_at'],
            'sheets_email' => rescue(fn () => $this->google->config()['email'], null, false),
        ];
    }
}
