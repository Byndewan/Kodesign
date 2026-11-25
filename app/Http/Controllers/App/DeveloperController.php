<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\ErrorGroup;
use App\Models\ErrorReport;
use App\Models\MailLog;
use App\Support\Errors\DevPeriod;
use App\Support\Errors\ErrorReporter;
use App\Support\Errors\LogReader;
use App\Support\Errors\SystemHealth;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Mode Developer: kesehatan sistem, error berkode dari pengguna, job gagal, dan log.
 * Hanya untuk anggota tim dengan "Akses developer" (middleware developer).
 */
class DeveloperController extends Controller
{
    public function index(Request $request, SystemHealth $health): Response
    {
        $period = DevPeriod::fromRequest($request);
        $reports = fn () => $period->apply(ErrorReport::query(), 'created_at');
        $openInPeriod = fn () => $this->seenIn(ErrorGroup::query()->whereIn('status', ['new', 'investigating']), $period);

        $perDay = $reports()->selectRaw('date(created_at) as day, count(*) as total')->groupBy('day')->pluck('total', 'day');
        $oldest = $period->isAll() ? ErrorReport::query()->min('created_at') : null;

        return Inertia::render('App/Developer/Index', [
            'period' => $period->toArray(),
            // Kesehatan sistem selalu kondisi saat ini (tidak mengikuti periode).
            'checks' => $health->checks(),
            'versions' => $health->versions(),
            'recent' => $this->withPeriodCount($openInPeriod(), $period)
                ->latest('last_seen_at')->limit(6)->get()->map(fn (ErrorGroup $g) => $this->groupRow($g))->all(),
            'stats' => [
                'new' => $openInPeriod()->where('status', 'new')->count(),
                'investigating' => $openInPeriod()->where('status', 'investigating')->count(),
                'occurrences' => $reports()->count(),
                'clients' => $reports()->where('actor_type', 'client')->distinct('actor_id')->count('actor_id'),
                'failed_jobs' => $period->apply(DB::table(config('queue.failed.table', 'failed_jobs')), 'failed_at')->count(),
            ],
            'daily' => array_map(fn (CarbonImmutable $day) => [
                'date' => $day->toDateString(),
                'total' => (int) ($perDay[$day->toDateString()] ?? 0),
            ], $period->days($oldest ? CarbonImmutable::parse($oldest) : null)),
            'outsideOpen' => $this->openOutside($period),
        ]);
    }

    /** Tempel kode dari pengguna (mis. ERR-2611-7KQ3P) → langsung ke detailnya. */
    public function lookup(Request $request): RedirectResponse
    {
        $code = strtoupper(trim((string) $request->query('code')));

        if ($code === '') {
            return back()->with('error', 'Masukkan kode error dari pengguna.');
        }

        $report = ErrorReport::query()->where('code', $code)->first();
        if ($report) {
            return redirect()->route('app.developer.errors.show', ['group' => $report->error_group_id, 'report' => $report->id]);
        }

        // Kode yang dibuat saat database bermasalah hanya tercatat di file log.
        return redirect()->route('app.developer.logs', ['search' => $code, 'level' => 'debug', 'period' => 'all'])->with('error', ErrorReporter::looksLikeCode($code)
            ? "Kode {$code} tidak ada di database (mungkin terjadi saat database bermasalah, atau sudah lewat masa simpan). Dicari di log:"
            : 'Format kode tidak dikenali. Contoh: ERR-2611-7KQ3P. Dicari di log:');
    }

    public function errors(Request $request): Response
    {
        $status = (string) $request->query('status', 'open');
        $area = $request->query('area');
        $search = trim((string) $request->query('search'));
        $period = DevPeriod::fromRequest($request);

        $groups = $this->withPeriodCount($this->seenIn(ErrorGroup::query(), $period), $period)
            ->when($status === 'open', fn ($q) => $q->whereIn('status', ['new', 'investigating']))
            ->when(array_key_exists($status, ErrorGroup::STATUSES), fn ($q) => $q->where('status', $status))
            ->when(array_key_exists((string) $area, ErrorGroup::AREAS), fn ($q) => $q->where('area', $area))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('exception', 'like', "%{$search}%")
                ->orWhere('message', 'like', "%{$search}%")->orWhere('file', 'like', "%{$search}%")))
            ->latest('last_seen_at')
            ->paginate(30)->withQueryString();

        return Inertia::render('App/Developer/Errors', [
            'groups' => $groups->through(fn (ErrorGroup $g) => $this->groupRow($g)),
            'filters' => ['status' => $status, 'area' => $area, 'search' => $search],
            'period' => $period->toArray(),
            'statuses' => ErrorGroup::STATUSES,
            'areas' => ErrorGroup::AREAS,
            'counts' => $this->seenIn(ErrorGroup::query(), $period)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'outsideOpen' => $this->openOutside($period),
        ]);
    }

    public function showError(Request $request, ErrorGroup $group): Response
    {
        $group->load('resolver:id,name');
        $period = DevPeriod::fromRequest($request);
        $reports = $period->apply($group->reports(), 'created_at')->limit(200)->get();
        $selected = $request->integer('report')
            ? ErrorReport::query()->where('error_group_id', $group->id)->find($request->integer('report'))
            : null;
        $selected ??= $reports->first();

        return Inertia::render('App/Developer/ErrorShow', [
            'period' => $period->toArray(),
            'periodTotal' => $period->apply(ErrorReport::query()->where('error_group_id', $group->id), 'created_at')->count(),
            'group' => $this->groupRow($group) + [
                'note' => $group->note,
                'resolver' => $group->resolver?->name,
                'resolved_at' => $group->resolved_at?->toIso8601String(),
                'first_seen_at' => $group->first_seen_at->toIso8601String(),
                'affected_clients' => ErrorReport::query()->where('error_group_id', $group->id)->where('actor_type', 'client')->distinct('actor_id')->count('actor_id'),
                'affected_team' => ErrorReport::query()->where('error_group_id', $group->id)->where('actor_type', 'user')->distinct('actor_id')->count('actor_id'),
            ],
            'reports' => $reports->map(fn (ErrorReport $r) => [
                'id' => $r->id,
                'code' => $r->code,
                'area' => $r->area,
                'actor' => $r->actor_name ? ($r->actor_type === 'client' ? 'Klien' : 'Tim').': '.$r->actor_name : null,
                'url' => $r->url,
                'created_at' => $r->created_at->toIso8601String(),
            ])->all(),
            'report' => $selected ? [
                'id' => $selected->id,
                'code' => $selected->code,
                'area' => ErrorGroup::AREAS[$selected->area] ?? $selected->area,
                'status' => $selected->status,
                'method' => $selected->method,
                'url' => $selected->url,
                'route' => $selected->route,
                'actor' => $selected->actor_name ? ($selected->actor_type === 'client' ? 'Klien' : 'Tim').': '.$selected->actor_name.' (#'.$selected->actor_id.')' : 'Tamu / sistem',
                'ip' => $selected->ip,
                'user_agent' => $selected->user_agent,
                'input' => $selected->input,
                'context' => $selected->context,
                'trace' => $selected->trace,
                'created_at' => $selected->created_at->toIso8601String(),
            ] : null,
            'statuses' => ErrorGroup::STATUSES,
        ]);
    }

    public function updateError(Request $request, ErrorGroup $group): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(ErrorGroup::STATUSES))],
            'note' => ['nullable', 'string', 'max:5000'],
        ]);

        $resolved = $data['status'] === 'resolved';
        $group->forceFill($data + [
            'resolved_by' => $resolved ? ($group->resolved_by ?? $request->user('web')->id) : null,
            'resolved_at' => $resolved ? ($group->resolved_at ?? now()) : null,
        ])->save();

        return back()->with('status', 'Status error disimpan.');
    }

    // ================================================================ job gagal

    public function jobs(Request $request): Response
    {
        $period = DevPeriod::fromRequest($request);
        $table = config('queue.failed.table', 'failed_jobs');
        $jobs = $period->apply(DB::table($table), 'failed_at')->latest('failed_at')->paginate(30)->withQueryString();

        return Inertia::render('App/Developer/Jobs', [
            'period' => $period->toArray(),
            'totalAll' => DB::table($table)->count(),
            'jobs' => $jobs->through(function ($job) {
                $payload = json_decode($job->payload, true) ?: [];

                return [
                    'uuid' => $job->uuid,
                    'name' => class_basename($payload['displayName'] ?? 'Job'),
                    'queue' => $job->queue,
                    'attempts' => $payload['attempts'] ?? null,
                    'exception' => Str::before((string) $job->exception, "\n"),
                    'trace' => Str::limit((string) $job->exception, 12000, "\n…"),
                    'failed_at' => $job->failed_at,
                ];
            }),
        ]);
    }

    public function retryJob(string $uuid): RedirectResponse
    {
        Artisan::call('queue:retry', ['id' => [$uuid]]);

        return back()->with('status', 'Job dikirim ulang ke antrean.');
    }

    public function retryAllJobs(): RedirectResponse
    {
        Artisan::call('queue:retry', ['id' => ['all']]);

        return back()->with('status', 'Semua job gagal dikirim ulang ke antrean.');
    }

    public function destroyJob(string $uuid): RedirectResponse
    {
        Artisan::call('queue:forget', ['id' => $uuid]);

        return back()->with('status', 'Job gagal dihapus.');
    }

    // ================================================================ log

    public function logs(Request $request, LogReader $reader): Response
    {
        $level = in_array($request->query('level'), ['error', 'warning', 'info', 'debug'], true) ? $request->query('level') : 'warning';
        $search = trim((string) $request->query('search'));
        // Mencari kode error tertentu tidak dibatasi periode.
        $period = ErrorReporter::looksLikeCode($search) ? DevPeriod::make('all') : DevPeriod::fromRequest($request);

        return Inertia::render('App/Developer/Logs', [
            'log' => $reader->read($level, $search !== '' ? $search : null, period: $period),
            'filters' => ['level' => $level, 'search' => $search],
            'period' => $period->toArray(),
        ]);
    }

    // ================================================================ riwayat email

    public function emails(Request $request): Response
    {
        $period = DevPeriod::fromRequest($request);
        $status = array_key_exists((string) $request->query('status'), MailLog::STATUSES) ? $request->query('status') : null;
        $search = trim((string) $request->query('search'));
        $base = fn () => $period->apply(MailLog::query(), 'created_at')
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('recipients', 'like', "%{$search}%")
                ->orWhere('subject', 'like', "%{$search}%")->orWhere('mailable', 'like', "%{$search}%")->orWhere('type', 'like', "%{$search}%")));

        $mails = $base()->with('resender:id,name')->when($status, fn ($q) => $q->where('status', $status))
            ->latest('id')->paginate(40)->withQueryString();

        return Inertia::render('App/Developer/Emails', [
            'period' => $period->toArray(),
            'filters' => ['status' => $status, 'search' => $search],
            'statuses' => MailLog::STATUSES,
            'counts' => $base()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'mails' => $mails->through(fn (MailLog $m) => [
                'id' => $m->id,
                'mailable' => $m->mailable,
                'type' => $m->type,
                'subject' => $m->subject,
                'recipients' => $m->recipients,
                'status' => $m->status,
                'status_label' => MailLog::STATUSES[$m->status] ?? $m->status,
                'attempts' => $m->attempts,
                'error' => $m->error,
                'can_resend' => $m->canResend(),
                'resent' => $m->resent_from_id ? ['from' => $m->resent_from_id, 'by' => $m->resender?->name] : null,
                'created_at' => $m->created_at->toIso8601String(),
                'sent_at' => $m->sent_at?->toIso8601String(),
                'failed_at' => $m->failed_at?->toIso8601String(),
            ]),
        ]);
    }

    public function resendEmail(Request $request, MailLog $mail): RedirectResponse
    {
        if (! $mail->canResend()) {
            return back()->with('error', 'Email ini tidak bisa dikirim ulang dari sini (berisi link rahasia, atau masih antre).');
        }

        try {
            $mailable = unserialize($mail->payload);
            $mailable->mailLogId = null;
            Mail::send($mailable);
        } catch (Throwable $e) {
            return back()->with('error', 'Gagal mengirim ulang: '.Str::limit($e->getMessage(), 200));
        }

        if ($mailable->mailLogId) {
            MailLog::query()->whereKey($mailable->mailLogId)->update(['resent_from_id' => $mail->id, 'resent_by' => $request->user('web')->id]);
        }

        return back()->with('status', 'Email dikirim ulang ke '.$mail->recipients.'.');
    }

    // ================================================================ util

    /** Jenis error yang punya kejadian di dalam periode. */
    private function seenIn(Builder $query, DevPeriod $period): Builder
    {
        return $period->isAll() ? $query : $query->whereHas('reports', fn ($q) => $period->apply($q, 'created_at'));
    }

    private function withPeriodCount(Builder $query, DevPeriod $period): Builder
    {
        return $query->withCount(['reports as period_count' => fn ($q) => $period->apply($q, 'created_at')]);
    }

    /** Error yang belum ditangani tapi tidak muncul di periode ini, agar tidak terlupakan. */
    private function openOutside(DevPeriod $period): int
    {
        return $period->isAll() ? 0 : ErrorGroup::query()->whereIn('status', ['new', 'investigating'])
            ->whereDoesntHave('reports', fn ($q) => $period->apply($q, 'created_at'))->count();
    }

    private function groupRow(ErrorGroup $group): array
    {
        return [
            'id' => $group->id,
            'exception' => $group->exception,
            'short' => $group->shortException(),
            'message' => Str::limit($group->message, 300),
            'location' => $group->file ? $group->file.':'.$group->line : null,
            'area' => $group->area,
            'area_label' => ErrorGroup::AREAS[$group->area] ?? $group->area,
            'status' => $group->status,
            'status_label' => ErrorGroup::STATUSES[$group->status] ?? $group->status,
            'occurrences' => $group->occurrences,
            'period_count' => $group->period_count ?? null,
            'last_seen_at' => $group->last_seen_at->toIso8601String(),
        ];
    }
}
