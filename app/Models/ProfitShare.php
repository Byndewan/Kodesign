<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Porsi satu orang dalam satu pembagian (atau porsi yang ditahan di perusahaan). */
class ProfitShare extends Model
{
    use Concerns\Audited;

    protected $fillable = [
        'profit_distribution_id', 'user_id', 'label', 'percent', 'amount', 'retained',
        'paid_at', 'paid_from_account_id', 'reference',
    ];

    protected function casts(): array
    {
        return [
            'percent' => 'float',
            'amount' => 'integer',
            'retained' => 'boolean',
            'paid_at' => 'date',
        ];
    }

    public function distribution(): BelongsTo
    {
        return $this->belongsTo(ProfitDistribution::class, 'profit_distribution_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function paidFrom(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'paid_from_account_id');
    }
}
