<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Skema bagi hasil: siapa mendapat berapa persen (total 100%). */
class ProfitShareScheme extends Model
{
    use Concerns\Audited;

    protected $fillable = ['name', 'basis', 'is_default', 'is_active', 'notes'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public function members(): HasMany
    {
        return $this->hasMany(ProfitShareSchemeMember::class)->orderBy('sort_order')->orderBy('id');
    }

    public function distributions(): HasMany
    {
        return $this->hasMany(ProfitDistribution::class);
    }
}
