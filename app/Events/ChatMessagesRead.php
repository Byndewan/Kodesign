<?php

namespace App\Events;

use App\Models\ChatConversation;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** Salah satu pihak membaca pesan sampai ID tertentu (untuk centang "dibaca"). */
class ChatMessagesRead implements ShouldBroadcastNow
{
    public function __construct(public ChatConversation $conversation, public string $reader, public int $lastReadId) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel($this->conversation->channelName()),
            new PrivateChannel('admin'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'chat.read';
    }

    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversation->public_id,
            'reader' => $this->reader,
            'last_read_id' => $this->lastReadId,
            'unread_chats' => ChatConversation::query()->unreadForAdmin()->count(),
        ];
    }
}
