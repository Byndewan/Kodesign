<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Client;
use App\Models\User;
use App\Support\Audit\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * "Lihat sebagai klien": developer membuka portal persis seperti yang dilihat klien, untuk
 * troubleshooting. HANYA-BACA: semua aksi yang mengubah data diblokir (lihat middleware
 * ApplyViewAsClient), tidak ada login sungguhan sebagai klien (sesi & password klien tidak
 * disentuh), dan setiap pemakaian tercatat di riwayat klien + file log.
 */
final class ViewAsClient
{
    public const SESSION = 'view_as_client';

    /** Mode ini berakhir otomatis setelah 30 menit. */
    public const MINUTES = 30;

    public static function start(Request $request, Client $client, User $developer): void
    {
        if (self::state($request)) {
            self::stop($request, 'beralih ke klien lain');
        }

        $request->session()->put(self::SESSION, [
            'client_id' => $client->id,
            'by' => $developer->id,
            'started_at' => now()->toIso8601String(),
        ]);

        self::log($client, $developer, 'view_as.started', "{$developer->name} membuka portal sebagai klien (mode lihat saja).");
    }

    /** @return array{client_id: int, by: int, started_at: string}|null */
    public static function state(Request $request): ?array
    {
        return $request->hasSession() ? $request->session()->get(self::SESSION) : null;
    }

    public static function expired(array $state): bool
    {
        return Carbon::parse($state['started_at'])->lt(now()->subMinutes(self::MINUTES));
    }

    public static function stop(Request $request, string $reason = 'selesai'): ?Client
    {
        $state = self::state($request);
        $request->session()->forget(self::SESSION);
        // Klien yang dipasang untuk request ini dilepas (sesi klien sungguhan, bila ada, tidak tersentuh).
        Auth::guard('client')->forgetUser();

        if (! $state) {
            return null;
        }

        $client = Client::query()->find($state['client_id']);
        $developer = User::query()->find($state['by']);
        $minutes = max(1, (int) round(Carbon::parse($state['started_at'])->diffInMinutes(now())));

        if ($client && $developer) {
            self::log($client, $developer, 'view_as.ended', "{$developer->name} selesai melihat portal sebagai klien ({$reason}, ±{$minutes} menit).");
        }

        return $client;
    }

    private static function log(Client $client, User $developer, string $event, string $description): void
    {
        Activity::query()->create([
            'client_id' => $client->id,
            'subject_type' => $client->getMorphClass(),
            'subject_id' => $client->id,
            'causer_type' => $developer->getMorphClass(),
            'causer_id' => $developer->id,
            'event' => $event,
            'description' => $description,
            'visible_to_client' => false,
        ]);

        Audit::record($event, 'security', $client, $client->name.' <'.$client->email.'>', null, ['developer' => $developer->name]);

        Log::info("[Lihat sebagai klien] {$description}", ['client_id' => $client->id, 'developer_id' => $developer->id, 'ip' => request()->ip()]);
    }
}
