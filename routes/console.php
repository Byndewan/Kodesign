<?php

use App\Jobs\QueueHeartbeat;
use App\Support\Errors\ComponentWatch;
use App\Support\Errors\SystemHealth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

// Bersihkan file upload yang sudah tidak dipakai (butuh cron `schedule:run` di server).
Schedule::command('codevas:prune-uploads')->weekly()->sundays()->at('03:00');

// Penawaran kedaluwarsa + pengingat invoice (email ke klien), setiap pagi.
Schedule::command('codevas:billing-daily')->dailyAt('08:00')->withoutOverlapping();

// Mode Developer: catatan error & job gagal disimpan 90 hari.
Schedule::command('codevas:prune-errors')->dailyAt('03:30');
Schedule::command('queue:prune-failed', ['--hours' => 24 * (int) config('codevas.errors.retention_days', 90)])->dailyAt('03:40');

// Tanda hidup untuk monitoring: cron berjalan & queue worker memproses job.
Schedule::call(fn () => Cache::put(SystemHealth::HEARTBEAT_SCHEDULER, now()->toIso8601String(), now()->addDays(2)))
    ->everyMinute()->name('heartbeat-scheduler');
Schedule::job(new QueueHeartbeat)->everyFiveMinutes()->name('heartbeat-queue');
// Peringatan bila worker / Reverb mati > 15 menit (cron yang mati dicek dari request web).
Schedule::call(fn () => ComponentWatch::enabled() && ComponentWatch::run())->everyFiveMinutes()->name('component-watch');
