<?php

namespace App\Support\Errors;

use App\Events\AdminDataChanged;
use App\Mail\TeamNotification;
use App\Models\ErrorGroup;
use App\Models\User;
use App\Realtime\Realtime;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Pemberitahuan untuk developer saat ada jenis error BARU (atau yang sudah selesai muncul lagi):
 * - badge & toast di panel (realtime) untuk anggota dengan akses developer,
 * - email hanya untuk error yang dialami klien/pengunjung (portal & situs publik), termasuk jenis
 *   error lama yang baru pertama kali mengenai klien.
 *
 * Isi notifikasi sengaja tanpa pesan error mentah / nama class (bisa memuat data pribadi atau
 * detail teknis): cukup kode, area, jumlah kejadian, dan link ke Mode Developer.
 */
final class DeveloperAlerts
{
    /** Area yang dilihat klien/pengunjung → layak dikirimi email. */
    public const CLIENT_FACING = ['portal', 'public'];

    private const MAX_EMAILS_PER_HOUR = 10;

    public static function newError(ErrorGroup $group, string $area, string $code, bool $regressed = false): void
    {
        $label = ErrorGroup::AREAS[$area] ?? $area;
        $what = $regressed ? 'Error muncul lagi' : 'Error baru';

        try {
            Realtime::defer(new AdminDataChanged('errors', "{$what} di {$label} ({$code})"), 'errors:'.$group->id);
        } catch (Throwable) {
            // Realtime opsional.
        }

        if (in_array($area, self::CLIENT_FACING, true)) {
            self::mail($group, "{$what} di {$label}", "Ada pengguna yang mengalami error di {$label}.", $code);
        }
    }

    /** Jenis error yang sudah tercatat (mis. dari panel tim) kini dialami klien/pengunjung. */
    public static function firstClientHit(ErrorGroup $group, string $area, string $code): void
    {
        $label = ErrorGroup::AREAS[$area] ?? $area;

        try {
            Realtime::defer(new AdminDataChanged('errors', "Error kini dialami klien di {$label} ({$code})"), 'errors:'.$group->id);
        } catch (Throwable) {
            // Realtime opsional.
        }

        self::mail($group, "Error kini dialami klien di {$label}", "Jenis error yang sudah tercatat sebelumnya kini juga dialami pengguna di {$label}.", $code);
    }

    private static function mail(ErrorGroup $group, string $title, string $intro, string $code): void
    {
        try {
            // Satu email per jenis error per hari, maksimal 10 email per jam secara keseluruhan.
            if (! Cache::add('dev-alert:'.$group->id, true, now()->addDay())) {
                return;
            }
            if (RateLimiter::tooManyAttempts('dev-alert-mail', self::MAX_EMAILS_PER_HOUR)) {
                return;
            }
            RateLimiter::hit('dev-alert-mail', 3600);

            $details = implode("\n", [
                "Kode referensi: {$code}",
                'Area: '.(ErrorGroup::AREAS[$group->area] ?? $group->area).' (pertama kali tercatat)',
                "Jumlah kejadian: {$group->occurrences}",
                'Pertama terlihat: '.$group->first_seen_at?->timezone(config('app.timezone'))->format('d M Y H:i'),
            ]);

            $emails = User::query()->where('is_developer', true)->where('is_active', true)->pluck('email')->filter()->all();
            foreach ($emails as $email) {
                Mail::to($email)->send(new TeamNotification(
                    $title,
                    $intro.' Pengguna hanya melihat kode referensi; detail lengkapnya ada di Mode Developer.',
                    route('app.developer.errors.show', $group),
                    $details,
                ));
            }
        } catch (Throwable) {
            // Email opsional; kegagalannya tidak boleh mengganggu pencatatan error.
        }
    }
}
