<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use App\Support\Localization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Panel admin selalu berbahasa Indonesia; route publik tetap bisa dibuat (URL default locale). */
class AdminLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        Localization::apply(Locales::default());

        $response = $next($request);

        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
