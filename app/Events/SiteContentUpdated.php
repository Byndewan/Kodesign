<?php

namespace App\Events;

use App\Realtime\Realtime;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** Konten situs berubah → halaman pengunjung yang terbuka memperbarui diri. */
class SiteContentUpdated implements ShouldBroadcastNow
{
    public function broadcastOn(): Channel
    {
        return new Channel(Realtime::SITE_CHANNEL);
    }

    public function broadcastAs(): string
    {
        return 'site.updated';
    }

    public function broadcastWith(): array
    {
        return ['at' => now()->getTimestampMs()];
    }
}
