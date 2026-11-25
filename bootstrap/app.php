<?php

use App\Exceptions\ActionNotAllowed;
use App\Http\Middleware\AdminLocale;
use App\Http\Middleware\ApplyViewAsClient;
use App\Http\Middleware\BroadcastAdminChanges;
use App\Http\Middleware\EnsureSessionIsCurrent;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\EnsureUserIsDeveloper;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PortalLocale;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\WatchComponents;
use App\Support\Errors\ErrorReporter;
use App\Support\Errors\ErrorResponder;
use App\Support\Locales;
use App\Support\Localization;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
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
            'role' => EnsureUserHasRole::class,
            'developer' => EnsureUserIsDeveloper::class,
        ]);

        // Halaman login tujuan tergantung area (portal klien vs panel tim).
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('portal', 'portal/*') ? route('portal.login') : route('admin.login'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->is('portal', 'portal/*') ? route('portal.dashboard') : route('app.dashboard'));

        // Cookie bahasa dibaca juga oleh JS, tidak perlu dienkripsi.
        $middleware->encryptCookies(except: ['locale', 'dev_period']);

        // API chat pengunjung diautentikasi dengan token di header, bukan cookie sesi.
        $middleware->validateCsrfTokens(except: ['chat/*', 'realtime/auth']);

        // Hanya terima Host dari APP_URL (cegah host header poisoning pada link reset password,
        // undangan, dll.). Otomatis tidak aktif di lingkungan lokal & saat testing.
        $middleware->trustHosts();

        // Header keamanan untuk semua halaman.
        $middleware->web(append: [EnsureSessionIsCurrent::class, ApplyViewAsClient::class, SecurityHeaders::class, WatchComponents::class]);
        // Cek sesi & "Lihat sebagai klien" harus jalan SEBELUM auth:client (Laravel mengurutkan
        // middleware auth lebih awal dari middleware grup biasa).
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: EnsureSessionIsCurrent::class);
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: ApplyViewAsClient::class);

        // Di belakang reverse proxy / Cloudflare: isi TRUSTED_PROXIES (mis. "*" atau daftar IP)
        // agar HTTPS & IP pengunjung terbaca benar (signed URL, rate limit, link email).
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Setiap error teknis dicatat untuk Mode Developer & diberi kode referensi (ERR-…).
        // Callback tidak mengembalikan false → error tetap ditulis ke file log seperti biasa.
        $exceptions->reportable(function (Throwable $e) {
            app(ErrorReporter::class)->capture($e);
        });
        // Kode referensi ikut tercatat di file log (bisa dicari di menu Log).
        $exceptions->context(fn (Throwable $e) => ($code = app(ErrorReporter::class)->codeFor($e)) ? ['error_code' => $code] : []);

        // Aturan bisnis yang dilanggar (tagihan, tahapan, lead, …) bukan bug → tidak dicatat sebagai error.
        $exceptions->dontReport(ActionNotAllowed::class);

        // … dan ditampilkan sebagai notifikasi di halaman semula, bukan halaman error.
        $exceptions->render(function (ActionNotAllowed $e, Request $request) {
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

        // Portal & panel: error 4xx (link kedaluwarsa, tidak ditemukan, terlalu banyak request, file terlalu
        // besar, …) tampil sebagai pesan yang jelas. Error teknis (5xx): pesan ramah + kode referensi.
        $exceptions->render(fn (Throwable $e, Request $request) => app(ErrorResponder::class)->render($e, $request));
    })->create();
