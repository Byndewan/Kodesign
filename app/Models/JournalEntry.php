<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Jurnal (header). Jurnal tidak pernah diubah/dihapus — koreksi selalu lewat jurnal pembalik. */
class JournalEntry extends Model
{
    use Concerns\Audited;

    protected $fillable = ['number', 'date', 'description', 'source_type', 'source_id', 'source_key', 'reverses_id', 'reversed_by_id', 'created_by'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('id');
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_by_id');
    }

    /** Jurnal yang masih berlaku (belum dibalik & bukan pembalik). */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('reversed_by_id')->whereNull('reverses_id');
    }

    public function isManual(): bool
    {
        return $this->source_type === null;
    }

    public function total(): int
    {
        return (int) $this->lines->sum('debit');
    }
}
