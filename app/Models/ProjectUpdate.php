<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kabar perkembangan project yang diposting tim (bisa dikirim ke email klien). */
class ProjectUpdate extends Model
{
    protected $fillable = ['client_project_id', 'user_id', 'title', 'body', 'progress', 'visible_to_client', 'emailed_at'];

    protected function casts(): array
    {
        return [
            'progress' => 'integer',
            'visible_to_client' => 'boolean',
            'emailed_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
