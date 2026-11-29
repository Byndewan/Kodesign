<?php

namespace App\Models\Concerns;

use App\Support\Audit\Audit;
use App\Support\Audit\AuditSubjects;
use Illuminate\Database\Eloquent\SoftDeletes;
use Throwable;

/**
 * Catat setiap perubahan model ke audit log (aturannya di App\Support\Audit\AuditSubjects).
 */
trait Audited
{
    public static function bootAudited(): void
    {
        static::created(fn ($model) => $model->writeAudit('created'));
        static::updated(fn ($model) => $model->writeAudit('updated'));
        static::deleted(function ($model) {
            $soft = in_array(SoftDeletes::class, class_uses_recursive($model), true);
            $model->writeAudit(! $soft ? 'deleted' : ($model->isForceDeleting() ? 'force_deleted' : 'trashed'));
        });

        if (method_exists(static::class, 'restored')) {
            static::restored(fn ($model) => $model->writeAudit('restored'));
        }
    }

    protected function writeAudit(string $event): void
    {
        try {
            $config = AuditSubjects::for($this);
            if (! $config || ! in_array($event, $config['events'], true)) {
                return;
            }
            if (isset($config['when']) && ! $config['when']($this)) {
                return;
            }

            $only = $config['only'] ?? [];
            $ignore = $config['ignore'] ?? [];
            $pick = fn (array $values) => $only ? array_intersect_key($values, array_flip($only)) : $values;

            [$old, $new] = match ($event) {
                'created' => [[], $pick($this->auditValues(array_keys($this->getAttributes())))],
                'updated' => [
                    $pick($this->auditValues(array_keys($this->getChanges()), original: true)),
                    $pick($this->auditValues(array_keys($this->getChanges()))),
                ],
                'restored' => [[], []],
                default => [$pick($this->auditValues(array_keys($this->getAttributes()), original: true)), []],
            };

            $changes = Audit::diff($old, $new, $ignore);
            if ($event === 'updated' && ! $changes) {
                return;
            }

            $area = isset($config['area_by']) ? $config['area_by']($this) : $config['area'];
            $title = rescue(fn () => $config['title']($this), null, false);

            Audit::record("{$config['key']}.{$event}", $area, $this, $title, $changes ?: null);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** Nilai atribut (sudah di-cast: enum, tanggal, array). */
    private function auditValues(array $keys, bool $original = false): array
    {
        $values = [];
        foreach ($keys as $key) {
            $values[$key] = $original ? $this->getOriginal($key) : $this->getAttribute($key);
        }

        return $values;
    }
}
