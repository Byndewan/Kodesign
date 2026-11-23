<?php

use App\Http\Middleware\AdminLocale;
use App\Http\Middleware\BroadcastAdminChanges;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PortalLocale;
use App\Http\Middleware\SetLocale;
use App\Services\Billing\BillingException;
use App\Support\Locales;
use App\Support\Localization;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'locale' => SetLocale::class,
            'admin.locale' => AdminLocale::class,
            'admin.live' => BroadcastAdminChanges::class,
            'inertia' => HandleInertiaRequests::class,
            'portal.locale' => PortalLocale::class,
            'active' => EnsureUserIsActive::class,
        ]);

        // Halaman login tujuan tergantung area (portal klien vs panel tim).
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('portal', 'portal/*') ? route('portal.login') : route('admin.login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->is('portal', 'portal/*') ? route('portal.dashboard') : route('app.dashboard'));

        // Cookie bahasa dibaca juga oleh JS, tidak perlu dienkripsi.
        $middleware->encryptCookies(except: ['locale']);

        // API chat pengunjung diautentikasi dengan token di header, bukan cookie sesi.
        $middleware->validateCsrfTokens(except: ['chat/*', 'realtime/auth']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Aturan bisnis tagihan yang dilanggar → kembali dengan pesan (toast), bukan halaman error.
        $exceptions->render(function (BillingException $e, Request $request) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        });

        // Halaman error publik mengikuti bahasa dari segmen URL pertama (/id/... atau /en/...).
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($request->is('admin', 'admin/*', 'app', 'app/*', 'portal', 'portal/*') || $request->expectsJson()) {
                return null;
            }

            $segment = $request->segment(1);
            Localization::apply(Locales::isSupported($segment) ? $segment : Locales::preferred($request));

            return null;
        });
    })->create();
