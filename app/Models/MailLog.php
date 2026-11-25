<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MailLog extends Model
{
    public const STATUSES = ['queued' => 'Antre', 'sent' => 'Terkirim', 'failed' => 'Gagal'];

    protected $fillable = [
        'mailable', 'type', 'subject', 'recipients', 'status', 'attempts', 'error', 'payload',
        'resent_from_id', 'resent_by', 'sent_at', 'failed_at',
    ];

    protected $hidden = ['payload'];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'sent_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function resender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resent_by');
    }

    public function canResend(): bool
    {
        return filled($this->payload) && $this->status !== 'queued';
    }
}
