<?php

namespace App\Http\Middleware;

use App\Support\Errors\ComponentWatch;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Setelah respons terkirim, sesekali (maks. tiap 5 menit) cek apakah queue worker / cron / Reverb mati.
 * Lewat request web karena cron yang mati tidak bisa melaporkan dirinya sendiri.
 */
class WatchComponents
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        ComponentWatch::tick();
    }
}
