<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Support\Seo;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PageController extends Controller
{
    public function home(): View
    {
        $page = Page::query()->published()->where('is_home', true)->first();

        if (! $page) {
            return view('pages.empty', ['seo' => Seo::make()]);
        }

        return static::renderPage($page);
    }

    public function show(string $slug): View|RedirectResponse
    {
        $page = Page::query()->published()->where('slug', $slug)->firstOrFail();

        if ($page->is_home) {
            return redirect()->route('home', status: 301);
        }

        return static::renderPage($page);
    }

    public static function renderPage(Page $page, bool $preview = false): View
    {
        $page->load('visibleSections');

        $title = $page->is_home ? ($page->meta_title ?: null) : ($page->meta_title ?: $page->title);

        return view('pages.show', [
            'page' => $page,
            'sections' => $page->visibleSections,
            'preview' => $preview,
            'seo' => Seo::make($title, $page->meta_description ?: null, $page->og_image, noindex: $preview),
        ]);
    }
}
