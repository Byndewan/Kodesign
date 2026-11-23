<?php

namespace App\Events;

use App\Models\ChatConversation;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** Percakapan dibuat / ditutup / dibuka lagi / dihapus. */
class ChatConversationChanged implements ShouldBroadcastNow
{
    public array $summary;

    public string $channel;

    public function __construct(ChatConversation $conversation, public string $action)
    {
        $conversation->loadMissing('latestMessage');
        $this->summary = $conversation->toSummary();
        $this->channel = $conversation->channelName();
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel($this->channel), new PrivateChannel('admin')];
    }

    public function broadcastAs(): string
    {
        return 'chat.status';
    }

    public function broadcastWith(): array
    {
        return [
            'action' => $this->action,
            'conversation' => $this->summary,
            'unread_chats' => ChatConversation::query()->unreadForAdmin()->count(),
        ];
    }
}
