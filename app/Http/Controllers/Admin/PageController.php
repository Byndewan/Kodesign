<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Forms\PageForm;
use App\Http\Controllers\Admin\Concerns\HandlesFieldForms;
use App\Http\Controllers\Controller;
use App\Http\Controllers\PageController as PublicPageController;
use App\Models\Page;
use App\Models\Section;
use App\Sections\SectionRegistry;
use App\Support\Fields\Field;
use App\Support\Locales;
use App\Support\Localization;
use App\Support\Slug;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

class PageController extends Controller
{
    use HandlesFieldForms;

    public function index(): Response
    {
        return Inertia::render('Cms/Pages/Index', [
            'pages' => Page::query()->withCount('sections')->orderByDesc('is_home')->orderBy('id')->get()->map(fn (Page $page) => [
                'id' => $page->id,
                'title' => $page->title,
                'slug' => $page->slug,
                'is_home' => (bool) $page->is_home,
                'published' => $page->isPublished(),
                'sections_count' => $page->sections_count,
                'url' => $page->url(),
                'updated_at' => $page->updated_at?->toIso8601String(),
            ])->all(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Cms/Pages/Create', [
            'fields' => Field::schemaFor(PageForm::fields()),
            'seoFields' => Field::schemaFor(PageForm::seoFields()),
            'values' => $this->formValues(null, PageForm::all()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatePage($request);

        $page = DB::transaction(function () use ($data) {
            $page = Page::query()->create($data);

            if ($page->is_home) {
                $page->markAsHome();
            }

            return $page;
        });

        return redirect()->route('admin.pages.edit', $page)->with('status', 'Halaman dibuat. Sekarang tambahkan section.');
    }

    public function edit(Page $page, SectionRegistry $registry): Response
    {
        $page->load('sections');

        return Inertia::render('Cms/Pages/Edit', [
            'page' => [
                'id' => $page->id,
                'title' => $page->title,
                'is_home' => (bool) $page->is_home,
                'published' => $page->isPublished(),
                'url' => $page->url(),
                'preview_url' => route('admin.pages.preview', $page),
            ],
            'fields' => Field::schemaFor(PageForm::fields()),
            'seoFields' => Field::schemaFor(PageForm::seoFields()),
            'values' => $this->formValues($page, PageForm::all()),
            'sections' => $page->sections->map(fn (Section $section) => [
                'id' => $section->id,
                'type' => $section->type,
                'name' => $section->displayName(),
                'type_name' => $section->definition()?->name() ?? $section->type,
                'icon' => $section->definition()?->icon() ?? 'layout',
                'variant' => $section->variant,
                'anchor' => $section->settings['anchor'] ?? null,
                'is_visible' => (bool) $section->is_visible,
                'known' => $section->definition() !== null,
            ])->all(),
            'types' => array_values(array_map(fn ($type) => [
                'key' => $type->key(),
                'name' => $type->name(),
                'description' => $type->description(),
                'icon' => $type->icon(),
                'variants' => count($type->variants()),
            ], $registry->all())),
        ]);
    }

    public function update(Request $request, Page $page): RedirectResponse
    {
        $data = $this->validatePage($request, $page);

        if ($page->is_home && ! $data['is_home']) {
            throw ValidationException::withMessages([
                'is_home' => 'Halaman ini adalah Home. Jadikan halaman lain sebagai Home terlebih dahulu.',
            ]);
        }

        DB::transaction(function () use ($page, $data) {
            $page->update($data);

            if ($page->is_home) {
                $page->markAsHome();
            }
        });

        $message = 'Halaman disimpan.';

        if ($page->is_home && ! $page->isPublished()) {
            $message .= ' Catatan: Home masih Draft, pengunjung akan melihat halaman "Segera hadir".';
        }

        return redirect()->route('admin.pages.edit', $page)->with('status', $message);
    }

    public function destroy(Page $page): RedirectResponse
    {
        if ($page->is_home) {
            return back()->with('error', 'Halaman Home tidak bisa dihapus. Jadikan halaman lain sebagai Home terlebih dahulu.');
        }

        $page->delete();

        return redirect()->route('admin.pages.index')->with('status', 'Halaman dihapus.');
    }

    public function preview(Request $request, Page $page): View
    {
        Localization::apply(Locales::isSupported($request->query('locale')) ? $request->query('locale') : Locales::default());

        return PublicPageController::renderPage($page, preview: true);
    }

    protected function validatePage(Request $request, ?Page $page = null): array
    {
        $title = Locales::pick($request->input('title'), Locales::default());
        $typedSlug = trim((string) $request->input('slug'));
        $reserved = config('kodesign.reserved_slugs', []);

        if ($typedSlug === '') {
            $request->merge(['slug' => Slug::unique(Page::class, Slug::from($title) ?: 'halaman', $page?->id, $reserved)]);
        }

        $data = $this->validateFields($request, PageForm::all(), [
            'slug' => [
                'required', 'string', 'max:120', 'regex:'.Slug::PATTERN,
                Rule::notIn($reserved),
                Rule::unique('pages', 'slug')->ignore($page?->id),
            ],
            'status' => ['required', Rule::in([Page::STATUS_DRAFT, Page::STATUS_PUBLISHED])],
        ], messages: ['slug.not_in' => __('validation.custom.reserved_slug')]);

        $data['slug'] = (string) $request->input('slug');

        return $data;
    }
}
