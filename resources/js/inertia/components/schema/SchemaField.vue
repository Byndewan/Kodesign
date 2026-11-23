<script setup>
// Satu field dari skema (rekursif untuk group & repeater).
import { computed, inject, ref, useId } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AppIcon from '../AppIcon.vue';
import SchemaForm from './SchemaForm.vue';
import RichTextEditor from './RichTextEditor.vue';
import ImageInput from './ImageInput.vue';
import IconPicker from './IconPicker.vue';
import { defaultsFor, itemTitle } from './schema.js';

const model = defineModel({ default: null });
const props = defineProps({
    field: { type: Object, required: true },
    errors: { type: Object, default: () => ({}) },
    path: { type: String, required: true },
});

const id = useId();
const page = usePage();
const locale = inject('schemaLocale', ref('id'));
const defaultLocale = computed(() => page.props.cms?.defaultLocale ?? 'id');
const f = computed(() => props.field);

// Nilai yang sedang diedit (untuk field multi-bahasa: bahasa aktif).
const value = computed({
    get: () => (f.value.translatable ? (model.value?.[locale.value] ?? '') : model.value),
    set: (v) => {
        if (f.value.translatable) {
            model.value = { ...(model.value ?? {}), [locale.value]: v };
        } else {
            model.value = v;
        }
    },
});

const error = computed(() => props.errors[f.value.translatable ? `${props.path}.${locale.value}` : props.path] ?? props.errors[props.path]);
const required = computed(() => f.value.required && (!f.value.translatable || locale.value === defaultLocale.value));
// Terjemahan kosong di bahasa non-utama → tampilkan isi bahasa utama sebagai petunjuk.
const fallbackHint = computed(() => (f.value.translatable && locale.value !== defaultLocale.value ? model.value?.[defaultLocale.value] : null));

// ---------------------------------------------------------------- tags
const tagDraft = ref('');
const addTag = () => {
    const tags = (tagDraft.value || '').split(',').map((t) => t.trim()).filter(Boolean);
    const current = Array.isArray(model.value) ? [...model.value] : [];
    for (const tag of tags) if (!current.some((t) => t.toLowerCase() === tag.toLowerCase())) current.push(tag.slice(0, 40));
    model.value = current.slice(0, f.value.maxItems ?? 20);
    tagDraft.value = '';
};
const onTagKey = (event) => {
    if (event.key === 'Enter' || event.key === ',') {
        event.preventDefault();
        addTag();
    }
};
const removeTag = (i) => (model.value = model.value.filter((_, j) => j !== i));

// ---------------------------------------------------------------- checkboxes
const toggleOption = (value) => {
    const current = Array.isArray(model.value) ? model.value : [];
    model.value = current.includes(value) ? current.filter((v) => v !== value) : [...current, value];
};

// ---------------------------------------------------------------- repeater & gallery
const collapsed = ref(new Set());
const addItem = () => {
    model.value = [...(model.value ?? []), defaultsFor(f.value.fields)];
};
const removeItem = (i) => (model.value = model.value.filter((_, j) => j !== i));
const moveItem = (i, dir) => {
    const items = [...model.value];
    const j = i + dir;
    if (j < 0 || j >= items.length) return;
    [items[i], items[j]] = [items[j], items[i]];
    model.value = items;
};
const toggleCollapse = (i) => (collapsed.value.has(i) ? collapsed.value.delete(i) : collapsed.value.add(i));
const canAdd = computed(() => !f.value.maxItems || (model.value?.length ?? 0) < f.value.maxItems);
</script>

<template>
    <div class="min-w-0">
        <!-- label -->
        <div v-if="!['toggle'].includes(f.type)" class="mb-1.5 flex items-center justify-between gap-2">
            <label :for="id" class="admin-label mb-0">
                {{ f.label }}<span v-if="required" class="text-danger" aria-hidden="true">*</span>
                <span v-if="f.translatable" class="ml-1 rounded bg-surface-2 px-1 text-[10px] font-semibold text-fg-muted uppercase">{{ locale }}</span>
            </label>
            <span v-if="f.type === 'repeater' && f.maxItems" class="text-xs text-fg-subtle">{{ model?.length ?? 0 }}/{{ f.maxItems }}</span>
        </div>

        <!-- teks -->
        <input v-if="['text', 'url', 'email'].includes(f.type)" :id="id" v-model="value" :type="f.type === 'text' ? 'text' : f.type"
               :placeholder="f.placeholder || fallbackHint || ''" :maxlength="f.max || undefined" :class="['admin-input', { 'admin-input-error': error }]" />
        <textarea v-else-if="f.type === 'textarea'" :id="id" v-model="value" :rows="f.rows" :placeholder="f.placeholder || fallbackHint || ''"
                  :maxlength="f.max || undefined" :class="['admin-input resize-y', { 'admin-input-error': error }]" />
        <RichTextEditor v-else-if="f.type === 'richtext'" :id="id" v-model="value" :placeholder="fallbackHint ? 'Belum diterjemahkan' : f.placeholder" :invalid="!!error" />
        <input v-else-if="f.type === 'number'" :id="id" :value="value" type="number" :min="f.min ?? undefined" :max="f.max ?? undefined"
               :class="['admin-input', { 'admin-input-error': error }]" @input="value = $event.target.value === '' ? null : Number($event.target.value)" />
        <input v-else-if="f.type === 'date'" :id="id" v-model="value" type="date" :class="['admin-input', { 'admin-input-error': error }]" />

        <div v-else-if="f.type === 'color'" class="flex items-center gap-2">
            <input :id="id" v-model="value" type="color" class="h-9 w-12 cursor-pointer rounded-lg border border-border bg-transparent p-1" />
            <input v-model="value" type="text" maxlength="7" class="admin-input w-28 font-mono uppercase" :class="{ 'admin-input-error': error }" />
        </div>

        <label v-else-if="f.type === 'toggle'" :for="id" class="flex cursor-pointer items-start gap-3 rounded-lg border border-border p-3">
            <input :id="id" v-model="value" type="checkbox" class="mt-0.5 size-4 accent-[var(--color-accent)]" />
            <span class="text-sm"><span class="font-medium">{{ f.label }}</span><span v-if="f.help" class="block text-xs text-fg-muted">{{ f.help }}</span></span>
        </label>

        <select v-else-if="f.type === 'select'" :id="id" v-model="value" :class="['admin-input pr-8', { 'admin-input-error': error }]">
            <option v-for="o in f.options" :key="o.value" :value="o.value">{{ o.label }}</option>
        </select>

        <div v-else-if="f.type === 'checkboxes'" class="flex flex-wrap gap-2">
            <label v-for="o in f.options" :key="o.value" class="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-1.5 text-sm transition"
                   :class="(model ?? []).includes(o.value) ? 'border-accent bg-accent-soft' : 'border-border'">
                <input type="checkbox" class="size-4 accent-[var(--color-accent)]" :checked="(model ?? []).includes(o.value)" @change="toggleOption(o.value)" /> {{ o.label }}
            </label>
        </div>

        <IconPicker v-else-if="f.type === 'icon'" :id="id" v-model="value" :options="f.options" />
        <ImageInput v-else-if="f.type === 'image'" :id="id" v-model="value" />
        <ImageInput v-else-if="f.type === 'gallery'" :id="id" v-model="model" multiple :max="f.maxItems ?? 24" />

        <div v-else-if="f.type === 'tags'">
            <div class="flex flex-wrap gap-1.5" :class="{ 'mb-2': model?.length }">
                <span v-for="(tag, i) in model" :key="tag" class="inline-flex items-center gap-1 rounded-full bg-surface-2 py-0.5 pr-1 pl-2.5 text-xs">
                    {{ tag }}<button type="button" class="rounded-full p-0.5 hover:bg-surface" :aria-label="`Hapus ${tag}`" @click="removeTag(i)"><AppIcon name="x" class="size-3" /></button>
                </span>
            </div>
            <input :id="id" v-model="tagDraft" type="text" :placeholder="f.placeholder || 'Ketik lalu Enter / koma'" class="admin-input"
                   @keydown="onTagKey" @blur="tagDraft && addTag()" />
        </div>

        <fieldset v-else-if="f.type === 'group'" class="rounded-xl border border-border p-4">
            <SchemaForm v-model="model" :fields="f.fields" :errors="errors" :prefix="path" :tabs="false" />
        </fieldset>

        <div v-else-if="f.type === 'repeater'" class="space-y-2">
            <div v-for="(item, i) in model" :key="i" class="rounded-xl border border-border">
                <div class="flex items-center gap-2 px-3 py-2">
                    <button type="button" class="flex min-w-0 flex-1 items-center gap-2 text-left text-sm" :aria-expanded="!collapsed.has(i)" @click="toggleCollapse(i)">
                        <AppIcon name="chevron-right" class="size-4 shrink-0 text-fg-subtle transition" :class="{ 'rotate-90': !collapsed.has(i) }" />
                        <span class="truncate font-medium">{{ itemTitle(f.fields, item, locale) || `Item ${i + 1}` }}</span>
                    </button>
                    <button type="button" class="admin-icon-btn size-7" aria-label="Naikkan" :disabled="i === 0" @click="moveItem(i, -1)"><AppIcon name="chevron-up" class="size-4" /></button>
                    <button type="button" class="admin-icon-btn size-7" aria-label="Turunkan" :disabled="i === model.length - 1" @click="moveItem(i, 1)"><AppIcon name="chevron-down" class="size-4" /></button>
                    <button type="button" class="admin-icon-btn size-7 text-danger" aria-label="Hapus item" @click="removeItem(i)"><AppIcon name="trash" class="size-4" /></button>
                </div>
                <div v-show="!collapsed.has(i)" class="border-t border-border p-3">
                    <SchemaForm v-model="model[i]" :fields="f.fields" :errors="errors" :prefix="`${path}.${i}`" :tabs="false" />
                </div>
            </div>
            <button v-if="canAdd" type="button" class="admin-btn admin-btn-ghost w-full border border-dashed border-border" @click="addItem">
                <AppIcon name="plus" class="size-4" /> {{ f.addLabel || 'Tambah item' }}
            </button>
        </div>

        <p v-if="f.help && f.type !== 'toggle'" class="mt-1.5 text-xs text-fg-muted">{{ f.help }}</p>
        <p v-if="fallbackHint && !value && ['text', 'textarea'].includes(f.type)" class="mt-1 text-[11px] text-fg-subtle">Kosong → pengunjung {{ locale.toUpperCase() }} melihat versi bahasa utama.</p>
        <p v-if="error" class="mt-1.5 text-[13px] text-danger">{{ error }}</p>
    </div>
</template>
