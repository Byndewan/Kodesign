<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfitShareSchemeMember extends Model
{
    use Concerns\Audited;

    public $timestamps = false;

    protected $fillable = ['profit_share_scheme_id', 'user_id', 'label', 'percent', 'sort_order'];

    protected function casts(): array
    {
        return ['percent' => 'float'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Tanpa user = porsi yang ditahan di perusahaan (dana cadangan). */
    public function isRetained(): bool
    {
        return $this->user_id === null;
    }

    public function displayName(): string
    {
        return $this->label ?: ($this->user?->name ?? 'Kas perusahaan');
    }
}
