<?php

namespace App\Console\Commands;

use App\Models\ErrorGroup;
use App\Models\ErrorReport;
use App\Models\MailLog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Hapus catatan error & riwayat email yang lebih lama dari batas simpan (default 90 hari). */
#[Signature('codevas:prune-errors')]
#[Description('Hapus catatan error yang sudah melewati batas simpan')]
class PruneErrors extends Command
{
    public function handle(): int
    {
        $cutoff = now()->subDays(max(1, (int) config('codevas.errors.retention_days', 90)));

        $reports = ErrorReport::query()->where('created_at', '<', $cutoff)->delete();
        // Jenis error yang tidak muncul lagi sejak batas simpan ikut dihapus.
        $groups = ErrorGroup::query()->where('last_seen_at', '<', $cutoff)->delete();

        // Riwayat email yang dirujuk kiriman ulang tetap aman (resent_from_id → null).
        $mails = MailLog::query()->where('created_at', '<', $cutoff)->delete();

        $this->info("Dihapus: {$reports} kejadian, {$groups} jenis error, {$mails} riwayat email.");

        return self::SUCCESS;
    }
}
