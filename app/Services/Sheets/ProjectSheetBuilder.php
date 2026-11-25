<?php

namespace App\Services\Sheets;

use App\Models\Activity;
use App\Models\ClientProject;
use App\Models\ProjectMilestone;
use App\Models\ProjectRequest;
use App\Models\ProjectTask;
use App\Models\ProjectUpdate;

/**
 * Menyusun isi spreadsheet project (bahasa mengikuti klien).
 * Hanya data yang memang boleh dilihat klien (tanpa nilai kontrak / catatan internal).
 */
class ProjectSheetBuilder
{
    /** @return array<string, string> kunci tab → judul tab */
    public function tabs(string $locale): array
    {
        return $locale === 'en'
            ? ['summary' => 'Summary', 'progress' => 'Progress', 'requests' => 'Requests', 'updates' => 'Updates', 'history' => 'History']
            : ['summary' => 'Ringkasan', 'progress' => 'Progress', 'requests' => 'Permintaan', 'updates' => 'Kabar', 'history' => 'Riwayat'];
    }

    /** @return array<string, list<list<scalar|null>>> judul tab → baris */
    public function build(ClientProject $project): array
    {
        $project->loadMissing(['client', 'milestones', 'manager']);
        $locale = $project->client->preferredLocale();
        $en = $locale === 'en';
        $t = fn (string $key, string $value) => trans("portal.{$key}.{$value}", [], $locale);
        $date = fn ($value) => $value?->format('Y-m-d');
        $dateTime = fn ($value) => $value?->timezone(config('app.timezone'))->format('Y-m-d H:i');
        $tabs = $this->tabs($locale);

        $summary = [
            [$en ? 'Field' : 'Data', $en ? 'Value' : 'Nilai'],
            [$en ? 'Project code' : 'Kode project', $project->code],
            [$en ? 'Project' : 'Project', $project->title],
            [$en ? 'Client' : 'Klien', trim($project->client->name.($project->client->company ? ' — '.$project->client->company : ''))],
            [$en ? 'Service' : 'Layanan', $project->service],
            [$en ? 'Status' : 'Status', $t('status', $project->status->value)],
            [$en ? 'Progress' : 'Progress', $project->progress.'%'],
            [$en ? 'Start date' : 'Tanggal mulai', $date($project->start_date)],
            [$en ? 'Target date' : 'Target selesai', $date($project->due_date)],
            [$en ? 'Completed on' : 'Selesai pada', $date($project->finished_at)],
            [$en ? 'Project manager' : 'Penanggung jawab', $project->manager?->name],
            [$en ? 'Client portal' : 'Portal klien', route('portal.projects.show', $project)],
            ['Trello', $project->trello_url],
            [$en ? 'Last updated' : 'Terakhir diperbarui', $dateTime(now())],
        ];

        $progress = [[
            $en ? 'Milestone' : 'Tahapan', $en ? 'Task' : 'Pekerjaan', $en ? 'Weight' : 'Bobot',
            'Status', $en ? 'Target date' : 'Target', $en ? 'Done / approved' : 'Selesai / disetujui',
        ]];

        $tasks = ProjectTask::query()->where('client_project_id', $project->id)->where('visible_to_client', true)
            ->orderBy('sort_order')->orderBy('id')->get()->groupBy('milestone_id');

        foreach ($project->milestones as $milestone) {
            /** @var ProjectMilestone $milestone */
            $progress[] = [$milestone->title, '', $milestone->weight, $t('milestone_status', $milestone->status->value), $date($milestone->due_date), $dateTime($milestone->approved_at)];

            foreach ($tasks->get($milestone->id, collect()) as $task) {
                $progress[] = ['', $task->title, '', $t('task_status', $task->status->value), $date($task->due_date), $dateTime($task->done_at)];
            }
        }

        foreach ($tasks->get('', collect())->merge($tasks->get(null, collect())) as $task) {
            $progress[] = ['—', $task->title, '', $t('task_status', $task->status->value), $date($task->due_date), $dateTime($task->done_at)];
        }

        $requests = [[
            '#', $en ? 'Date' : 'Tanggal', $en ? 'Title' : 'Judul', $en ? 'Type' : 'Jenis',
            $en ? 'Priority' : 'Prioritas', 'Status', $en ? 'Resolved' : 'Diselesaikan', $en ? 'Details' : 'Detail',
        ]];

        foreach (ProjectRequest::query()->where('client_project_id', $project->id)->orderBy('number')->get() as $request) {
            $requests[] = [
                $request->number, $dateTime($request->created_at), $request->title, $t('request_type', $request->type->value),
                $t('priority', $request->priority->value), $t('request_status', $request->status->value),
                $dateTime($request->resolved_at), $request->description,
            ];
        }

        $updates = [[$en ? 'Date' : 'Tanggal', $en ? 'Title' : 'Judul', $en ? 'Details' : 'Isi', 'Progress']];

        foreach (ProjectUpdate::query()->where('client_project_id', $project->id)->where('visible_to_client', true)->latest('id')->get() as $update) {
            $updates[] = [$dateTime($update->created_at), $update->title, $update->body, $update->progress.'%'];
        }

        $history = [[$en ? 'Time' : 'Waktu', $en ? 'Event' : 'Kejadian', $en ? 'By' : 'Oleh']];

        $activities = Activity::query()->with('causer')->where('client_project_id', $project->id)
            ->where('visible_to_client', true)->latest('id')->limit(1000)->get();

        foreach ($activities as $activity) {
            $history[] = [$dateTime($activity->created_at), $this->describe($activity, $locale), $activity->causerName()];
        }

        return [
            $tabs['summary'] => $summary,
            $tabs['progress'] => $progress,
            $tabs['requests'] => $requests,
            $tabs['updates'] => $updates,
            $tabs['history'] => $history,
        ];
    }

    /** Deskripsi aktivitas dalam bahasa klien (fallback ke deskripsi tersimpan). */
    public function describe(Activity $activity, string $locale): string
    {
        $params = (array) $activity->properties;

        // Status disimpan sebagai kunci → diterjemahkan sesuai jenis kejadian.
        if (isset($params['status_key'])) {
            $group = match (true) {
                str_starts_with($activity->event, 'milestone.') => 'milestone_status',
                str_starts_with($activity->event, 'request.') => 'request_status',
                default => 'status',
            };
            $params['status'] = trans("portal.{$group}.{$params['status_key']}", [], $locale);
        }

        unset($params['status_key']);

        // Nama kejadian memakai titik ("invoice.issued"), yang oleh trans() dibaca sebagai tingkat
        // array → teks tidak pernah ditemukan. Ambil daftar kalimatnya utuh lalu pilih per kejadian.
        $lines = trans('portal.activity', [], $locale);
        $line = is_array($lines) ? ($lines[$activity->event] ?? null) : null;

        if (! is_string($line)) {
            return $activity->description;
        }

        // Ganti :param (yang terpanjang dulu agar ":number" tidak terpotong oleh ":n").
        $replace = [];
        foreach ($params as $name => $value) {
            if (is_scalar($value)) {
                $replace[':'.$name] = (string) $value;
            }
        }
        uksort($replace, fn ($a, $b) => strlen($b) <=> strlen($a));

        return strtr($line, $replace);
    }
}
