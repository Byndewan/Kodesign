<?php

namespace App\Support\Fields;

use App\Rules\SafeUrl;
use App\Rules\UploadPath;
use App\Support\HtmlSanitizer;
use App\Support\Icons;
use App\Support\Locales;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Definisi satu field form. Dipakai bersama oleh:
 *  - Admin   : toSchema() → form Vue di /app/cms (resources/js/inertia/components/schema)
 *  - Validasi: rules()
 *  - Simpan  : normalize() → data bersih & aman
 *  - Publik  : resolve()   → nilai sesuai bahasa aktif
 */
class Field
{
    /** Tipe yang bisa diterjemahkan (punya input per bahasa). */
    public const TEXTUAL = ['text', 'textarea', 'richtext'];

    public string $label;

    public bool $translatable = false;

    public bool $required = false;

    public ?string $help = null;

    public ?string $placeholder = null;

    /** @var array<string|int, string> */
    public array $options = [];

    /** @var list<Field> */
    public array $fields = [];

    public mixed $default = null;

    public ?int $min = null;

    public ?int $max = null;

    public ?int $maxItems = null;

    /** Lebar di grid admin: 'full' atau 'half'. */
    public string $width = 'full';

    /** Hanya tampil di admin saat field lain bernilai tertentu: [field, value|list]. */
    public ?array $showWhen = null;

    public int $rows = 3;

    /** Label tombol tambah item untuk repeater. */
    public ?string $addLabel = null;

    public ?string $regex = null;

    final public function __construct(public string $type, public string $name, ?string $label = null)
    {
        $this->label = $label ?? Str::headline($name);
    }

    // ---------------------------------------------------------------- factory

    public static function text(string $name, ?string $label = null): static
    {
        return new static('text', $name, $label);
    }

    public static function textarea(string $name, ?string $label = null): static
    {
        return new static('textarea', $name, $label);
    }

    public static function richtext(string $name, ?string $label = null): static
    {
        return new static('richtext', $name, $label);
    }

    public static function url(string $name, ?string $label = null): static
    {
        return new static('url', $name, $label);
    }

    public static function email(string $name, ?string $label = null): static
    {
        return new static('email', $name, $label);
    }

    public static function number(string $name, ?string $label = null): static
    {
        return new static('number', $name, $label);
    }

    public static function date(string $name, ?string $label = null): static
    {
        return new static('date', $name, $label);
    }

    public static function color(string $name, ?string $label = null): static
    {
        return (new static('color', $name, $label))->default('#2563eb');
    }

    public static function toggle(string $name, ?string $label = null): static
    {
        return (new static('toggle', $name, $label))->default(false);
    }

    public static function select(string $name, array $options, ?string $label = null): static
    {
        $field = new static('select', $name, $label);
        $field->options = $options;
        $field->default = $options === [] ? null : (string) array_key_first($options);

        return $field;
    }

    public static function checkboxes(string $name, array $options, ?string $label = null): static
    {
        $field = new static('checkboxes', $name, $label);
        $field->options = $options;
        $field->default = [];

        return $field;
    }

    public static function icon(string $name = 'icon', ?string $label = 'Ikon'): static
    {
        $field = new static('icon', $name, $label);
        $field->options = Icons::options();
        $field->default = 'sparkles';

        return $field;
    }

    public static function image(string $name, ?string $label = null): static
    {
        return new static('image', $name, $label);
    }

    public static function gallery(string $name, ?string $label = null): static
    {
        return (new static('gallery', $name, $label))->maxItems(24)->default([]);
    }

    /** Daftar tag dipisah koma → disimpan sebagai array. */
    public static function tags(string $name, ?string $label = null): static
    {
        return (new static('tags', $name, $label))->maxItems(20)->default([]);
    }

    /** @param list<Field> $fields */
    public static function repeater(string $name, array $fields, ?string $label = null): static
    {
        $field = new static('repeater', $name, $label);
        $field->fields = $fields;
        $field->default = [];
        $field->maxItems = 12;

        return $field;
    }

    /** @param list<Field> $fields */
    public static function group(string $name, array $fields, ?string $label = null): static
    {
        $field = new static('group', $name, $label);
        $field->fields = $fields;

        return $field;
    }

    /** Tombol/tautan: label (multi-bahasa) + URL. */
    public static function link(string $name, ?string $label = null): static
    {
        return static::group($name, [
            static::text('label', 'Teks tombol')->translatable()->max(60)->half(),
            static::url('url', 'Link')->placeholder('#contact, /projects, https://…')->half(),
        ], $label);
    }

    // ---------------------------------------------------------------- fluent

    public function translatable(bool $value = true): static
    {
        $this->translatable = $value && in_array($this->type, self::TEXTUAL, true);

        return $this;
    }

    public function required(bool $value = true): static
    {
        $this->required = $value;

        return $this;
    }

    public function help(?string $help): static
    {
        $this->help = $help;

        return $this;
    }

    public function placeholder(?string $placeholder): static
    {
        $this->placeholder = $placeholder;

        return $this;
    }

    public function default(mixed $default): static
    {
        $this->default = $default;

        return $this;
    }

    public function min(?int $min): static
    {
        $this->min = $min;

        return $this;
    }

    public function max(?int $max): static
    {
        $this->max = $max;

        return $this;
    }

    public function maxItems(?int $max): static
    {
        $this->maxItems = $max;

        return $this;
    }

    public function half(): static
    {
        $this->width = 'half';

        return $this;
    }

    public function rows(int $rows): static
    {
        $this->rows = $rows;

        return $this;
    }

    public function addLabel(string $label): static
    {
        $this->addLabel = $label;

        return $this;
    }

    public function regex(string $regex): static
    {
        $this->regex = $regex;

        return $this;
    }

    public function showWhen(string $field, mixed $value): static
    {
        $this->showWhen = [$field, (array) $value];

        return $this;
    }

    // ---------------------------------------------------------------- validation

    /**
     * Rules validasi Laravel untuk field ini pada path (dot notation).
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(string $path): array
    {
        if ($this->translatable) {
            $rules = [$path => ['nullable', 'array']];

            foreach (Locales::codes() as $code) {
                $required = $this->required && $code === Locales::default();
                $rules["{$path}.{$code}"] = $this->valueRules($required);
            }

            return $rules;
        }

        return match ($this->type) {
            'repeater' => array_merge(
                [$path => array_values(array_filter(['nullable', 'array', $this->maxItems ? 'max:'.$this->maxItems : null]))],
                ...array_map(fn (Field $f) => $f->rules("{$path}.*.{$f->name}"), $this->fields),
            ),
            'group' => array_merge(
                [$path => ['nullable', 'array']],
                ...array_map(fn (Field $f) => $f->rules("{$path}.{$f->name}"), $this->fields),
            ),
            'checkboxes' => [
                $path => ['nullable', 'array'],
                "{$path}.*" => ['string', Rule::in(array_map('strval', array_keys($this->options)))],
            ],
            'gallery' => [
                $path => ['nullable', 'array', 'max:'.($this->maxItems ?? 24)],
                "{$path}.*" => ['nullable', 'string', new UploadPath],
            ],
            default => [$path => $this->valueRules($this->required)],
        };
    }

    /** @return array<int, mixed> */
    protected function valueRules(bool $required): array
    {
        $base = [$required ? 'required' : 'nullable'];

        $rules = match ($this->type) {
            'text' => ['string', 'max:'.($this->max ?? 255)],
            'textarea' => ['string', 'max:'.($this->max ?? 2000)],
            'richtext' => ['string', 'max:'.($this->max ?? 60000)],
            'url' => ['string', 'max:2048', new SafeUrl],
            'email' => ['string', 'email', 'max:255'],
            'number' => array_values(array_filter([
                'integer',
                $this->min !== null ? 'min:'.$this->min : null,
                $this->max !== null ? 'max:'.$this->max : null,
            ])),
            'date' => ['date'],
            'color' => ['string', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'toggle' => ['boolean'],
            'select', 'icon' => [Rule::in(array_map('strval', array_keys($this->options)))],
            'image' => ['string', new UploadPath],
            'tags' => ['string', 'max:1000'],
            default => [],
        };

        if ($this->regex) {
            $rules[] = 'regex:'.$this->regex;
        }

        return [...$base, ...$rules];
    }

    // ---------------------------------------------------------------- normalize

    /** Ubah input form menjadi data bersih yang siap disimpan. */
    public function normalize(mixed $input): mixed
    {
        if ($this->translatable) {
            if (! is_array($input)) {
                return [];
            }

            return Locales::clean($input, $this->type === 'richtext' ? HtmlSanitizer::clean(...) : null);
        }

        return match ($this->type) {
            'repeater' => $this->normalizeRepeater($input),
            'group' => static::normalizeAll($this->fields, is_array($input) ? $input : []),
            'checkboxes' => array_values(array_intersect(
                array_map('strval', array_keys($this->options)),
                array_map('strval', array_filter((array) $input, 'is_scalar')),
            )),
            'gallery' => array_values(array_filter((array) $input, fn ($v) => is_string($v) && UploadPath::isValid($v))),
            'tags' => $this->normalizeTags($input),
            // Tidak dikirim sama sekali → pakai default (form selalu mengirim "0"/"1").
            'toggle' => $input === null ? (bool) $this->default : filter_var($input, FILTER_VALIDATE_BOOLEAN),
            'number' => is_numeric($input) ? (int) $input : null,
            'select', 'icon' => is_scalar($input) && array_key_exists((string) $input, $this->options)
                ? (string) $input
                : $this->default,
            'richtext' => is_string($input) ? (HtmlSanitizer::clean($input) ?: null) : null,
            'image' => is_string($input) && UploadPath::isValid($input) ? $input : null,
            'color' => is_string($input) && preg_match('/^#[0-9a-fA-F]{6}$/', $input) ? strtolower($input) : $this->default,
            default => is_scalar($input) && trim((string) $input) !== '' ? trim((string) $input) : null,
        };
    }

    protected function normalizeRepeater(mixed $input): array
    {
        $items = array_values(array_filter(is_array($input) ? $input : [], 'is_array'));

        if ($this->maxItems) {
            $items = array_slice($items, 0, $this->maxItems);
        }

        return array_map(fn (array $item) => static::normalizeAll($this->fields, $item), $items);
    }

    protected function normalizeTags(mixed $input): array
    {
        $parts = is_array($input) ? $input : explode(',', (string) $input);
        $tags = [];

        foreach ($parts as $part) {
            if (! is_scalar($part)) {
                continue;
            }

            $tag = Str::limit(trim((string) $part), 40, '');

            if ($tag !== '' && ! in_array(mb_strtolower($tag), array_map('mb_strtolower', $tags), true)) {
                $tags[] = $tag;
            }
        }

        return array_slice($tags, 0, $this->maxItems ?? 20);
    }

    /**
     * @param  list<Field>  $fields
     */
    public static function normalizeAll(array $fields, array $input): array
    {
        $out = [];

        foreach ($fields as $field) {
            $out[$field->name] = $field->normalize($input[$field->name] ?? null);
        }

        return $out;
    }

    /**
     * @param  list<Field>  $fields
     * @return array<string, array<int, mixed>>
     */
    public static function rulesFor(array $fields, string $prefix = ''): array
    {
        $rules = [];

        foreach ($fields as $field) {
            $rules += $field->rules($prefix === '' ? $field->name : "{$prefix}.{$field->name}");
        }

        return $rules;
    }

    // ---------------------------------------------------------------- resolve

    /** Nilai siap tampil untuk bahasa tertentu. */
    public function resolve(mixed $value, string $locale): mixed
    {
        if ($this->translatable) {
            return Locales::pick($value, $locale);
        }

        return match ($this->type) {
            'repeater' => array_values(array_map(
                fn (array $item) => static::resolveAll($this->fields, $item, $locale),
                array_filter(is_array($value) ? $value : [], 'is_array'),
            )),
            'group' => static::resolveAll($this->fields, is_array($value) ? $value : [], $locale),
            'toggle' => $value === null ? (bool) $this->default : (bool) $value,
            'checkboxes', 'gallery', 'tags' => is_array($value) ? array_values($value) : (array) $this->default,
            'select', 'icon' => is_scalar($value) && array_key_exists((string) $value, $this->options)
                ? (string) $value
                : $this->default,
            'number' => is_numeric($value) ? (int) $value : $this->default,
            default => $value ?? $this->default,
        };
    }

    /**
     * @param  list<Field>  $fields
     */
    public static function resolveAll(array $fields, array $values, string $locale): array
    {
        $out = [];

        foreach ($fields as $field) {
            $out[$field->name] = $field->resolve(
                array_key_exists($field->name, $values) ? $values[$field->name] : $field->default,
                $locale,
            );
        }

        return $out;
    }

    // ---------------------------------------------------------------- schema untuk form Vue (/app)

    /** Definisi field untuk SchemaForm.vue — sumber yang sama dengan validasi & normalisasi server. */
    public function toSchema(): array
    {
        return [
            'type' => $this->type,
            'name' => $this->name,
            'label' => $this->label,
            'translatable' => $this->translatable,
            'required' => $this->required,
            'help' => $this->help,
            'placeholder' => $this->placeholder,
            'options' => array_map(
                fn ($value, $label) => ['value' => (string) $value, 'label' => (string) $label],
                array_keys($this->options),
                array_values($this->options),
            ),
            'fields' => static::schemaFor($this->fields),
            'default' => $this->default,
            'min' => $this->min,
            'max' => $this->max,
            'maxItems' => $this->maxItems,
            'width' => $this->width,
            'showWhen' => $this->showWhen,
            'rows' => $this->rows,
            'addLabel' => $this->addLabel,
        ];
    }

    /**
     * @param  list<Field>  $fields
     * @return list<array<string, mixed>>
     */
    public static function schemaFor(array $fields): array
    {
        return array_map(fn (Field $field) => $field->toSchema(), array_values($fields));
    }
}
