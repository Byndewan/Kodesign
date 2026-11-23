<?php

namespace App\Http\Controllers\App;

use App\Enums\RequestPriority;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Http\Controllers\Controller;
use App\Models\ClientProject;
use App\Models\ProjectRequest;
use App\Services\Business\ProjectService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RequestController extends Controller
{
    public function __construct(protected ProjectService $projects) {}

    /** Tim mencatat permintaan atas nama klien (mis. dari rapat/WA). */
    public function store(Request $request, ClientProject $project): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:10000'],
            'type' => ['required', Rule::in(RequestType::values())],
            'priority' => ['required', Rule::in(RequestPriority::values())],
            'files' => ['array', 'max:5'],
            'files.*' => ['file', 'max:20480', 'mimes:'.implode(',', ProjectService::FILE_MIMES)],
        ], [], ['title' => 'judul', 'files.*' => 'lampiran']);

        $this->projects->createRequest($project, $request->user(), $data, $request->file('files', []));

        return back()->with('status', 'Permintaan dicatat.');
    }

    public function status(Request $request, ProjectRequest $projectRequest): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', Rule::in(RequestStatus::values())]])['status'];

        $this->projects->setRequestStatus($projectRequest, $status);

        return back()->with('status', 'Status permintaan diperbarui & klien diberi tahu.');
    }

    public function comment(Request $request, ProjectRequest $projectRequest): RedirectResponse
    {
        $body = $request->validate(['body' => ['required', 'string', 'max:5000']], [], ['body' => 'balasan'])['body'];

        $this->projects->comment($projectRequest, $request->user(), $body);

        return back()->with('status', 'Balasan terkirim ke klien.');
    }
}
