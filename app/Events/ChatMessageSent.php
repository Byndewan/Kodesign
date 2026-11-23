<?php

namespace App\Events;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** Pesan chat baru — ke pengunjung (channel percakapan) dan ke semua admin. */
class ChatMessageSent implements ShouldBroadcastNow
{
    public function __construct(public ChatMessage $message, public ChatConversation $conversation) {}

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel($this->conversation->channelName()),
            new PrivateChannel('admin'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'chat.message';
    }

    public function broadcastWith(): array
    {
        $this->conversation->setRelation('latestMessage', $this->message);

        return [
            'conversation' => $this->conversation->toSummary(),
            'message' => $this->message->toPayload(),
            'unread_chats' => ChatConversation::query()->unreadForAdmin()->count(),
        ];
    }
}
