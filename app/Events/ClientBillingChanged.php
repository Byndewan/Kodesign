<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Data tagihan berubah (penawaran, invoice, pembayaran) → portal klien & back-office yang terbuka memuat ulang.
 * Penawaran untuk lead (belum jadi klien) hanya dikirim ke channel admin.
 */
class ClientBillingChanged implements ShouldBroadcastNow
{
    public ?int $byUserId;

    public function __construct(
        public ?int $clientId,
        public ?string $adminMessage = null,
        public ?string $clientMessage = null,
        public bool $byClient = false,
    ) {
        $this->byUserId = auth('web')->id();
    }

    public function broadcastOn(): array
    {
        return array_values(array_filter([
            $this->clientId ? new PrivateChannel('client.'.$this->clientId) : null,
            new PrivateChannel('admin'),
        ]));
    }

    public function broadcastAs(): string
    {
        return 'billing.changed';
    }

    public function broadcastWith(): array
    {
        return [
            'client_id' => $this->clientId,
            'admin_message' => $this->adminMessage,
            'client_message' => $this->clientMessage,
            'by_client' => $this->byClient,
            'by_user' => $this->byUserId,
        ];
    }
}
