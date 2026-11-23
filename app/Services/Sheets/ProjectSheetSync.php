<?php

namespace App\Services\Sheets;

use App\Jobs\SyncProjectSheet;
use App\Models\ClientProject;

/** Menjadwalkan sinkronisasi spreadsheet project (hanya bila akun Google sudah terhubung). */
class ProjectSheetSync
{
    public function __construct(protected GoogleSheets $google) {}

    public function queue(ClientProject $project): void
    {
        if (! $this->google->connected()) {
            return;
        }

        // Unik per project + jeda singkat: banyak perubahan beruntun = satu kali sinkronisasi.
        SyncProjectSheet::dispatch($project->id)->delay(now()->addSeconds(5));
    }
}
