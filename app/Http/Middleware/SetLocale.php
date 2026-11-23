<?php

namespace App\Http\Middleware;

use App\Support\Locales;
use App\Support\Localization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->route('locale');

        if (! Locales::isSupported($locale)) {
            abort(404);
        }

        Localization::apply($locale);

        // Parameter locale sudah diproses — jangan diteruskan ke controller.
        $request->route()->forgetParameter('locale');

        $response = $next($request);

        if ($request->cookie('locale') !== $locale && method_exists($response, 'withCookie')) {
            $response->withCookie(cookie()->forever('locale', $locale, httpOnly: false));
        }

        return $response;
    }
}
