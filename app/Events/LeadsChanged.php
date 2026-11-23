<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** Pipeline lead berubah (lead baru, pindah tahap, deal). */
class LeadsChanged implements ShouldBroadcastNow
{
    /** Founder yang melakukan perubahan (agar tidak menerima toast untuk aksinya sendiri). */
    public ?int $byUserId;

    public function __construct(public ?int $leadId = null, public ?string $message = null)
    {
        $this->byUserId = auth('web')->id();
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('admin');
    }

    public function broadcastAs(): string
    {
        return 'leads.changed';
    }

    public function broadcastWith(): array
    {
        return ['lead_id' => $this->leadId, 'message' => $this->message, 'by_user' => $this->byUserId];
    }
}
