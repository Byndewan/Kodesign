<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Forms\FounderForm;
use App\Http\Controllers\Admin\Concerns\RendersCmsForms;
use App\Http\Controllers\Admin\Concerns\ReordersRecords;
use App\Http\Controllers\Controller;
use App\Models\Founder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FounderController extends Controller
{
    use RendersCmsForms, ReordersRecords;

    public function index(): Response
    {
        return Inertia::render('Cms/Founders/Index', [
            'founders' => Founder::query()->ordered()->get()->map(fn (Founder $f) => [
                'id' => $f->id,
                'name' => $f->name,
                'role' => $f->role,
                'photo' => upload_url($f->photo),
                'is_visible' => (bool) $f->is_visible,
            ])->all(),
        ]);
    }

    public function create(): Response
    {
        return $this->cmsForm('founders', 'Founder baru', null, FounderForm::main(), FounderForm::sidebar(), [
            'index' => route('admin.founders.index'),
            'store' => route('admin.founders.store'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateFounder($request);
        $data['sort_order'] = (int) Founder::query()->max('sort_order') + 1;

        $founder = Founder::query()->create($data);

        return redirect()->route('admin.founders.edit', $founder)->with('status', 'Founder dibuat.');
    }

    public function edit(Founder $founder): Response
    {
        return $this->cmsForm('founders', 'Edit founder', $founder, FounderForm::main(), FounderForm::sidebar(), [
            'index' => route('admin.founders.index'),
            'update' => route('admin.founders.update', $founder),
            'destroy' => route('admin.founders.destroy', $founder),
        ]);
    }

    public function update(Request $request, Founder $founder): RedirectResponse
    {
        $founder->update($this->validateFounder($request));

        return redirect()->route('admin.founders.edit', $founder)->with('status', 'Founder disimpan.');
    }

    public function destroy(Founder $founder): RedirectResponse
    {
        $founder->delete();

        return redirect()->route('admin.founders.index')->with('status', 'Founder dihapus.');
    }

    public function reorder(Request $request): JsonResponse
    {
        return $this->applyOrder($request, Founder::query());
    }

    protected function validateFounder(Request $request): array
    {
        $data = $this->validateFields($request, FounderForm::all());
        $data['socials'] = array_filter((array) $data['socials'], fn ($v) => is_string($v) && $v !== '');

        return $data;
    }
}
