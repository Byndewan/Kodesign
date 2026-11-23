<?php

namespace App\Http\Controllers\App;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Models\ClientProject;
use App\Models\ProjectTask;
use App\Services\Business\ProjectService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    public function __construct(protected ProjectService $projects) {}

    public function store(Request $request, ClientProject $project): RedirectResponse
    {
        $this->projects->addTask($project, $this->validated($request, $project));

        return back();
    }

    public function update(Request $request, ProjectTask $task): RedirectResponse
    {
        $this->projects->updateTask($task, $this->validated($request, $task->project, partial: true));

        return back();
    }

    public function destroy(ProjectTask $task): RedirectResponse
    {
        $this->projects->deleteTask($task);

        return back()->with('status', 'Pekerjaan dihapus.');
    }

    protected function validated(Request $request, ClientProject $project, bool $partial = false): array
    {
        return $request->validate([
            'title' => [$partial ? 'sometimes' : 'required', 'string', 'max:200'],
            'milestone_id' => ['nullable', Rule::exists('project_milestones', 'id')->where('client_project_id', $project->id)],
            'assignee_id' => ['nullable', Rule::exists('users', 'id')],
            'due_date' => ['nullable', 'date'],
            'visible_to_client' => ['sometimes', 'boolean'],
            'status' => ['sometimes', Rule::in(TaskStatus::values())],
        ], [], ['title' => 'nama pekerjaan']);
    }
}
