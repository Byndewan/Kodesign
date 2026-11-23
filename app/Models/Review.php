<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ulasan klien untuk project yang selesai → bisa dipublikasikan sebagai testimoni di website. */
class Review extends Model
{
    protected $fillable = [
        'client_project_id', 'client_id', 'status', 'rating', 'body', 'display_name', 'display_role', 'display_company',
        'allow_publish', 'locale', 'requested_at', 'reminded_at', 'submitted_at', 'testimonial_id',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'allow_publish' => 'boolean',
            'requested_at' => 'datetime',
            'reminded_at' => 'datetime',
            'submitted_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function testimonial(): BelongsTo
    {
        return $this->belongsTo(Testimonial::class);
    }
}
