<?php

namespace App\Http\Controllers;

use App\Exceptions\BrowserError;
use App\Support\Errors\ErrorReporter;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Menerima laporan error JavaScript dari browser (lihat resources/js/error-beacon.js) dan
 * mencatatnya seperti error server, agar muncul di Mode Developer dengan area yang benar.
 * Pengguna tidak melihat apa pun; jawaban selalu 204.
 */
class BrowserErrorController extends Controller
{
    /** Error bawaan browser/ekstensi yang bukan kesalahan aplikasi. */
    private const NOISE = [
        'ResizeObserver loop',
        'Script error.',
        'Non-Error promise rejection captured',
        'Load failed',
        'NetworkError when attempting to fetch resource',
        'Failed to fetch',
        'The operation was aborted',
        'AbortError',
    ];

    public function __invoke(Request $request, ErrorReporter $reporter): Response
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'message' => ['required', 'string', 'max:2000'],
            'source' => ['nullable', 'string', 'max:2000'],
            'line' => ['nullable', 'integer', 'min:0'],
            'stack' => ['nullable', 'string', 'max:20000'],
            'page' => ['required', 'string', 'max:2000'],
            'kind' => ['nullable', 'string', 'in:error,rejection,vue'],
        ]);

        $page = $this->ownUrl($data['page']);
        $source = $this->sourcePath($data['source'] ?? null);

        // Hanya error dari halaman & skrip situs ini (bukan ekstensi browser atau skrip pihak ketiga).
        if ($page === null || $source === false || Str::contains($data['message'], self::NOISE)) {
            return response()->noContent();
        }

        $error = new BrowserError(
            name: (string) ($data['name'] ?? 'Error'),
            message: $data['message'],
            source: $source ?? '(inline)',
            sourceLine: (int) ($data['line'] ?? 0),
            stack: $data['stack'] ?? null,
            pageUrl: $page,
            kind: $data['kind'] ?? 'error',
        );

        $reporter->capture($error, ErrorReporter::areaForPath((string) parse_url($page, PHP_URL_PATH)));

        return response()->noContent();
    }

    /** URL halaman harus milik situs ini. */
    private function ownUrl(string $url): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);

        return $host && strcasecmp($host, request()->getHost()) === 0 ? $url : null;
    }

    /**
     * Path file skrip tanpa domain & hash build (agar error yang sama di build berbeda tetap satu grup).
     * false = bukan skrip situs ini.
     */
    private function sourcePath(?string $source): string|false|null
    {
        if (! filled($source)) {
            return null;
        }

        $host = parse_url($source, PHP_URL_HOST);
        if (! $host || strcasecmp($host, request()->getHost()) !== 0) {
            return false;
        }

        $path = (string) parse_url($source, PHP_URL_PATH);

        // /build/assets/Show-Bx9k2LQa.js → /build/assets/Show.js
        return (string) preg_replace('/-[A-Za-z0-9_]{8}(?=\.js$)/', '', $path);
    }
}
