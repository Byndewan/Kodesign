<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** Satu kali pembagian (per project atau per bulan) beserta porsi tiap founder. */
class ProfitDistribution extends Model
{
    use Concerns\Audited;

    protected $fillable = [
        'number', 'profit_share_scheme_id', 'scheme_name', 'basis', 'client_project_id', 'year', 'month',
        'calculation', 'suggested_amount', 'amount', 'notes', 'status', 'approved_at', 'approved_by', 'cancelled_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'calculation' => 'array',
            'suggested_amount' => 'integer',
            'amount' => 'integer',
            'year' => 'integer',
            'month' => 'integer',
            'approved_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function shares(): HasMany
    {
        return $this->hasMany(ProfitShare::class)->orderBy('retained')->orderBy('id');
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(ProfitShareScheme::class, 'profit_share_scheme_id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Disetujui atau sudah cair (dihitung sebagai "sudah dibagi"). */
    public function scopeCommitted(Builder $query): void
    {
        $query->whereIn('status', ['approved', 'paid']);
    }

    public function periodLabel(): string
    {
        if ($this->basis === 'monthly') {
            return Carbon::create($this->year, $this->month, 1)->locale('id')->translatedFormat('F Y');
        }

        return $this->project ? "{$this->project->code} — {$this->project->title}" : 'Project dihapus';
    }

    /** Porsi founder (bukan porsi perusahaan) yang harus dicairkan. */
    public function payoutTotal(): int
    {
        return (int) $this->shares->where('retained', false)->sum('amount');
    }
}
