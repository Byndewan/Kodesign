<?php

use Illuminate\Support\Facades\Schedule;

// Bersihkan file upload yang sudah tidak dipakai (butuh cron `schedule:run` di server).
Schedule::command('kodesign:prune-uploads')->weekly()->sundays()->at('03:00');

// Penawaran kedaluwarsa + pengingat invoice (email ke klien), setiap pagi.
Schedule::command('kodesign:billing-daily')->dailyAt('08:00')->withoutOverlapping();
