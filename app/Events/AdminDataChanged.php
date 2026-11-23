<?php

namespace App\Events;

use App\Models\ChatConversation;
use App\Models\ContactMessage;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** Data admin berubah (konten, pesan masuk) → halaman admin lain ikut terupdate. */
class AdminDataChanged implements ShouldBroadcastNow
{
    public function __construct(public string $source = 'content', public ?string $message = null) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('admin');
    }

    public function broadcastAs(): string
    {
        return 'admin.changed';
    }

    public function broadcastWith(): array
    {
        return [
            'source' => $this->source,
            'message' => $this->message,
            'unread_messages' => ContactMessage::query()->unread()->count(),
            'unread_chats' => ChatConversation::query()->unreadForAdmin()->count(),
        ];
    }
}
