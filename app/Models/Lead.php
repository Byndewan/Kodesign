<?php

namespace App\Models;

use App\Enums\LeadSource;
use App\Enums\LeadStage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Lead extends Model
{
    use Concerns\Audited;
    use SoftDeletes;

    protected $fillable = [
        'name', 'email', 'phone', 'company', 'source', 'stage', 'service', 'estimated_value', 'notes',
        'owner_id', 'chat_conversation_id', 'contact_message_id', 'client_id', 'client_project_id',
        'lost_reason', 'next_follow_up_at', 'won_at', 'lost_at', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'source' => LeadSource::class,
            'stage' => LeadStage::class,
            'estimated_value' => 'integer',
            'next_follow_up_at' => 'date',
            'won_at' => 'datetime',
            'lost_at' => 'datetime',
            'sort_order' => 'integer',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class, 'chat_conversation_id');
    }

    public function contactMessage(): BelongsTo
    {
        return $this->belongsTo(ContactMessage::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class)->latest('id');
    }

    public function scopeOpen(Builder $query): void
    {
        $query->whereNotIn('stage', [LeadStage::Won->value, LeadStage::Lost->value]);
    }
}
