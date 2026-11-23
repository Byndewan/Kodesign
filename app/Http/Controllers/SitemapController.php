<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Project;
use App\Support\Locales;
use Illuminate\Http\Response;

class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        $entries = [];

        $pages = Page::query()->published()->where('show_in_sitemap', true)->orderByDesc('is_home')->get();

        foreach ($pages as $page) {
            $entries[] = [
                'urls' => $this->localized(fn (string $locale) => $page->url($locale)),
                'lastmod' => $page->updated_at,
                'priority' => $page->is_home ? '1.0' : '0.7',
            ];
        }

        $entries[] = [
            'urls' => $this->localized(fn (string $locale) => route('projects.index', ['locale' => $locale])),
            'lastmod' => Project::query()->published()->max('updated_at'),
            'priority' => '0.8',
        ];

        foreach (Project::query()->published()->ordered()->get() as $project) {
            $entries[] = [
                'urls' => $this->localized(fn (string $locale) => $project->url($locale)),
                'lastmod' => $project->updated_at,
                'priority' => '0.6',
            ];
        }

        return response()
            ->view('sitemap', ['entries' => $entries], 200)
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    /** @return array<string, string> */
    protected function localized(callable $url): array
    {
        $urls = [];

        foreach (Locales::codes() as $locale) {
            $urls[$locale] = $url($locale);
        }

        return $urls;
    }
}
