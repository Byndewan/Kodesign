<?php

namespace App\Models;

use App\Enums\MilestoneStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProjectMilestone extends Model
{
    protected $fillable = ['client_project_id', 'title', 'description', 'weight', 'status', 'due_date', 'approved_at', 'sort_order'];

    protected function casts(): array
    {
        return [
            'status' => MilestoneStatus::class,
            'weight' => 'integer',
            'due_date' => 'date',
            'approved_at' => 'datetime',
            'sort_order' => 'integer',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(ProjectTask::class, 'milestone_id')->orderBy('sort_order')->orderBy('id');
    }
}
