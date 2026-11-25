<?php

namespace App\Http\Middleware;

use App\Models\Client;
use App\Support\ViewAsClient;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Terapkan mode "Lihat sebagai klien" di halaman portal: klien dipasang sebagai pengguna guard
 * client HANYA untuk request ini (tidak disimpan ke sesi, tidak memicu event login), dan
 * setiap request yang mengubah data ditolak.
 */
class ApplyViewAsClient
{
    public function handle(Request $request, Closure $next): Response
    {
        $state = ViewAsClient::state($request);

        if (! $state) {
            return $next($request);
        }

        // Akses developer dicabut, keluar dari panel, atau sudah lewat batas waktu → mode berakhir.
        $developer = $request->user('web');
        if (! $developer?->isDeveloper() || $developer->id !== $state['by'] || ViewAsClient::expired($state)) {
            ViewAsClient::stop($request, ViewAsClient::expired($state) ? 'berakhir otomatis' : 'akses berakhir');

            return $next($request);
        }

        if (! $request->is('portal', 'portal/*')) {
            return $next($request);
        }

        $client = Client::query()->find($state['client_id']);
        if (! $client) {
            ViewAsClient::stop($request, 'klien dihapus');

            return $next($request);
        }

        Auth::guard('client')->setUser($client);
        $request->attributes->set('view_as', [
            'client' => $client->name,
            'ends_at' => Carbon::parse($state['started_at'])->addMinutes(ViewAsClient::MINUTES)->toIso8601String(),
        ]);

        if (! $request->isMethodSafe() && ! $request->routeIs('portal.view-as.stop')) {
            $message = 'Mode lihat sebagai klien hanya untuk melihat. Aksi ini tidak dijalankan.';

            return $request->expectsJson() && ! $request->header('X-Inertia')
                ? response()->json(['message' => $message], 403)
                : back()->with('error', $message);
        }

        return $next($request);
    }
}
