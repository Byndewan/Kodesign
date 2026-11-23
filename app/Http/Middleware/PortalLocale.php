<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use App\Support\Localization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Bahasa portal: preferensi klien yang login → cookie bahasa situs → browser → default. */
class PortalLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $client = $request->user('client');
        $locale = $client?->preferredLocale() ?? Locales::preferred($request);

        Localization::apply($locale);

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
