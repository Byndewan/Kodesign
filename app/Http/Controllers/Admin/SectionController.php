<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesFieldForms;
use App\Http\Controllers\Admin\Concerns\ReordersRecords;
use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\Section;
use App\Sections\SectionRegistry;
use App\Sections\SectionSettings;
use App\Sections\SectionType;
use App\Support\Fields\Field;
use App\Support\Locales;
use App\Support\Localization;
use App\Support\Seo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

class SectionController extends Controller
{
    use HandlesFieldForms, ReordersRecords;

    public function store(Request $request, Page $page, SectionRegistry $registry): RedirectResponse
    {
        $type = $request->validate([
            'type' => ['required', 'string', Rule::in($registry->keys())],
        ])['type'];

        $definition = $registry->get($type);
        $settings = $definition->initialSettings();
        $settings['anchor'] = $this->uniqueAnchor($page, $settings['anchor'] ?? null);

        $section = $page->sections()->create([
            'type' => $type,
            'variant' => 'default',
            'content' => $definition->initialContent(),
            'settings' => $settings,
            // Query tanpa ORDER BY (relasi sections() punya orderBy) agar aman di MySQL/PostgreSQL.
            'sort_order' => (int) Section::query()->where('page_id', $page->id)->max('sort_order') + 1,
            'is_visible' => true,
        ]);
        $page->touch();

        return redirect()->route('admin.sections.edit', $section)->with('status', "Section {$definition->name()} ditambahkan.");
    }

    public function edit(Section $section): Response
    {
        $definition = $this->definitionOrFail($section);
        $section->load('page');

        return Inertia::render('Cms/Sections/Edit', [
            'section' => [
                'id' => $section->id,
                'type' => $section->type,
                'type_name' => $definition->name(),
                'icon' => $definition->icon(),
                'name' => $section->displayName(),
                'label' => $section->label,
                'variant' => $section->variant,
                'is_visible' => (bool) $section->is_visible,
                'preview_url' => route('admin.sections.preview', $section),
            ],
            'page' => ['id' => $section->page->id, 'title' => $section->page->title, 'url' => $section->page->url()],
            'variants' => collect($definition->variants())->map(fn ($label, $key) => ['value' => $key, 'label' => $label])->values()->all(),
            'fields' => Field::schemaFor($definition->fields()),
            'settingFields' => Field::schemaFor(SectionSettings::fields()),
            'content' => (object) $section->rawContent(),
            'styleValues' => (object) $section->rawSettings(),
        ]);
    }

    public function update(Request $request, Section $section): RedirectResponse
    {
        $definition = $this->definitionOrFail($section);
        $section->load('page');

        $request->validate(
            array_merge(
                [
                    'variant' => ['required', 'string', Rule::in(array_keys($definition->variants()))],
                    'label' => ['nullable', 'string', 'max:120'],
                    'is_visible' => ['nullable', 'boolean'],
                ],
                Field::rulesFor($definition->fields(), 'content'),
                Field::rulesFor(SectionSettings::fields(), 'settings'),
            ),
            [],
            $this->fieldAttributes($definition->fields(), 'content') + $this->fieldAttributes(SectionSettings::fields(), 'settings'),
        );

        $settings = SectionSettings::normalize((array) $request->input('settings', []));
        $settings['anchor'] = $this->uniqueAnchor($section->page, $settings['anchor'], $section->id);

        $section->update([
            'variant' => $request->input('variant'),
            'label' => $request->input('label') ?: null,
            'is_visible' => $request->boolean('is_visible'),
            'content' => Field::normalizeAll($definition->fields(), (array) $request->input('content', [])),
            'settings' => $settings,
        ]);
        $section->page->touch();

        if ($request->input('redirect') === 'page') {
            return redirect()->route('admin.pages.edit', $section->page)->with('status', 'Section disimpan.');
        }

        return redirect()->route('admin.sections.edit', $section)->with('status', 'Section disimpan.');
    }

    public function destroy(Section $section): RedirectResponse
    {
        $page = $section->page;
        $name = $section->displayName();
        $section->delete();
        $page?->touch();

        return redirect()->route('admin.pages.edit', $page)->with('status', "Section {$name} dihapus.");
    }

    public function duplicate(Section $section): RedirectResponse
    {
        $copy = DB::transaction(function () use ($section) {
            Section::query()
                ->where('page_id', $section->page_id)
                ->where('sort_order', '>', $section->sort_order)
                ->increment('sort_order');

            $copy = $section->replicate();
            $copy->sort_order = $section->sort_order + 1;
            $copy->label = mb_substr($section->displayName().' (salinan)', 0, 120);
            $settings = $copy->settings ?? [];
            $settings['anchor'] = null; // anchor harus unik per halaman
            $copy->settings = $settings;
            $copy->save();
            Page::query()->whereKey($section->page_id)->update(['updated_at' => now()]);

            return $copy;
        });

        return redirect()->route('admin.sections.edit', $copy)->with('status', 'Section diduplikasi.');
    }

    public function toggle(Request $request, Section $section): RedirectResponse|JsonResponse
    {
        $section->update(['is_visible' => ! $section->is_visible]);
        Page::query()->whereKey($section->page_id)->update(['updated_at' => now()]);

        $message = $section->is_visible ? 'Section ditampilkan.' : 'Section disembunyikan.';

        if ($request->expectsJson()) {
            return response()->json(['visible' => $section->is_visible, 'message' => $message]);
        }

        return back()->with('status', $message);
    }

    public function reorder(Request $request, Page $page): JsonResponse
    {
        $response = $this->applyOrder($request, Section::query()->where('page_id', $page->id));

        if ($response->isSuccessful()) {
            $page->touch();
        }

        return $response;
    }

    /** Preview satu section. GET = versi tersimpan, POST = isi form yang belum disimpan. */
    public function preview(Request $request, Section $section): View
    {
        $definition = $this->definitionOrFail($section);
        $section->load('page');

        $locale = (string) $request->input('preview_locale', $request->query('locale', Locales::default()));
        Localization::apply(Locales::isSupported($locale) ? $locale : Locales::default());

        $preview = $section;

        if (! $request->isMethod('get')) {
            $preview = $section->replicate();
            $preview->id = $section->id;
            $preview->setRelation('page', $section->page);
            $preview->variant = $definition->hasVariant((string) $request->input('variant')) ? $request->input('variant') : 'default';
            $preview->content = Field::normalizeAll($definition->fields(), (array) $request->input('content', []));
            $preview->settings = SectionSettings::normalize((array) $request->input('settings', []));
        }

        return view('admin.sections.preview', [
            'section' => $preview,
            'seo' => Seo::make('Preview', noindex: true),
        ]);
    }

    protected function definitionOrFail(Section $section): SectionType
    {
        $definition = $section->definition();

        abort_unless($definition, 404, "Tipe section [{$section->type}] tidak terdaftar.");

        return $definition;
    }

    /** Pastikan anchor unik dalam satu halaman (tambah -2, -3, …). */
    protected function uniqueAnchor(Page $page, ?string $anchor, ?int $ignoreId = null): ?string
    {
        if (! filled($anchor)) {
            return null;
        }

        $taken = $page->sections()
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->get(['id', 'settings'])
            ->map(fn (Section $s) => $s->settings['anchor'] ?? null)
            ->filter()
            ->all();

        $candidate = $anchor;
        $i = 2;

        while (in_array($candidate, $taken, true)) {
            $candidate = "{$anchor}-{$i}";
            $i++;
        }

        return $candidate;
    }
}
