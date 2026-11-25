<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Mode Developer: hanya anggota tim yang diberi "Akses developer" di halaman Tim. */
class EnsureUserIsDeveloper
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($request->user('web')?->isDeveloper(), 403);

        return $next($request);
    }
}
