<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ProjectRequestComment extends Model
{
    protected $fillable = ['project_request_id', 'author_type', 'author_id', 'body'];

    public function request(): BelongsTo
    {
        return $this->belongsTo(ProjectRequest::class, 'project_request_id');
    }

    public function author(): MorphTo
    {
        return $this->morphTo();
    }
}
