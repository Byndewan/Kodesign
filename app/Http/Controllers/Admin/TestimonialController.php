<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Forms\TestimonialForm;
use App\Http\Controllers\Admin\Concerns\RendersCmsForms;
use App\Http\Controllers\Admin\Concerns\ReordersRecords;
use App\Http\Controllers\Controller;
use App\Models\Testimonial;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class TestimonialController extends Controller
{
    use RendersCmsForms, ReordersRecords;

    public function index(): Response
    {
        return Inertia::render('Cms/Testimonials/Index', [
            'testimonials' => Testimonial::query()->with('project')->ordered()->get()->map(fn (Testimonial $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'byline' => $t->byline(),
                'quote' => $t->quote,
                'rating' => $t->rating,
                'avatar' => upload_url($t->avatar),
                'project' => $t->project?->title,
                'is_visible' => $t->is_visible,
                'is_featured' => $t->is_featured,
            ])->all(),
        ]);
    }

    public function create(): Response
    {
        return $this->cmsForm('testimonials', 'Testimoni baru', null, TestimonialForm::main(), TestimonialForm::sidebar(), [
            'index' => route('admin.testimonials.index'),
            'store' => route('admin.testimonials.store'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $testimonial = Testimonial::query()->create($this->validateTestimonial($request));

        return redirect()->route('admin.testimonials.edit', $testimonial)->with('status', 'Testimoni dibuat.');
    }

    public function edit(Testimonial $testimonial): Response
    {
        return $this->cmsForm('testimonials', 'Edit testimoni', $testimonial, TestimonialForm::main(), TestimonialForm::sidebar(), [
            'index' => route('admin.testimonials.index'),
            'update' => route('admin.testimonials.update', $testimonial),
            'destroy' => route('admin.testimonials.destroy', $testimonial),
        ]);
    }

    public function update(Request $request, Testimonial $testimonial): RedirectResponse
    {
        $testimonial->update($this->validateTestimonial($request));

        return redirect()->route('admin.testimonials.edit', $testimonial)->with('status', 'Testimoni disimpan.');
    }

    public function destroy(Testimonial $testimonial): RedirectResponse
    {
        $testimonial->delete();

        return redirect()->route('admin.testimonials.index')->with('status', 'Testimoni dihapus.');
    }

    public function reorder(Request $request): JsonResponse
    {
        return $this->applyOrder($request, Testimonial::query());
    }

    protected function validateTestimonial(Request $request): array
    {
        $data = $this->validateFields($request, TestimonialForm::all());

        $data['rating'] = filled($data['rating']) ? (int) $data['rating'] : null;
        $data['project_id'] = filled($data['project_id']) ? (int) $data['project_id'] : null;

        return $data;
    }
}
