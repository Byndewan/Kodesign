<?php

namespace App\Jobs;

use App\Support\Errors\SystemHealth;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/** Dikirim scheduler tiap 5 menit; bila diproses, Mode Developer tahu queue worker hidup. */
class QueueHeartbeat implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        Cache::put(SystemHealth::HEARTBEAT_QUEUE, now()->toIso8601String(), now()->addDays(2));
    }
}
