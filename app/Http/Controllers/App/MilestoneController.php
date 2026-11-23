<?php

namespace App\Http\Controllers\App;

use App\Enums\MilestoneStatus;
use App\Http\Controllers\Controller;
use App\Models\ClientProject;
use App\Models\ProjectMilestone;
use App\Services\Business\ProjectService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class MilestoneController extends Controller
{
    public function __construct(protected ProjectService $projects) {}

    public function store(Request $request, ClientProject $project): RedirectResponse
    {
        $this->projects->addMilestone($project, $this->validated($request));

        return back()->with('status', 'Tahapan ditambahkan.');
    }

    public function update(Request $request, ProjectMilestone $milestone): RedirectResponse
    {
        $data = $this->validated($request, partial: true);
        $this->projects->updateMilestone($milestone, $data);

        $message = ($data['status'] ?? null) === MilestoneStatus::Review->value
            ? 'Tahapan dikirim ke klien untuk disetujui (email terkirim).'
            : 'Tahapan disimpan.';

        return back()->with('status', $message);
    }

    public function destroy(ProjectMilestone $milestone): RedirectResponse
    {
        $this->projects->deleteMilestone($milestone);

        return back()->with('status', 'Tahapan dihapus. Pekerjaan di dalamnya dipindah ke "Tanpa tahapan".');
    }

    public function reorder(Request $request, ClientProject $project): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer']])['ids'];

        DB::transaction(function () use ($ids, $project) {
            foreach (array_values($ids) as $index => $id) {
                ProjectMilestone::query()->whereKey($id)->where('client_project_id', $project->id)->update(['sort_order' => $index]);
            }
        });

        $this->projects->touched($project, 'milestones');

        return back();
    }

    protected function validated(Request $request, bool $partial = false): array
    {
        $required = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'title' => [$required, 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:3000'],
            'weight' => [$partial ? 'sometimes' : 'nullable', 'integer', 'min:1', 'max:100'],
            'due_date' => ['nullable', 'date'],
            'status' => ['sometimes', Rule::in(MilestoneStatus::values())],
        ], [], ['title' => 'judul tahapan', 'weight' => 'bobot']);
    }
}
