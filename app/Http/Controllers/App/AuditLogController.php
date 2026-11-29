<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Audit\Audit;
use App\Support\Audit\AuditIntegrity;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Audit log keamanan (hanya founder): hanya baca, tidak ada aksi ubah/hapus. */
class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $tz = config('app.timezone');
        $from = $this->date($request->query('from')) ?? CarbonImmutable::now($tz)->subDays(29)->startOfDay();
        $to = $this->date($request->query('to'))?->endOfDay() ?? CarbonImmutable::now($tz)->endOfDay();
        $area = array_key_exists((string) $request->query('area'), Audit::AREAS) ? $request->query('area') : null;
        $actor = $request->query('actor');
        $search = trim((string) $request->query('search'));

        $logs = AuditLog::query()
            ->whereBetween('created_at', [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s.u')])
            ->when($area, fn ($q) => $q->where('area', $area))
            ->when($actor === 'system', fn ($q) => $q->where('actor_type', '!=', 'user'))
            ->when(is_numeric($actor), fn ($q) => $q->where('actor_type', 'user')->where('actor_id', (int) $actor))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('subject_label', 'like', "%{$search}%")
                ->orWhere('action', 'like', "%{$search}%")->orWhere('ip', 'like', "%{$search}%")
                ->orWhere('changes', 'like', "%{$search}%")->orWhere('meta', 'like', "%{$search}%")))
            ->orderByDesc('id')
            ->paginate(50)->withQueryString();

        return Inertia::render('App/Audit/Index', [
            'logs' => $logs->through(fn (AuditLog $log) => [
                'id' => $log->id,
                'at' => $log->created_at->toIso8601String(),
                'actor' => $log->actor_name ?? ($log->actor_type === 'system' ? 'Sistem' : '—'),
                'actor_type' => $log->actor_type,
                'area' => $log->area,
                'area_label' => Audit::AREAS[$log->area] ?? $log->area,
                'action' => $log->action,
                'label' => Audit::label($log),
                'subject' => $log->subject_label,
                'changes' => $log->changes,
                'meta' => $log->meta,
                'ip' => $log->ip,
                'user_agent' => $log->user_agent,
                'danger' => in_array($log->action, ['auth.failed', 'auth.lockout', 'backup.restored'], true) || str_starts_with($log->action, 'payment_account.'),
            ]),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'area' => $area, 'actor' => $actor, 'search' => $search],
            'areas' => Audit::AREAS,
            'actors' => User::query()->orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all(),
            'integrity' => AuditIntegrity::check(),
            'total' => AuditLog::query()->count(),
        ]);
    }

    /** Cek ulang seluruh rantai dari catatan pertama. */
    public function verify(): RedirectResponse
    {
        $result = AuditIntegrity::check(full: true);

        return back()->with($result['ok'] ? 'status' : 'error', $result['ok']
            ? "Rantai audit log utuh ({$result['checked']} catatan dicek)."
            : "Rantai audit log PUTUS di catatan #{$result['broken_at']} — ada data yang diubah langsung di database.");
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
            ? rescue(fn () => CarbonImmutable::createFromFormat('Y-m-d', $value, config('app.timezone'))->startOfDay(), null, false)
            : null;
    }
}
