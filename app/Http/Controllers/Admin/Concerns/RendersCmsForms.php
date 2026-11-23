<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Support\Fields\Field;
use Illuminate\Database\Eloquent\Model;
use Inertia\Inertia;
use Inertia\Response;

/** Halaman form CMS generik (Vue) dari skema Field — dipakai project, testimoni, founder. */
trait RendersCmsForms
{
    use HandlesFieldForms;

    /**
     * @param  list<Field>  $main
     * @param  list<Field>  $sidebar
     * @param  array{index: string, store: string, update?: string, destroy?: string, view?: string|null}  $routes
     */
    protected function cmsForm(string $resource, string $title, ?Model $model, array $main, array $sidebar, array $routes): Response
    {
        return Inertia::render('Cms/Resource/Form', [
            'resource' => $resource,
            'title' => $title,
            'recordId' => $model?->getKey(),
            'main' => Field::schemaFor($main),
            'sidebar' => Field::schemaFor($sidebar),
            'values' => $this->formValues($model, [...$main, ...$sidebar]),
            'routes' => $routes,
        ]);
    }
}
