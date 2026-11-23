<?php

namespace App\Http\Controllers\Admin\Concerns;

use App\Models\Concerns\HasTranslations;
use App\Support\Fields\Field;
use App\Support\Locales;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

trait HandlesFieldForms
{
    /**
     * Validasi + normalisasi input berdasarkan schema Field.
     *
     * @param  list<Field>  $fields
     * @param  array<string, mixed>  $extraRules
     * @return array<string, mixed>
     */
    protected function validateFields(Request $request, array $fields, array $extraRules = [], string $prefix = '', array $messages = []): array
    {
        $rules = array_merge(Field::rulesFor($fields, $prefix), $extraRules);

        $request->validate($rules, $messages, $this->fieldAttributes($fields, $prefix));

        $input = $prefix === '' ? $request->all() : (array) $request->input($prefix, []);

        return Field::normalizeAll($fields, $input);
    }

    /**
     * Nama atribut yang ramah untuk pesan error, mis. "title.en" → "Judul (EN)".
     *
     * @param  list<Field>  $fields
     * @return array<string, string>
     */
    protected function fieldAttributes(array $fields, string $prefix = ''): array
    {
        $attributes = [];

        foreach ($fields as $field) {
            $path = $prefix === '' ? $field->name : "{$prefix}.{$field->name}";
            $label = mb_strtolower($field->label);
            $attributes[$path] = $label;

            if ($field->translatable) {
                foreach (Locales::codes() as $code) {
                    $attributes["{$path}.{$code}"] = $label.' ('.strtoupper($code).')';
                }
            }

            foreach ($field->fields as $child) {
                $childLabel = mb_strtolower($child->label);
                $attributes["{$path}.{$child->name}"] = $childLabel;
                $attributes["{$path}.*.{$child->name}"] = $childLabel;

                if ($child->translatable) {
                    foreach (Locales::codes() as $code) {
                        $attributes["{$path}.{$child->name}.{$code}"] = $childLabel.' ('.strtoupper($code).')';
                        $attributes["{$path}.*.{$child->name}.{$code}"] = $childLabel.' ('.strtoupper($code).')';
                    }
                }
            }
        }

        return $attributes;
    }

    /**
     * Nilai model dalam format form (terjemahan mentah, tanggal Y-m-d, enum → value).
     *
     * @param  list<Field>  $fields
     */
    protected function formValues(?Model $model, array $fields): array
    {
        $values = [];

        foreach ($fields as $field) {
            if (! $model) {
                $values[$field->name] = $field->default;

                continue;
            }

            if (in_array(HasTranslations::class, class_uses_recursive($model), true) && $model->isTranslatableAttribute($field->name)) {
                $values[$field->name] = $model->getTranslations($field->name);

                continue;
            }

            $value = $model->getAttribute($field->name);

            $values[$field->name] = match (true) {
                $value instanceof BackedEnum => $value->value,
                $value instanceof DateTimeInterface => $value->format('Y-m-d'),
                default => $value,
            };
        }

        return $values;
    }
}
