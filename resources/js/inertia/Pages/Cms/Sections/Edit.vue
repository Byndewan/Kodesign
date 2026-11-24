<script setup>
// Editor section: konten (skema tipe section), gaya tampilan (variant), pengaturan style, dan pratinjau langsung.
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { confirmDialog } from '../../../lib/confirm';
import AppIcon from '../../../components/AppIcon.vue';
import SchemaForm from '../../../components/schema/SchemaForm.vue';
import LocaleTabs from '../../../components/schema/LocaleTabs.vue';
import { useSchemaLocale } from '../../../components/schema/schema.js';

const props = defineProps({ section: Object, page: Object, variants: Array, fields: Array, settingFields: Array, content: Object, styleValues: Object });

const locale = useSchemaLocale();
const form = useForm({
    variant: props.section.variant,
    label: props.section.label ?? '',
    is_visible: props.section.is_visible,
    content: JSON.parse(JSON.stringify(props.content)),
    settings: JSON.parse(JSON.stringify(props.styleValues)),
    redirect: null,
});
const tab = ref('content');
const save = (redirect = null) => {
    form.redirect = redirect;
    form.put(route('admin.sections.update', props.section.id), { preserveScroll: true });
};

// ---------------------------------------------------------------- pratinjau (isi form yang belum disimpan)
const previewHtml = ref('');
const previewing = ref(false);
const device = ref('desktop');
let timer;
let controller;
async function refreshPreview() {
    controller?.abort();
    controller = new AbortController();
    previewing.value = true;
    try {
        const response = await fetch(props.section.preview_url, {
            method: 'POST',
            signal: controller.signal,
            headers: {
                'Content-Type': 'application/json',
                Accept: 'text/html',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
            body: JSON.stringify({ variant: form.variant, content: form.content, settings: form.settings, preview_locale: locale.value }),
        });
        if (response.ok) previewHtml.value = await response.text();
    } catch {
        // dibatalkan oleh perubahan berikutnya
    } finally {
        previewing.value = false;
    }
}
const schedule = () => {
    clearTimeout(timer);
    timer = setTimeout(refreshPreview, 500);
};
watch(() => [form.variant, form.content, form.settings, locale.value], schedule, { deep: true });
onMounted(refreshPreview);
onBeforeUnmount(() => {
    clearTimeout(timer);
    controller?.abort();
});

const onKey = (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key === 's') {
        e.preventDefault();
        save();
    }
};
const destroy = async () => {
    const ok = await confirmDialog({ title: 'Hapus section ini?', message: 'Section langsung hilang dari halaman di website.', tone: 'danger', confirmText: 'Hapus section' });
    if (ok) router.delete(route('admin.sections.destroy', props.section.id));
};
</script>

<template>
    <Head :title="`${section.name} · ${page.title}`" />

    <div @keydown="onKey">
        <Link :href="route('admin.pages.edit', page.id)" class="inline-flex items-center gap-1.5 text-sm text-fg-muted hover:text-fg"><AppIcon name="arrow-left" class="size-4" /> {{ page.title }}</Link>
        <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
                <span class="inline-flex size-10 items-center justify-center rounded-lg bg-surface"><AppIcon :name="section.icon" class="size-5" /></span>
                <div>
                    <h1 class="text-xl font-semibold tracking-tight">{{ section.name }}</h1>
                    <p class="text-sm text-fg-muted">{{ section.type_name }}</p>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="admin-btn admin-btn-ghost text-danger" @click="destroy"><AppIcon name="trash" class="size-4" /></button>
                <button type="button" class="admin-btn admin-btn-ghost" :disabled="form.processing" @click="save('page')">Simpan & kembali</button>
                <button type="button" class="admin-btn admin-btn-primary" :disabled="form.processing" @click="save()">{{ form.processing ? 'Menyimpan…' : 'Simpan' }}</button>
            </div>
        </div>

        <div class="mt-6 grid grid-cols-1 gap-6 xl:grid-cols-2">
            <div class="min-w-0 space-y-4">
                <section class="admin-card p-5">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <label v-if="variants.length > 1" class="sm:col-span-2">
                            <span class="admin-label">Gaya tampilan</span>
                            <div class="flex flex-wrap gap-2">
                                <button v-for="v in variants" :key="v.value" type="button" class="rounded-lg border px-3 py-1.5 text-sm transition"
                                        :class="form.variant === v.value ? 'border-accent bg-accent-soft font-medium' : 'border-border hover:border-border-strong'" @click="form.variant = v.value">{{ v.label }}</button>
                            </div>
                        </label>
                        <label>
                            <span class="admin-label">Nama di daftar (opsional)</span>
                            <input v-model="form.label" type="text" maxlength="120" :placeholder="section.type_name" class="admin-input" />
                        </label>
                        <label class="flex items-end gap-2 pb-2 text-sm"><input v-model="form.is_visible" type="checkbox" class="size-4 accent-[var(--color-accent)]" /> Tampilkan di halaman</label>
                    </div>
                </section>

                <div class="flex gap-1 rounded-lg bg-surface p-1 text-sm sm:w-fit">
                    <button type="button" class="rounded-md px-3 py-1.5 font-medium" :class="tab === 'content' ? 'bg-card shadow-sm' : 'text-fg-muted'" @click="tab = 'content'">Konten</button>
                    <button type="button" class="relative rounded-md px-3 py-1.5 font-medium" :class="tab === 'style' ? 'bg-card shadow-sm' : 'text-fg-muted'" @click="tab = 'style'">
                        Gaya & tata letak
                        <span v-if="Object.keys(form.errors).some((k) => k.startsWith('settings.'))" class="absolute top-1 right-1 size-1.5 rounded-full bg-danger" />
                    </button>
                </div>

                <section v-show="tab === 'content'" class="admin-card p-5">
                    <LocaleTabs :errors="form.errors" class="mb-4" />
                    <SchemaForm v-model="form.content" :fields="fields" :errors="form.errors" prefix="content" />
                </section>
                <section v-show="tab === 'style'" class="admin-card p-5">
                    <SchemaForm v-model="form.settings" :fields="settingFields" :errors="form.errors" prefix="settings" />
                </section>
                <p v-if="Object.keys(form.errors).length" class="text-sm text-danger">Periksa isian yang ditandai merah (cek kedua tab & tab bahasa).</p>
            </div>

            <!-- pratinjau -->
            <div class="min-w-0 xl:sticky xl:top-20 xl:self-start">
                <div class="mb-2 flex items-center justify-between gap-2">
                    <p class="flex items-center gap-2 text-sm font-medium">Pratinjau <AppIcon v-if="previewing" name="refresh" class="size-3.5 animate-spin text-fg-subtle" /></p>
                    <div class="flex gap-1 rounded-lg bg-surface p-1">
                        <button v-for="d in [{ v: 'desktop', i: 'monitor' }, { v: 'mobile', i: 'smartphone' }]" :key="d.v" type="button" class="rounded-md p-1.5" :class="device === d.v ? 'bg-card shadow-sm' : 'text-fg-muted'" :aria-label="d.v" @click="device = d.v">
                            <AppIcon :name="d.i" class="size-4" />
                        </button>
                    </div>
                </div>
                <div class="overflow-hidden rounded-xl border border-border bg-surface">
                    <iframe :srcdoc="previewHtml" title="Pratinjau section" class="mx-auto block h-[70vh] w-full bg-white transition-all" :class="device === 'mobile' ? 'max-w-[390px]' : ''" />
                </div>
                <p class="mt-2 text-xs text-fg-subtle">Pratinjau memakai isi form yang belum disimpan, dalam bahasa tab yang aktif.</p>
            </div>
        </div>
    </div>
</template>
