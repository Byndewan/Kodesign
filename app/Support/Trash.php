<?php

namespace App\Support;

use App\Exceptions\ActionNotAllowed;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\Lead;
use App\Support\Audit\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Tempat sampah: klien, project, dan lead yang dihapus. Bisa dipulihkan founder selama 30 hari,
 * setelah itu dihapus permanen otomatis (codevas:empty-trash).
 */
final class Trash
{
    public const DAYS = 30;

    /** @var array<string, class-string<Model>> */
    public const TYPES = [
        'client' => Client::class,
        'project' => ClientProject::class,
        'lead' => Lead::class,
    ];

    public const LABELS = ['client' => 'Klien', 'project' => 'Project', 'lead' => 'Lead'];

    public static function find(string $type, int $id): Model
    {
        abort_unless(isset(self::TYPES[$type]), 404);

        return self::TYPES[$type]::onlyTrashed()->findOrFail($id);
    }

    /** @return list<array> */
    public static function items(): array
    {
        $items = [];
        foreach (self::TYPES as $type => $class) {
            foreach ($class::onlyTrashed()->latest('deleted_at')->get() as $model) {
                $items[] = [
                    'type' => $type,
                    'type_label' => self::LABELS[$type],
                    'id' => $model->getKey(),
                    'title' => self::title($type, $model),
                    'subtitle' => self::subtitle($type, $model),
                    'deleted_at' => $model->deleted_at->toIso8601String(),
                    'purge_at' => $model->deleted_at->copy()->addDays(self::DAYS)->toIso8601String(),
                    'deleted_by' => self::deletedBy($model),
                    'blocked' => self::restoreBlocker($type, $model),
                ];
            }
        }

        usort($items, fn ($a, $b) => strcmp($b['deleted_at'], $a['deleted_at']));

        return $items;
    }

    /** Alasan sebuah data belum bisa dipulihkan (null = bisa). */
    public static function restoreBlocker(string $type, Model $model): ?string
    {
        return match ($type) {
            'project' => $model->client()->withTrashed()->first()?->trashed() ? 'Kliennya juga ada di tempat sampah — pulihkan kliennya dulu.' : null,
            default => null,
        };
    }

    public static function restore(string $type, Model $model): void
    {
        if ($reason = self::restoreBlocker($type, $model)) {
            throw new ActionNotAllowed($reason);
        }

        DB::transaction(fn () => $model->restore());
    }

    /** Hapus permanen yang sudah lebih dari 30 hari di tempat sampah. */
    public static function purgeExpired(): int
    {
        $count = 0;
        // Urutan: project & lead dulu, baru klien (klien tidak boleh dihapus sebelum project-nya).
        foreach (['project', 'lead', 'client'] as $type) {
            $class = self::TYPES[$type];
            foreach ($class::onlyTrashed()->where('deleted_at', '<=', now()->subDays(self::DAYS))->get() as $model) {
                if ($type === 'client' && ClientProject::withTrashed()->where('client_id', $model->getKey())->exists()) {
                    continue;
                }
                $model->forceDelete();
                $count++;
            }
        }

        return $count;
    }

    private static function title(string $type, Model $model): string
    {
        return match ($type) {
            'client' => $model->name,
            'project' => $model->code.' — '.$model->title,
            default => $model->name,
        };
    }

    private static function subtitle(string $type, Model $model): ?string
    {
        return match ($type) {
            'client' => trim(($model->company ? $model->company.' · ' : '').$model->email),
            'project' => $model->client()->withTrashed()->value('name'),
            default => trim(($model->company ? $model->company.' · ' : '').($model->email ?? '')) ?: null,
        };
    }

    /** Siapa yang menghapus (dari audit log). */
    private static function deletedBy(Model $model): ?string
    {
        return AuditLog::query()
            ->where('subject_type', Audit::subjectType($model))
            ->where('subject_id', $model->getKey())
            ->where('action', 'like', '%.trashed')
            ->latest('id')->value('actor_name');
    }
}
