<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesFieldForms;
use App\Http\Controllers\Controller;
use App\Services\Settings;
use App\Services\SettingsSchema;
use App\Support\Fields\Field;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SettingController extends Controller
{
    use HandlesFieldForms;

    public function edit(Settings $settings, string $group = 'general'): Response
    {
        abort_unless(SettingsSchema::has($group), 404);

        return Inertia::render('Cms/Settings', [
            'group' => $group,
            'groups' => collect(SettingsSchema::groups())->map(fn ($g, $key) => [
                'key' => $key, 'label' => $g['label'], 'icon' => $g['icon'] ?? 'settings', 'description' => $g['description'] ?? null,
            ])->values()->all(),
            'fields' => Field::schemaFor(SettingsSchema::fields($group)),
            'values' => (object) $settings->raw($group),
        ]);
    }

    public function update(Request $request, Settings $settings, string $group): RedirectResponse
    {
        abort_unless(SettingsSchema::has($group), 404);

        $data = $this->validateFields($request, SettingsSchema::fields($group), prefix: 'values');
        $settings->put($group, $data);

        return redirect()->route('admin.settings.edit', $group)->with('status', 'Pengaturan disimpan.');
    }
}
