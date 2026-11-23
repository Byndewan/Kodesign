<?php

namespace App\Http\Controllers\App;

use App\Enums\FileCategory;
use App\Http\Controllers\Controller;
use App\Models\ClientProject;
use App\Models\ProjectFile;
use App\Services\Business\ProjectService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FileController extends Controller
{
    public function __construct(protected ProjectService $projects) {}

    public function store(Request $request, ClientProject $project): RedirectResponse
    {
        $data = $request->validate([
            'files' => ['required', 'array', 'max:10'],
            'files.*' => ['file', 'max:51200', 'mimes:'.implode(',', ProjectService::FILE_MIMES)],
            'category' => ['required', Rule::in(FileCategory::values())],
            'visible_to_client' => ['boolean'],
        ], [], ['files.*' => 'file']);

        foreach ($request->file('files') as $file) {
            $this->projects->uploadFile($project, $file, $request->user(), FileCategory::from($data['category']), (bool) ($data['visible_to_client'] ?? true));
        }

        return back()->with('status', count($request->file('files')).' file diunggah.');
    }

    public function update(Request $request, ProjectFile $file): RedirectResponse
    {
        $data = $request->validate([
            'visible_to_client' => ['sometimes', 'boolean'],
            'category' => ['sometimes', Rule::in(FileCategory::values())],
        ]);

        $file->update($data);
        $this->projects->touched($file->project, 'files');

        return back();
    }

    public function destroy(ProjectFile $file): RedirectResponse
    {
        $this->projects->deleteFile($file);

        return back()->with('status', 'File dihapus.');
    }
}
