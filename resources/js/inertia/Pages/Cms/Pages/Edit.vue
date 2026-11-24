<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { confirmDialog } from '../../../lib/confirm';
import AppIcon from '../../../components/AppIcon.vue';
import AppModal from '../../../components/AppModal.vue';
import SchemaForm from '../../../components/schema/SchemaForm.vue';
import LocaleTabs from '../../../components/schema/LocaleTabs.vue';
import { useSchemaLocale } from '../../../components/schema/schema.js';
import { useSortable } from '../../../lib/sortable';

const props = defineProps({ page: Object, fields: Array, seoFields: Array, values: Object, sections: Array, types: Array });

useSchemaLocale();
const form = useForm(JSON.parse(JSON.stringify(props.values)));
const save = () => form.put(route('admin.pages.update', props.page.id), { preserveScroll: true });

// ---------------------------------------------------------------- section
const items = ref([...props.sections]);
watch(() => props.sections, (v) => (items.value = [...v]));
const list = ref(null);
useSortable(list, { list: items, url: route('admin.sections.reorder', props.page.id) });

const visit = { preserveScroll: true };
const toggle = (s) => router.patch(route('admin.sections.toggle', s.id), {}, visit);
const duplicate = (s) => router.post(route('admin.sections.duplicate', s.id));
const destroy = async (s) => {
    const ok = await confirmDialog({ title: `Hapus section "${s.name}"?`, message: 'Section langsung hilang dari halaman di website.', tone: 'danger', confirmText: 'Hapus section' });
    if (ok) router.delete(route('admin.sections.destroy', s.id), visit);
};

const showAdd = ref(false);
const q = ref('');
const filteredTypes = computed(() => props.types.filter((t) => !q.value || `${t.name} ${t.description}`.toLowerCase().includes(q.value.toLowerCase())));
const add = (type) => router.post(route('admin.sections.store', props.page.id), { type: type.key });

const showSettings = ref(false);
</script>

<template>
    <Head :title="page.title" />

    <Link :href="route('admin.pages.index')" class="inline-flex items-center gap-1.5 text-sm text-fg-muted hover:text-fg"><AppIcon name="arrow-left" class="size-4" /> Halaman</Link>
    <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex flex-wrap items-center gap-2">
            <h1 class="text-2xl font-semibold tracking-tight">{{ page.title }}</h1>
            <span v-if="page.is_home" class="rounded-full bg-accent-soft px-2 py-0.5 text-xs font-semibold text-accent">Home</span>
            <span v-if="!page.published" class="rounded-full bg-surface-2 px-2 py-0.5 text-xs text-fg-muted">Draft</span>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" class="admin-btn admin-btn-ghost" @click="showSettings = !showSettings"><AppIcon name="settings" class="size-4" /> Pengaturan halaman</button>
            <a :href="page.preview_url" target="_blank" class="admin-btn admin-btn-ghost"><AppIcon name="eye" class="size-4" /> Preview</a>
            <a v-if="page.published" :href="page.url" target="_blank" class="admin-btn admin-btn-ghost"><AppIcon name="external" class="size-4" /> Lihat</a>
        </div>
    </div>

    <form v-show="showSettings || Object.keys(form.errors).length" class="admin-card mt-6 space-y-6 p-5" @submit.prevent="save">
        <LocaleTabs :errors="form.errors" />
        <SchemaForm v-model="form" :fields="fields" :errors="form.errors" />
        <div>
            <h2 class="mb-3 text-sm font-semibold text-fg-muted">SEO</h2>
            <SchemaForm v-model="form" :fields="seoFields" :errors="form.errors" />
        </div>
        <button type="submit" class="admin-btn admin-btn-primary" :disabled="form.processing || !form.isDirty">Simpan pengaturan</button>
    </form>

    <section class="mt-6">
        <div class="mb-3 flex items-center justify-between">
            <h2 class="font-semibold">Section <span class="text-sm font-normal text-fg-subtle">· seret untuk mengurutkan</span></h2>
            <button type="button" class="admin-btn admin-btn-primary" @click="showAdd = true"><AppIcon name="plus" class="size-4" /> Tambah section</button>
        </div>
        <ul v-if="items.length" ref="list" class="space-y-2">
            <li v-for="(s, i) in items" :key="s.id" :data-id="s.id" class="admin-card flex items-center gap-3 p-3" :class="{ 'opacity-60': !s.is_visible }">
                <button type="button" data-drag class="cursor-grab text-fg-subtle hover:text-fg" aria-label="Seret untuk mengurutkan"><AppIcon name="grip" class="size-4" /></button>
                <span class="w-5 text-xs text-fg-subtle tabular-nums">{{ i + 1 }}</span>
                <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-lg bg-surface"><AppIcon :name="s.icon" class="size-4" /></span>
                <Link :href="route('admin.sections.edit', s.id)" class="min-w-0 flex-1">
                    <span class="block truncate font-medium hover:underline">{{ s.name }}</span>
                    <span class="block truncate text-xs text-fg-muted">{{ s.type_name }} · {{ s.variant }}<template v-if="s.anchor"> · #{{ s.anchor }}</template></span>
                </Link>
                <span v-if="!s.known" class="text-xs text-danger">Tipe tidak dikenal</span>
                <button type="button" class="admin-icon-btn size-8" :aria-label="s.is_visible ? 'Sembunyikan' : 'Tampilkan'" :title="s.is_visible ? 'Sembunyikan' : 'Tampilkan'" @click="toggle(s)"><AppIcon :name="s.is_visible ? 'eye' : 'eye-off'" class="size-4" /></button>
                <button type="button" class="admin-icon-btn size-8" aria-label="Duplikat" title="Duplikat" @click="duplicate(s)"><AppIcon name="copy" class="size-4" /></button>
                <button type="button" class="admin-icon-btn size-8 text-danger" aria-label="Hapus" title="Hapus" @click="destroy(s)"><AppIcon name="trash" class="size-4" /></button>
            </li>
        </ul>
        <div v-else class="admin-card p-8 text-center text-sm text-fg-muted">Halaman ini belum punya section. Klik <strong>Tambah section</strong>.</div>
    </section>

    <AppModal :show="showAdd" title="Tambah section" width="max-w-3xl" @close="showAdd = false">
        <input v-model="q" type="search" placeholder="Cari tipe section…" class="admin-input mb-4" />
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
            <button v-for="t in filteredTypes" :key="t.key" type="button" class="flex items-start gap-3 rounded-xl border border-border p-3 text-left transition hover:border-accent hover:bg-surface" @click="add(t)">
                <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-lg bg-surface"><AppIcon :name="t.icon" class="size-4" /></span>
                <span class="min-w-0">
                    <span class="block font-medium">{{ t.name }}</span>
                    <span class="block text-xs text-fg-muted">{{ t.description }}</span>
                    <span v-if="t.variants > 1" class="mt-1 block text-[11px] text-fg-subtle">{{ t.variants }} gaya tampilan</span>
                </span>
            </button>
        </div>
    </AppModal>
</template>
