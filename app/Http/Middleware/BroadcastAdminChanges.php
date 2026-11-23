<?php

namespace App\Http\Middleware;

use App\Events\AdminDataChanged;
use App\Events\SiteContentUpdated;
use App\Realtime\Realtime;
use App\Support\ContentCache;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Setelah admin berhasil mengubah data, beri tahu:
 *  - pengunjung situs (konten publik berubah → halaman memperbarui diri), dan
 *  - admin lain yang sedang membuka panel.
 */
class BroadcastAdminChanges
{
    /** Route yang mengubah konten publik. */
    private const CONTENT_ROUTES = [
        'admin.pages.*', 'admin.sections.*', 'admin.projects.*',
        'admin.testimonials.*', 'admin.founders.*', 'admin.settings.*',
    ];

    /** Route yang hanya relevan untuk admin. */
    private const ADMIN_ROUTES = ['admin.messages.*'];

    /** Bukan perubahan data. */
    private const IGNORED = ['admin.sections.preview', 'admin.pages.preview', 'admin.uploads.store'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->isMethodSafe() || $response->getStatusCode() >= 400 || $request->routeIs(...self::IGNORED)) {
            return $response;
        }

        // Redirect kembali dengan error validasi = tidak ada yang tersimpan.
        if ($request->hasSession() && $request->session()->has('errors')) {
            return $response;
        }

        if ($request->routeIs(...self::CONTENT_ROUTES)) {
            // Perubahan via query langsung (mis. urutan drag & drop) tidak memicu event model.
            ContentCache::instance()->bump();
            Realtime::defer(new SiteContentUpdated);
            Realtime::defer(new AdminDataChanged('content', 'Konten diperbarui oleh '.$request->user()?->name));
        } elseif ($request->routeIs(...self::ADMIN_ROUTES)) {
            Realtime::defer(new AdminDataChanged('messages'));
        }

        return $response;
    }
}
