<?php

namespace App\Services\Business;

use App\Enums\ClientProjectStatus;
use App\Enums\FileCategory;
use App\Enums\MilestoneStatus;
use App\Enums\RequestStatus;
use App\Enums\TaskStatus;
use App\Events\AdminDataChanged;
use App\Events\ClientProjectChanged;
use App\Exceptions\ActionNotAllowed;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\Lead;
use App\Models\ProjectFile;
use App\Models\ProjectMilestone;
use App\Models\ProjectRequest;
use App\Models\ProjectRequestComment;
use App\Models\ProjectTask;
use App\Models\ProjectUpdate;
use App\Models\User;
use App\Realtime\Realtime;
use App\Services\Sheets\ProjectSheetSync;
use App\Support\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Semua perubahan project klien lewat sini, sehingga setiap aksi otomatis:
 * tercatat di riwayat, menghitung ulang progress, realtime ke portal & back-office,
 * mengirim email yang relevan, dan menyinkronkan spreadsheet.
 */
class ProjectService
{
    public const FILE_MIMES = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt', 'zip'];

    /** Label kolom untuk riwayat (internal, Bahasa Indonesia). */
    private const FIELD_LABELS = [
        'title' => 'judul', 'service' => 'layanan', 'description' => 'deskripsi', 'status' => 'status',
        'contract_value' => 'nilai kontrak', 'start_date' => 'tanggal mulai', 'due_date' => 'target selesai',
        'trello_url' => 'link Trello', 'manager_id' => 'PM', 'progress' => 'progress', 'progress_mode' => 'cara hitung progress',
        'finished_at' => 'tanggal selesai',
    ];

    public const DEFAULT_MILESTONES = [
        ['Discovery & brief', 1],
        ['Desain UI/UX', 2],
        ['Development', 4],
        ['Testing & revisi', 2],
        ['Launch & serah terima', 1],
    ];

    public function __construct(protected Notifier $notifier) {}

    // ================================================================ project

    public function create(Client $client, array $data, ?Lead $lead = null, bool $withTemplate = false): ClientProject
    {
        $project = DB::transaction(function () use ($client, $data, $withTemplate) {
            $project = ClientProject::query()->create([
                'code' => ClientProject::nextCode(),
                'client_id' => $client->id,
                'status' => ClientProjectStatus::Planning,
                'progress' => 0,
                'progress_mode' => 'auto',
            ] + $this->projectAttributes($data));

            if ($withTemplate) {
                foreach (self::DEFAULT_MILESTONES as $i => [$title, $weight]) {
                    $project->milestones()->create(['title' => $title, 'weight' => $weight, 'sort_order' => $i, 'status' => MilestoneStatus::Pending]);
                }
            }

            ActivityLog::project($project, 'project.created', "Project \"{$project->title}\" dibuat", true, $project, ['project' => $project->title]);

            return $project;
        });

        $this->touched($project, 'created');

        return $project;
    }

    public function update(ClientProject $project, array $data): ClientProject
    {
        $oldStatus = $project->status;
        $project->fill($this->projectAttributes($data));

        if (array_key_exists('status', $data)) {
            $project->status = ClientProjectStatus::from($data['status']);
        }

        if (($data['progress_mode'] ?? null) === 'manual' && isset($data['progress'])) {
            $project->progress = max(0, min(100, (int) $data['progress']));
        }

        $statusChanged = $oldStatus !== $project->status;

        if ($statusChanged && $project->status === ClientProjectStatus::Done) {
            $project->finished_at = now();
            $project->progress = 100;
        } elseif ($statusChanged && $oldStatus === ClientProjectStatus::Done) {
            $project->finished_at = null;
        }

        $dirty = array_keys($project->getDirty());
        $project->save();

        if ($statusChanged) {
            ActivityLog::project($project, 'project.status', "Status: {$oldStatus->label()} → {$project->status->label()}", true, $project, ['status_key' => $project->status->value]);
            $this->notifyStatus($project);

            // Project selesai → minta ulasan klien (untuk testimoni di website).
            if ($project->status === ClientProjectStatus::Done) {
                app(ReviewService::class)->request($project);
            }
        } elseif ($dirty !== []) {
            $fields = array_map(fn (string $field) => self::FIELD_LABELS[$field] ?? str_replace('_', ' ', $field), $dirty);
            ActivityLog::project($project, 'project.updated', 'Detail project diperbarui: '.implode(', ', array_unique($fields)), false, $project);
        }

        $this->touched($project, 'updated');

        return $project;
    }

    protected function projectAttributes(array $data): array
    {
        $map = ['title', 'description', 'service', 'start_date', 'due_date', 'contract_value', 'trello_url', 'manager_id', 'progress_mode'];

        return array_intersect_key($data, array_flip($map));
    }

    protected function notifyStatus(ClientProject $project): void
    {
        $client = $project->client;
        $done = $project->status === ClientProjectStatus::Done;

        $this->notifier->client($client, $done ? 'done' : 'status', [
            'project' => $project->title,
            'status' => $this->notifier->label($client, 'status', $project->status->value),
        ], route('portal.projects.show', $project));
    }

    // ================================================================ update / kabar

    public function postUpdate(ClientProject $project, User $user, array $data): ProjectUpdate
    {
        $project->refreshProgress();

        $update = $project->updates()->create([
            'user_id' => $user->id,
            'title' => $data['title'],
            'body' => $data['body'] ?? null,
            'progress' => $project->progress,
            'visible_to_client' => (bool) ($data['visible_to_client'] ?? true),
        ]);

        ActivityLog::project($project, 'update.posted', "Kabar baru: {$update->title}", $update->visible_to_client, $update, ['title' => $update->title]);

        if ($update->visible_to_client && ($data['notify'] ?? true)) {
            $this->notifier->client($project->client, 'update', [
                'project' => $project->title,
                'title' => $update->title,
                'progress' => $project->progress,
            ], route('portal.projects.show', $project), trim($update->title."\n\n".$update->body));

            $update->forceFill(['emailed_at' => now()])->save();
        }

        $this->touched($project, 'update', "Kabar baru: {$update->title}");

        return $update;
    }

    // ================================================================ milestone

    public function addMilestone(ClientProject $project, array $data): ProjectMilestone
    {
        $milestone = $project->milestones()->create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'weight' => max(1, (int) ($data['weight'] ?? 1)),
            'due_date' => $data['due_date'] ?? null,
            'status' => MilestoneStatus::Pending,
            'sort_order' => (int) ProjectMilestone::query()->where('client_project_id', $project->id)->max('sort_order') + 1,
        ]);

        ActivityLog::project($project, 'milestone.created', "Tahapan \"{$milestone->title}\" ditambahkan", true, $milestone, ['title' => $milestone->title]);
        $this->touched($project, 'milestones');

        return $milestone;
    }

    public function updateMilestone(ProjectMilestone $milestone, array $data): ProjectMilestone
    {
        $project = $milestone->project;
        $old = $milestone->status;

        $milestone->fill(array_intersect_key($data, array_flip(['title', 'description', 'weight', 'due_date'])));

        if (isset($data['status'])) {
            $milestone->status = MilestoneStatus::from($data['status']);
            $milestone->approved_at = $milestone->status === MilestoneStatus::Approved ? ($milestone->approved_at ?? now()) : null;
        }

        $milestone->save();

        if ($old !== $milestone->status) {
            ActivityLog::project($project, 'milestone.status', "Tahapan \"{$milestone->title}\": {$milestone->status->label()}", true, $milestone, [
                'title' => $milestone->title,
                'status_key' => $milestone->status->value,
            ]);

            if ($milestone->status === MilestoneStatus::Review) {
                $this->notifier->client($project->client, 'milestone_review', [
                    'project' => $project->title,
                    'title' => $milestone->title,
                ], route('portal.projects.show', ['project' => $project, 'tab' => 'milestones']));
            }
        }

        $this->touched($project, 'milestones');

        return $milestone;
    }

    /** Klien menyetujui tahapan yang sedang menunggu persetujuan. */
    public function approveMilestone(ProjectMilestone $milestone, Client $client): void
    {
        $project = $milestone->project;

        // Dikunci: dua klik / dua tab tidak bisa menyetujui dua kali. Status bisa sudah berubah
        // sejak halaman dibuka (tim mengubahnya) → pesan jelas, bukan halaman error.
        DB::transaction(function () use ($milestone) {
            $current = ProjectMilestone::query()->whereKey($milestone->id)->lockForUpdate()->value('status');
            if ($current !== MilestoneStatus::Review) { // value() mengembalikan enum (ikut cast model)
                throw new ActionNotAllowed(__('portal.project.not_awaiting'));
            }

            $milestone->update(['status' => MilestoneStatus::Approved, 'approved_at' => now()]);
        });

        ActivityLog::project($project, 'milestone.approved', "Tahapan \"{$milestone->title}\" disetujui klien", true, $milestone, ['title' => $milestone->title]);

        $this->notifier->team($project, "Tahapan disetujui: {$milestone->title}", "{$client->name} menyetujui tahapan \"{$milestone->title}\" di project {$project->title} ({$project->code}).", route('app.projects.show', $project));
        $this->touched($project, 'milestones', "{$client->name} menyetujui \"{$milestone->title}\"", true);
    }

    public function deleteMilestone(ProjectMilestone $milestone): void
    {
        $project = $milestone->project;
        $milestone->delete();
        $this->touched($project, 'milestones');
    }

    // ================================================================ task

    public function addTask(ClientProject $project, array $data): ProjectTask
    {
        $task = $project->tasks()->create([
            'title' => $data['title'],
            'milestone_id' => $data['milestone_id'] ?? null,
            'assignee_id' => $data['assignee_id'] ?? null,
            'due_date' => $data['due_date'] ?? null,
            'visible_to_client' => (bool) ($data['visible_to_client'] ?? true),
            'status' => TaskStatus::Todo,
            'sort_order' => (int) ProjectTask::query()->where('client_project_id', $project->id)->max('sort_order') + 1,
        ]);

        $this->touched($project, 'tasks');

        return $task;
    }

    public function updateTask(ProjectTask $task, array $data): ProjectTask
    {
        $project = $task->project;
        $old = $task->status;

        $task->fill(array_intersect_key($data, array_flip(['title', 'milestone_id', 'assignee_id', 'due_date', 'visible_to_client'])));

        if (isset($data['status'])) {
            $task->status = TaskStatus::from($data['status']);
            $task->done_at = $task->status === TaskStatus::Done ? ($task->done_at ?? now()) : null;
        }

        $task->save();

        if ($old !== $task->status && $task->status === TaskStatus::Done) {
            ActivityLog::project($project, 'task.done', "Pekerjaan \"{$task->title}\" selesai", $task->visible_to_client, $task, ['title' => $task->title]);
        }

        $this->touched($project, 'tasks');

        return $task;
    }

    public function deleteTask(ProjectTask $task): void
    {
        $project = $task->project;
        $task->delete();
        $this->touched($project, 'tasks');
    }

    // ================================================================ permintaan

    /** @param  list<UploadedFile>  $files */
    public function createRequest(ClientProject $project, Model $author, array $data, array $files = []): ProjectRequest
    {
        $request = DB::transaction(function () use ($project, $author, $data, $files) {
            $request = $project->requests()->create([
                'number' => ProjectRequest::nextNumber($project->id),
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'type' => $data['type'] ?? 'revision',
                'priority' => $data['priority'] ?? 'normal',
                'status' => RequestStatus::Open,
                'author_type' => $author->getMorphClass(),
                'author_id' => $author->getKey(),
            ]);

            foreach ($files as $file) {
                $this->storeFile($project, $file, $author, FileCategory::Attachment, true, $request);
            }

            return $request;
        });

        $byClient = $author instanceof Client;

        ActivityLog::project($project, 'request.created', "Permintaan #{$request->number} \"{$request->title}\" dibuat", true, $request, [
            'number' => $request->number,
            'title' => $request->title,
        ]);

        if ($byClient) {
            $this->notifier->team($project, "Permintaan baru #{$request->number}: {$request->title}", "{$author->name} mengirim permintaan ({$request->type->label()}, prioritas {$request->priority->label()}) di project {$project->title} ({$project->code}).", route('app.projects.show', ['project' => $project, 'tab' => 'requests', 'request' => $request->id]), $request->description);
        }

        $this->touched($project, 'requests', $byClient ? "Permintaan baru dari {$author->name}: {$request->title}" : null, $byClient);

        return $request;
    }

    public function setRequestStatus(ProjectRequest $request, string $status): void
    {
        $project = $request->project;
        $new = RequestStatus::from($status);

        if ($request->status === $new) {
            return;
        }

        $request->update(['status' => $new, 'resolved_at' => $new->isResolved() ? now() : null]);

        ActivityLog::project($project, 'request.status', "Permintaan #{$request->number}: {$new->label()}", true, $request, [
            'number' => $request->number,
            'title' => $request->title,
            'status_key' => $new->value,
        ]);

        $client = $project->client;
        $this->notifier->client($client, 'request_status', [
            'project' => $project->title,
            'number' => $request->number,
            'title' => $request->title,
            'status' => $this->notifier->label($client, 'request_status', $new->value),
        ], route('portal.projects.show', ['project' => $project, 'tab' => 'requests', 'request' => $request->id]));

        $this->touched($project, 'requests');
    }

    public function comment(ProjectRequest $request, Model $author, string $body): ProjectRequestComment
    {
        $project = $request->project;

        $comment = $request->comments()->create([
            'author_type' => $author->getMorphClass(),
            'author_id' => $author->getKey(),
            'body' => trim($body),
        ]);

        ActivityLog::project($project, 'request.comment', "Balasan di permintaan #{$request->number}", true, $request, ['number' => $request->number]);

        $byClient = $author instanceof Client;
        $url = $byClient
            ? route('app.projects.show', ['project' => $project, 'tab' => 'requests', 'request' => $request->id])
            : route('portal.projects.show', ['project' => $project, 'tab' => 'requests', 'request' => $request->id]);

        if ($byClient) {
            $this->notifier->team($project, "Balasan klien di permintaan #{$request->number}", "{$author->name} membalas \"{$request->title}\" ({$project->code}).", $url, $comment->body);
        } else {
            $this->notifier->client($project->client, 'request_comment', [
                'project' => $project->title,
                'number' => $request->number,
                'title' => $request->title,
            ], $url, $comment->body);
        }

        $this->touched($project, 'requests', $byClient ? "{$author->name} membalas permintaan #{$request->number}" : null, $byClient);

        return $comment;
    }

    // ================================================================ file

    public function uploadFile(ClientProject $project, UploadedFile $file, Model $uploader, FileCategory $category, bool $visible = true): ProjectFile
    {
        $stored = $this->storeFile($project, $file, $uploader, $category, $visible);
        $byClient = $uploader instanceof Client;

        if ($stored->visible_to_client) {
            ActivityLog::project($project, 'file.uploaded', "File \"{$stored->name}\" diunggah", true, $stored, ['name' => $stored->name]);
        }

        $this->touched($project, 'files', $byClient ? "{$uploader->name} mengunggah file {$stored->name}" : null, $byClient);

        return $stored;
    }

    public function deleteFile(ProjectFile $file): void
    {
        $project = $file->project;
        Storage::disk(ProjectFile::DISK)->delete($file->path);
        $file->delete();
        $this->touched($project, 'files');
    }

    protected function storeFile(ClientProject $project, UploadedFile $file, Model $uploader, FileCategory $category, bool $visible, ?ProjectRequest $request = null): ProjectFile
    {
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension()) ?: 'bin';
        $path = $file->storeAs('projects/'.$project->code, Str::lower((string) Str::ulid()).'.'.$extension, ProjectFile::DISK);
        $name = preg_replace('/[^\pL\pN\s._()-]/u', '', pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'file';

        return $project->files()->create([
            'project_request_id' => $request?->id,
            'uploader_type' => $uploader->getMorphClass(),
            'uploader_id' => $uploader->getKey(),
            'name' => Str::limit(trim($name), 150, '').'.'.$extension,
            'path' => $path,
            'mime' => $file->getMimeType() ?: 'application/octet-stream',
            'size' => (int) $file->getSize(),
            'category' => $category,
            'visible_to_client' => $visible,
        ]);
    }

    // ================================================================ setelah setiap perubahan

    /**
     * Hitung ulang progress, kirim sinyal realtime (sekali per request per project),
     * dan jadwalkan sinkronisasi spreadsheet.
     */
    public function touched(ClientProject $project, string $what, ?string $message = null, bool $byClient = false): void
    {
        $project->refreshProgress();
        $project->touch();

        Realtime::defer(new ClientProjectChanged($project->id, $project->code, $what, $message, $byClient), 'project-'.$project->id);

        if ($byClient) {
            Realtime::defer(new AdminDataChanged('project', $message));
        }

        app(ProjectSheetSync::class)->queue($project);
    }
}
