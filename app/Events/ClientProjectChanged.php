<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** Data project berubah → portal klien & back-office yang terbuka memuat ulang datanya. */
class ClientProjectChanged implements ShouldBroadcastNow
{
    public function __construct(
        public int $projectId,
        public string $code,
        public string $what = 'updated',
        public ?string $message = null,
        public bool $byClient = false,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('client-project.'.$this->projectId),
            new PrivateChannel('admin'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'project.changed';
    }

    public function broadcastWith(): array
    {
        return [
            'project_id' => $this->projectId,
            'code' => $this->code,
            'what' => $this->what,
            'message' => $this->message,
            'by_client' => $this->byClient,
        ];
    }
}
