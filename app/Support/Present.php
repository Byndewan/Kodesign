<?php

namespace App\Support;

use App\Models\Activity;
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
use App\Services\Sheets\ProjectSheetBuilder;

/**
 * Mengubah model menjadi array untuk halaman Inertia.
 * Parameter $forClient = true → hanya data yang boleh dilihat klien, label dalam bahasa klien.
 */
class Present
{
    public static function user(?User $user): ?array
    {
        return $user ? ['id' => $user->id, 'name' => $user->name, 'email' => $user->email] : null;
    }

    public static function lead(Lead $lead): array
    {
        return [
            'id' => $lead->id,
            'name' => $lead->name,
            'email' => $lead->email,
            'phone' => $lead->phone,
            'company' => $lead->company,
            'service' => $lead->service,
            'notes' => $lead->notes,
            'source' => $lead->source->toArray(),
            'stage' => $lead->stage->toArray(),
            'estimated_value' => $lead->estimated_value,
            'owner' => $lead->relationLoaded('owner') ? static::user($lead->owner) : null,
            'owner_id' => $lead->owner_id,
            'next_follow_up_at' => $lead->next_follow_up_at?->toDateString(),
            'lost_reason' => $lead->lost_reason,
            'client_id' => $lead->client_id,
            'project_code' => $lead->relationLoaded('project') ? $lead->project?->code : null,
            'chat_id' => $lead->relationLoaded('conversation') ? $lead->conversation?->public_id : null,
            'created_at' => $lead->created_at?->toIso8601String(),
            'won_at' => $lead->won_at?->toIso8601String(),
        ];
    }

    public static function client(Client $client): array
    {
        return [
            'id' => $client->id,
            'name' => $client->name,
            'company' => $client->company,
            'email' => $client->email,
            'phone' => $client->phone,
            'locale' => $client->locale,
            'address' => $client->address,
            'notes' => $client->notes,
            'activated' => $client->isActivated(),
            'invited_at' => $client->invited_at?->toIso8601String(),
            'last_login_at' => $client->last_login_at?->toIso8601String(),
            'created_at' => $client->created_at?->toIso8601String(),
        ];
    }

    public static function projectSummary(ClientProject $project, bool $forClient = false): array
    {
        $data = [
            'id' => $project->id,
            'code' => $project->code,
            'title' => $project->title,
            'service' => $project->service,
            'status' => static::status($project->status, $forClient ? 'status' : null),
            'progress' => $project->progress,
            'start_date' => $project->start_date?->toDateString(),
            'due_date' => $project->due_date?->toDateString(),
            'finished_at' => $project->finished_at?->toIso8601String(),
            'updated_at' => $project->updated_at?->toIso8601String(),
            'is_overdue' => $project->due_date && $project->status->isActive() && $project->due_date->isPast(),
        ];

        if ($project->relationLoaded('client') && ! $forClient) {
            $data['client'] = ['id' => $project->client->id, 'name' => $project->client->name, 'company' => $project->client->company];
        }

        if (! $forClient) {
            $data['contract_value'] = $project->contract_value;
            $data['manager'] = $project->relationLoaded('manager') ? static::user($project->manager) : null;
        }

        if (isset($project->open_requests_count)) {
            $data['open_requests'] = (int) $project->open_requests_count;
        }

        return $data;
    }

    public static function project(ClientProject $project, bool $forClient = false): array
    {
        return static::projectSummary($project, $forClient) + [
            'description' => $project->description,
            'trello_url' => $project->trello_url,
            'spreadsheet_url' => $project->spreadsheet_url,
            'progress_mode' => $project->progress_mode,
        ] + ($forClient ? [] : [
            'manager_id' => $project->manager_id,
            'client_id' => $project->client_id,
            'sheet_synced_at' => $project->sheet_synced_at?->toIso8601String(),
            'sheet_sync_error' => $project->sheet_sync_error,
            'portfolio_project_id' => $project->portfolio_project_id,
        ]);
    }

    public static function milestone(ProjectMilestone $milestone, bool $forClient = false): array
    {
        $tasks = $milestone->relationLoaded('tasks') ? $milestone->tasks : collect();

        if ($forClient) {
            $tasks = $tasks->where('visible_to_client', true);
        }

        return [
            'id' => $milestone->id,
            'title' => $milestone->title,
            'description' => $milestone->description,
            'weight' => $milestone->weight,
            'status' => static::status($milestone->status, $forClient ? 'milestone_status' : null),
            'due_date' => $milestone->due_date?->toDateString(),
            'approved_at' => $milestone->approved_at?->toIso8601String(),
            'tasks' => $tasks->map(fn (ProjectTask $t) => static::task($t, $forClient))->values()->all(),
        ];
    }

    public static function task(ProjectTask $task, bool $forClient = false): array
    {
        return [
            'id' => $task->id,
            'title' => $task->title,
            'milestone_id' => $task->milestone_id,
            'status' => static::status($task->status, $forClient ? 'task_status' : null),
            'due_date' => $task->due_date?->toDateString(),
            'done_at' => $task->done_at?->toIso8601String(),
        ] + ($forClient ? [] : [
            'assignee_id' => $task->assignee_id,
            'visible_to_client' => $task->visible_to_client,
        ]);
    }

    public static function request(ProjectRequest $request, bool $forClient = false): array
    {
        return [
            'id' => $request->id,
            'number' => $request->number,
            'title' => $request->title,
            'description' => $request->description,
            'type' => static::status($request->type, $forClient ? 'request_type' : null),
            'priority' => static::status($request->priority, $forClient ? 'priority' : null),
            'status' => static::status($request->status, $forClient ? 'request_status' : null),
            'author' => static::author($request->author),
            'created_at' => $request->created_at?->toIso8601String(),
            'resolved_at' => $request->resolved_at?->toIso8601String(),
            'comments' => $request->relationLoaded('comments')
                ? $request->comments->map(fn (ProjectRequestComment $c) => [
                    'id' => $c->id,
                    'body' => $c->body,
                    'author' => static::author($c->author),
                    'created_at' => $c->created_at?->toIso8601String(),
                ])->all()
                : [],
            'files' => $request->relationLoaded('files')
                ? $request->files->map(fn (ProjectFile $f) => static::file($f, $forClient))->all()
                : [],
        ];
    }

    public static function file(ProjectFile $file, bool $forClient = false): array
    {
        return [
            'id' => $file->id,
            'name' => $file->name,
            'mime' => $file->mime,
            'size' => $file->size,
            'is_image' => $file->isImage(),
            'category' => static::status($file->category),
            'url' => $file->url(),
            'uploader' => static::author($file->uploader),
            'created_at' => $file->created_at?->toIso8601String(),
        ] + ($forClient ? [] : ['visible_to_client' => $file->visible_to_client]);
    }

    public static function update(ProjectUpdate $update, bool $forClient = false): array
    {
        return [
            'id' => $update->id,
            'title' => $update->title,
            'body' => $update->body,
            'progress' => $update->progress,
            'author' => $update->relationLoaded('user') ? $update->user?->name : null,
            'emailed' => $update->emailed_at !== null,
            'created_at' => $update->created_at?->toIso8601String(),
        ] + ($forClient ? [] : ['visible_to_client' => $update->visible_to_client]);
    }

    public static function activity(Activity $activity, bool $forClient = false, ?string $locale = null): array
    {
        $data = $activity->toTimeline();

        if ($forClient) {
            $data['description'] = app(ProjectSheetBuilder::class)->describe($activity, $locale ?? app()->getLocale());
        }

        return $data;
    }

    /** Pengirim (klien / tim) untuk komentar, permintaan, file. */
    public static function author($author): array
    {
        return match (true) {
            $author instanceof Client => ['type' => 'client', 'name' => $author->name],
            $author instanceof User => ['type' => 'team', 'name' => $author->name],
            default => ['type' => 'system', 'name' => 'Sistem'],
        };
    }

    /**
     * Enum → {value, label, tone}. Untuk klien, label diambil dari terjemahan portal.
     */
    public static function status($enum, ?string $portalGroup = null): array
    {
        $data = $enum->toArray();

        if ($portalGroup) {
            $data['label'] = __("portal.{$portalGroup}.{$enum->value}");
        }

        return $data;
    }
}
