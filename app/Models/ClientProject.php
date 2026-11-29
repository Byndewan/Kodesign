<?php

namespace App\Models;

use App\Enums\ClientProjectStatus;
use App\Enums\MilestoneStatus;
use App\Enums\RequestStatus;
use App\Enums\TaskStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Project milik klien (internal + portal). Berbeda dari Project portfolio publik. */
class ClientProject extends Model
{
    use Concerns\Audited;
    use SoftDeletes;

    protected $fillable = [
        'code', 'client_id', 'title', 'description', 'service', 'status', 'progress', 'progress_mode',
        'start_date', 'due_date', 'finished_at', 'contract_value', 'trello_url',
        'spreadsheet_id', 'spreadsheet_url', 'sheet_synced_at', 'sheet_sync_error',
        'manager_id', 'portfolio_project_id',
    ];

    protected function casts(): array
    {
        return [
            'status' => ClientProjectStatus::class,
            'progress' => 'integer',
            'contract_value' => 'integer',
            'start_date' => 'date',
            'due_date' => 'date',
            'finished_at' => 'datetime',
            'sheet_synced_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    // ---------------------------------------------------------------- relasi

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id');
    }

    public function lead(): HasOne
    {
        return $this->hasOne(Lead::class);
    }

    public function portfolioProject(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'portfolio_project_id');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class)->orderBy('sort_order')->orderBy('id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class)->orderBy('sort_order')->orderBy('id');
    }

    public function requests(): HasMany
    {
        return $this->hasMany(ProjectRequest::class)->latest('id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(ProjectFile::class)->latest('id');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(ProjectUpdate::class)->latest('id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class)->latest('id');
    }

    // ---------------------------------------------------------------- scope

    public function scopeActive(Builder $query): void
    {
        $query->whereNotIn('status', [ClientProjectStatus::Done->value, ClientProjectStatus::Cancelled->value]);
    }

    // ---------------------------------------------------------------- logika

    /**
     * Dihapus = masuk tempat sampah (bisa dipulihkan 30 hari). Baru saat dihapus PERMANEN:
     * invoice draf ikut dihapus, lead dilepas, dan folder file project dibersihkan.
     */
    protected static function booted(): void
    {
        static::forceDeleting(function (self $project) {
            Invoice::query()->where('client_project_id', $project->id)->where('status', 'draft')->delete();
            Lead::withTrashed()->where('client_project_id', $project->id)->update(['client_project_id' => null]);
        });
        static::forceDeleted(function (self $project) {
            Storage::disk(ProjectFile::DISK)->deleteDirectory('projects/'.$project->code);
        });
    }

    /** Kode unik berurutan per bulan: CDV-2611-001. */
    public static function nextCode(): string
    {
        $prefix = 'CDV-'.now()->format('ym').'-';
        $last = static::withTrashed()->where('code', 'like', $prefix.'%')->orderByDesc('code')->value('code');
        $number = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad((string) $number, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Progress otomatis dari milestone (berbobot). Milestone yang punya task
     * dihitung proporsional dari task yang selesai; milestone "Disetujui" = penuh.
     */
    public function calculateProgress(): int
    {
        if ($this->status === ClientProjectStatus::Done) {
            return 100;
        }

        $milestones = $this->milestones()->get(['id', 'weight', 'status']);
        $totalWeight = (int) $milestones->sum('weight');

        if ($totalWeight === 0) {
            return (int) $this->progress;
        }

        $taskStats = ProjectTask::query()
            ->where('client_project_id', $this->id)
            ->whereNotNull('milestone_id')
            ->groupBy('milestone_id')
            ->select('milestone_id', DB::raw('count(*) as total'), DB::raw("sum(case when status = '".TaskStatus::Done->value."' then 1 else 0 end) as done"))
            ->get()
            ->keyBy('milestone_id');

        $earned = 0.0;
        $allApproved = true;

        foreach ($milestones as $milestone) {
            $status = $milestone->status instanceof MilestoneStatus ? $milestone->status : MilestoneStatus::from($milestone->status);

            if (in_array($status, [MilestoneStatus::Approved], true)) {
                $earned += $milestone->weight;

                continue;
            }

            $allApproved = false;
            $stats = $taskStats->get($milestone->id);

            if ($stats && $stats->total > 0) {
                // Maksimal 95% bobot sebelum disetujui klien.
                $earned += $milestone->weight * 0.95 * ((int) $stats->done / (int) $stats->total);
            } elseif ($status === MilestoneStatus::Review) {
                $earned += $milestone->weight * 0.95;
            }
        }

        // Dibulatkan normal (hindari 28,999… → 28); 100% hanya bila semua tahapan disetujui.
        $percent = (int) round($earned / $totalWeight * 100);

        return max(0, min($allApproved ? 100 : 99, $percent));
    }

    public function refreshProgress(): void
    {
        if ($this->progress_mode !== 'auto') {
            return;
        }

        $progress = $this->calculateProgress();

        if ($progress !== (int) $this->progress) {
            $this->forceFill(['progress' => $progress])->saveQuietly();
        }
    }

    public function openRequestsCount(): int
    {
        return $this->requests()->reorder()->whereNotIn('status', [RequestStatus::Done->value, RequestStatus::Rejected->value])->count();
    }

    public function channelName(): string
    {
        return 'client-project.'.$this->id;
    }
}
