<?php

use App\Jobs\QueueHeartbeat;
use App\Support\Audit\AuditIntegrity;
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

// Backup database + file ke Google Drive (akun khusus backup), simpanan 7 harian / 4 mingguan / 6 bulanan.
Schedule::command('codevas:backup')->dailyAt((string) config('codevas.backup.time', '02:00'))->withoutOverlapping(180)->name('backup-daily');
// Tombol "Backup sekarang" di panel dijalankan di sini (proses CLI tanpa batas waktu request).
Schedule::command('codevas:backup --requested')->everyMinute()->withoutOverlapping(180)->name('backup-requested');
// Isi backup terbaru diunduh & dicek setiap minggu.
Schedule::command('codevas:backup-verify')->weekly()->sundays()->at('04:30')->name('backup-verify');

// Audit log: cek seluruh rantai hash setiap hari (founder & developer diberi tahu bila ada data yang diubah di luar aplikasi).
Schedule::call(fn () => AuditIntegrity::check(full: true))->dailyAt('05:00')->name('audit-verify');

// Tempat sampah: hapus permanen yang sudah lebih dari 30 hari.
Schedule::command('codevas:empty-trash')->dailyAt('03:50')->name('empty-trash');
