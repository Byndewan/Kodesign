<?php

namespace App\Support\Errors;

use App\Exceptions\ActionNotAllowed;
use App\Models\User;
use App\Services\Settings;
use App\Support\Locales;
use App\Support\Localization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Exception\RequestExceptionInterface;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Tampilan untuk error teknis (status 5xx): pengguna hanya melihat pesan ramah + kode referensi,
 * tombol salin & WhatsApp. Detail teknis tidak pernah ditampilkan.
 */
final class ErrorResponder
{
    /** Error yang sudah punya tampilan sendiri (validasi, login, 404, dsb.). */
    private const HANDLED_ELSEWHERE = [
        ValidationException::class,
        AuthenticationException::class,
        AuthorizationException::class,
        ModelNotFoundException::class,
        RecordsNotFoundException::class,
        TokenMismatchException::class,
        SuspiciousOperationException::class,
        RequestExceptionInterface::class,
        HttpResponseException::class,
        ActionNotAllowed::class,
    ];

    public function __construct(private ErrorReporter $reporter) {}

    public function render(Throwable $e, Request $request): ?Response
    {
        foreach (self::HANDLED_ELSEWHERE as $type) {
            if ($e instanceof $type) {
                return null;
            }
        }

        $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;

        if ($status < 500) {
            try {
                return $this->clientError($e, $request, $status);
            } catch (Throwable) {
                return null; // halaman error bawaan
            }
        }

        // 503 = mode perawatan (halaman bawaan).
        if ($status === 503) {
            return null;
        }

        // Developer di lokal boleh melihat halaman debug Laravel (ERROR_DEBUG_PAGE=true).
        if (config('app.debug') && config('codevas.errors.debug_page')) {
            return null;
        }

        $code = $this->reporter->codeFor($e) ?? $this->reporter->capture($e, null, ['status' => $status]);

        try {
            return $this->respond($request, $code, $status);
        } catch (Throwable) {
            // Halaman error pun gagal dibuat (mis. database mati) → halaman statis tanpa database.
            return self::fallback($code, $status);
        }
    }

    private function respond(Request $request, string $code, int $status): Response
    {
        $area = ErrorReporter::detectArea($request);
        $this->applyLocale($request, $area);

        $inertia = $request->hasHeader('X-Inertia');

        if ($request->expectsJson() && ! $inertia) {
            return response()->json(['message' => __('errors.server.toast'), 'error_code' => $code], $status);
        }

        // Aksi (simpan/kirim) gagal → kembali ke halaman semula dengan notifikasi berkode.
        if ($inertia && ! $request->isMethod('GET')) {
            return back()->with(['error' => __('errors.server.toast'), 'error_code' => $code]);
        }

        if ($inertia || in_array($area, ['portal', 'app'], true)) {
            // Error bisa terjadi sebelum middleware Inertia berjalan (root view belum di-set).
            Inertia::setRootView('inertia');

            return Inertia::render('Error', self::pageProps($code, $status, $area))->toResponse($request)->setStatusCode($status);
        }

        // Render sekarang (bukan saat dikirim) agar kegagalan view tertangkap & beralih ke halaman darurat.
        return response(view('errors.server', ['errorRef' => self::reference($code)])->render(), $status);
    }

    /**
     * Error 4xx di portal & panel: pesan yang bisa dimengerti pengguna (tanpa kode referensi,
     * karena bukan kerusakan sistem). Situs publik memakai halaman error Blade.
     */
    private function clientError(Throwable $e, Request $request, int $status): ?Response
    {
        if ($e instanceof InvalidSignatureException) {
            return $this->expiredLink($request);
        }

        $area = ErrorReporter::detectArea($request);
        $inertia = $request->hasHeader('X-Inertia');

        if ((! $inertia && ! in_array($area, ['portal', 'app'], true)) || ($request->expectsJson() && ! $inertia)) {
            return null;
        }

        $this->applyLocale($request, $area);
        $key = match ($status) {
            403, 404, 413, 419, 429 => $status,
            405 => 404,
            default => 'default',
        };

        // Aksi (simpan/kirim) → notifikasi di halaman semula. 413 dilempar sebelum sesi aktif,
        // jadi tidak bisa membawa notifikasi → tampilkan halaman.
        if ($inertia && ! $request->isMethod('GET') && $status !== 413) {
            return back()->with('error', __("errors.status.{$key}.text"));
        }

        Inertia::setRootView('inertia');

        return Inertia::render('Error', [
            'status' => $status,
            'title' => __("errors.status.{$key}.title"),
            'text' => __("errors.status.{$key}.text"),
            'retry' => in_array($status, [419, 429], true) ? __('errors.retry') : null,
            'home' => self::home($area),
            'reference' => null,
        ])->toResponse($request)->setStatusCode($status);
    }

    /** Link bertanda tangan kedaluwarsa (undangan 7 hari, unduhan 12 jam) → arahkan dengan penjelasan. */
    private function expiredLink(Request $request): ?Response
    {
        $route = (string) $request->route()?->getName();
        $client = rescue(fn () => $request->user('client'), null, false);
        $user = rescue(fn () => $request->user('web'), null, false);

        if ($client) {
            app()->setLocale($client->preferredLocale());
        }

        // Undangan kedaluwarsa → halaman "lupa password" untuk membuat password lewat link baru.
        if (str_starts_with($route, 'portal.activate')) {
            return redirect()->route('portal.password.request')->with('error', __('errors.link_expired.activation'));
        }

        // Unduhan file project (klien/tim yang sudah login) → kembali ke dashboard dengan penjelasan.
        // Link lain (lampiran chat pengunjung, bukti bayar tanpa login) tetap ditolak biasa (403).
        if ($route !== 'files.download' || (! $client && ! $user)) {
            return null;
        }

        $message = __('errors.link_expired.download');

        return $client
            ? redirect()->route('portal.dashboard')->with('error', $message)
            : redirect()->route('app.dashboard')->with('error', $message);
    }

    /** @return array{url: string, label: string} */
    private static function home(string $area): array
    {
        return match ($area) {
            'portal' => [
                'url' => rescue(fn () => request()->user('client'), null, false) ? route('portal.dashboard') : route('portal.login'),
                'label' => __('errors.home.dashboard'),
            ],
            'app' => ['url' => route('app.dashboard'), 'label' => __('errors.home.dashboard')],
            default => ['url' => route('home'), 'label' => __('errors.home.site')],
        };
    }

    private function applyLocale(Request $request, string $area): void
    {
        if ($area === 'app') {
            app()->setLocale('id');
        } elseif ($area === 'public') {
            $segment = $request->segment(1);
            Localization::apply(Locales::isSupported($segment) ? $segment : Locales::preferred($request));
        } elseif ($client = rescue(fn () => $request->user('client'), null, false)) {
            app()->setLocale($client->preferredLocale());
        }
    }

    // ================================================================ data tampilan

    /**
     * Kode + label + tautan yang dipakai notifikasi berkode & halaman error.
     *
     * @return array{code: string, whatsapp_url: ?string, details_url: ?string, labels: array<string, string>}
     */
    public static function reference(string $code): array
    {
        return [
            'code' => $code,
            'whatsapp_url' => self::whatsappUrl($code),
            'details_url' => self::isDeveloper() ? route('app.developer.lookup', ['code' => $code]) : null,
            'labels' => [
                'code' => __('errors.code'),
                'copy' => __('errors.copy'),
                'copied' => __('errors.copied'),
                'whatsapp' => __('errors.whatsapp'),
                'details' => __('errors.details'),
            ],
        ];
    }

    public static function pageProps(string $code, int $status, string $area): array
    {
        return [
            'status' => $status,
            'title' => __('errors.server.title'),
            'text' => __('errors.server.text'),
            'retry' => __('errors.retry'),
            'home' => self::home($area),
            'reference' => self::reference($code),
        ];
    }

    /** Tautan wa.me dengan pesan berisi kode error (null bila nomor WA belum diisi). */
    public static function whatsappUrl(string $code): ?string
    {
        $settings = rescue(fn () => app(Settings::class), null, false);
        $number = preg_replace('/\D/', '', (string) rescue(fn () => $settings?->get('contact.whatsapp'), '', false));

        if ($number === '') {
            return null;
        }
        if (str_starts_with($number, '0')) {
            $number = '62'.substr($number, 1);
        }

        $site = rescue(fn () => $settings?->siteName(), config('app.name'), false) ?: config('app.name');
        $text = __('errors.whatsapp_message', ['site' => $site, 'code' => $code, 'url' => ErrorReporter::safeUrl(request()->fullUrl())]);

        return 'https://wa.me/'.$number.'?text='.rawurlencode($text);
    }

    private static function isDeveloper(): bool
    {
        $user = rescue(fn () => request()->user('web'), null, false);

        return $user instanceof User && $user->isDeveloper();
    }

    /** Halaman darurat tanpa database, view, atau aset — hanya kode referensi (dua bahasa). */
    public static function fallback(string $code, int $status = 500): Response
    {
        $safe = htmlspecialchars($code, ENT_QUOTES);
        $html = <<<HTML
            <!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Terjadi kendala</title>
            <style>body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;font-family:system-ui,sans-serif;background:#f6f6f4;color:#18181b;padding:24px}
            main{max-width:440px;text-align:center}code{display:inline-block;margin-top:16px;padding:10px 16px;border-radius:12px;background:#fff;border:1px solid #e4e4e7;font-size:20px;font-weight:700;letter-spacing:.05em}
            p{color:#52525b;line-height:1.6}@media(prefers-color-scheme:dark){body{background:#0b0b0d;color:#f4f4f5}code{background:#18181b;border-color:#27272a}p{color:#a1a1aa}}</style></head>
            <body><main><h1>Maaf, ada kendala di sistem kami</h1><p>Tim kami sudah mencatatnya. Kirim kode ini ke tim kami bila masalah berlanjut.<br><small>Sorry, something went wrong on our side. Please send this code to our team.</small></p>
            <code>{$safe}</code><p><a href="javascript:location.reload()">Coba lagi / Try again</a></p></main></body></html>
            HTML;

        return response($html, $status);
    }
}
