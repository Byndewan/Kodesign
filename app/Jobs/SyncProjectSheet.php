<?php

namespace App\Jobs;

use App\Events\ClientProjectChanged;
use App\Models\ClientProject;
use App\Realtime\Realtime;
use App\Services\Sheets\GoogleSheets;
use App\Services\Sheets\ProjectSheetBuilder;
use App\Services\Sheets\SpreadsheetMissing;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sinkronkan spreadsheet Google satu project (dibuat otomatis bila belum ada).
 * Unik per project sampai mulai diproses → banyak perubahan beruntun = satu sinkronisasi.
 */
class SyncProjectSheet implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public array $backoff = [10, 60];

    public int $uniqueFor = 120;

    public function __construct(public int $projectId) {}

    public function uniqueId(): string
    {
        return 'sheet-'.$this->projectId;
    }

    public function handle(GoogleSheets $google, ProjectSheetBuilder $builder): void
    {
        $project = ClientProject::query()->with('client')->find($this->projectId);

        if (! $project || ! $google->connected()) {
            return;
        }

        try {
            $data = $builder->build($project);
            $tabs = array_keys($data);

            try {
                $this->ensureSpreadsheet($google, $builder, $project, $tabs);
            } catch (SpreadsheetMissing) {
                // Dihapus manual dari Drive → buat baru.
                $project->forceFill(['spreadsheet_id' => null, 'spreadsheet_url' => null])->saveQuietly();
                $this->ensureSpreadsheet($google, $builder, $project, $tabs);
            }

            $google->replaceAll($project->spreadsheet_id, $data);

            $project->forceFill(['sheet_synced_at' => now(), 'sheet_sync_error' => null])->saveQuietly();
        } catch (Throwable $e) {
            $project->forceFill(['sheet_sync_error' => Str::limit($e->getMessage(), 900)])->saveQuietly();

            if ($this->attempts() < $this->tries) {
                throw $e;
            }
        }

        Realtime::dispatch(new ClientProjectChanged($project->id, $project->code, 'sheet'));
    }

    /** @param  list<string>  $tabs */
    protected function ensureSpreadsheet(GoogleSheets $google, ProjectSheetBuilder $builder, ClientProject $project, array $tabs): void
    {
        if (! $project->spreadsheet_id) {
            $sheet = $google->createSpreadsheet("{$project->code} — {$project->title}", $tabs);
            $google->shareByLink($sheet['id']);
            $google->shareWith($sheet['id'], $project->client->email);

            $project->forceFill(['spreadsheet_id' => $sheet['id'], 'spreadsheet_url' => $sheet['url']])->saveQuietly();

            return;
        }

        $missing = array_values(array_diff($tabs, $google->tabs($project->spreadsheet_id)));
        $google->addTabs($project->spreadsheet_id, $missing);
    }
}
