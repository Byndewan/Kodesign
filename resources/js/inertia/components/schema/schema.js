// Utilitas bersama form berbasis skema (App\Support\Fields\Field::toSchema()).
import { provide, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';

/** Nilai awal satu field (untuk item repeater baru & data yang belum lengkap). */
export function defaultFor(field) {
    if (field.translatable) return {};
    switch (field.type) {
        case 'repeater':
            return [];
        case 'group':
            return defaultsFor(field.fields);
        case 'gallery':
        case 'tags':
        case 'checkboxes':
            return Array.isArray(field.default) ? [...field.default] : [];
        case 'toggle':
            return Boolean(field.default);
        default:
            return field.default ?? null;
    }
}

export function defaultsFor(fields) {
    return Object.fromEntries(fields.map((f) => [f.name, defaultFor(f)]));
}

/**
 * Lengkapi objek nilai (in-place) agar setiap field punya bentuk yang benar —
 * data lama/tersimpan bisa belum memuat field baru.
 */
export function ensureShape(fields, values) {
    for (const field of fields) {
        const current = values[field.name];
        if (field.translatable) {
            if (current === null || typeof current !== 'object' || Array.isArray(current)) {
                values[field.name] = typeof current === 'string' && current !== '' ? { [window.KodesignDefaultLocale ?? 'id']: current } : {};
            }
        } else if (field.type === 'repeater') {
            if (!Array.isArray(current)) values[field.name] = [];
            values[field.name].forEach((item, i) => {
                if (item === null || typeof item !== 'object') values[field.name][i] = defaultsFor(field.fields);
                else ensureShape(field.fields, item);
            });
        } else if (field.type === 'group') {
            if (current === null || typeof current !== 'object' || Array.isArray(current)) values[field.name] = defaultsFor(field.fields);
            else ensureShape(field.fields, current);
        } else if (['gallery', 'tags', 'checkboxes'].includes(field.type)) {
            if (!Array.isArray(current)) values[field.name] = defaultFor(field);
        } else if (current === undefined) {
            values[field.name] = defaultFor(field);
        }
    }
    return values;
}

/** Field tampil hanya bila field saudara bernilai tertentu (Field::showWhen). */
export function isVisible(field, siblings) {
    if (!field.showWhen) return true;
    const [name, allowed] = field.showWhen;
    const value = siblings?.[name];
    const normalized = typeof value === 'boolean' ? (value ? '1' : '0') : String(value ?? '');
    return allowed.map((v) => (typeof v === 'boolean' ? (v ? '1' : '0') : String(v))).includes(normalized);
}

export function uploadUrl(path) {
    return path ? `/uploads/${String(path).replace(/^\/+/, '')}` : null;
}

/** Judul ringkas item repeater dari field teks pertama yang terisi. */
export function itemTitle(fields, item, locale) {
    for (const field of fields) {
        const value = item?.[field.name];
        if (field.translatable && value && typeof value === 'object') {
            const text = value[locale] || Object.values(value).find(Boolean);
            if (text) return String(text).replace(/<[^>]+>/g, '').slice(0, 80);
        } else if (['text', 'email', 'url'].includes(field.type) && value) {
            return String(value).slice(0, 80);
        }
    }
    return null;
}

/** Sediakan pilihan bahasa konten untuk semua SchemaForm di bawahnya (panggil di halaman). */
export function useSchemaLocale() {
    const page = usePage();
    const locale = ref(page.props.cms?.defaultLocale ?? 'id');
    provide('schemaLocale', locale);
    return locale;
}
