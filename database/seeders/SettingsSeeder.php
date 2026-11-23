<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Services\Settings;
use App\Services\SettingsSchema;
use App\Support\Fields\Field;
use Illuminate\Database\Seeder;

class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (SettingsSchema::defaults() as $group => $values) {
            // Jangan timpa pengaturan yang sudah diubah dari admin.
            if (Setting::query()->where('key', $group)->exists()) {
                continue;
            }

            Setting::query()->create([
                'key' => $group,
                'value' => Field::normalizeAll(SettingsSchema::fields($group), $values),
            ]);
        }

        app(Settings::class)->flush();
    }
}
