<script setup>
// Form CMS generik dari skema Field (project portfolio, testimoni, founder).
import { computed } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { confirmDialog } from '../../../lib/confirm';
import AppIcon from '../../../components/AppIcon.vue';
import SchemaForm from '../../../components/schema/SchemaForm.vue';
import LocaleTabs from '../../../components/schema/LocaleTabs.vue';
import { useSchemaLocale } from '../../../components/schema/schema.js';

const props = defineProps({ resource: String, title: String, recordId: Number, main: Array, sidebar: Array, values: Object, routes: Object });

useSchemaLocale(); // satu tab bahasa untuk form utama & sidebar
const form = useForm(JSON.parse(JSON.stringify(props.values)));
const editing = computed(() => !!props.recordId);
const backLabel = { projects: 'Portfolio', testimonials: 'Testimoni', founders: 'Founder' }[props.resource] ?? 'Kembali';

const save = () => (editing.value
    ? form.put(props.routes.update, { preserveScroll: true })
    : form.post(props.routes.store, { preserveScroll: true }));
const destroy = async () => {
    const ok = await confirmDialog({ title: 'Hapus data ini?', message: 'Tindakan ini tidak bisa dibatalkan.', tone: 'danger', confirmText: 'Hapus' });
    if (ok) router.delete(props.routes.destroy);
};

// Ctrl/Cmd + S untuk menyimpan.
const onKey = (e) => {
    if ((e.ctrlKey || e.metaKey) && e.key === 's') {
        e.preventDefault();
        save();
    }
};
</script>

<template>
    <Head :title="title" />

    <div @keydown="onKey">
        <Link :href="routes.index" class="inline-flex items-center gap-1.5 text-sm text-fg-muted hover:text-fg"><AppIcon name="arrow-left" class="size-4" /> {{ backLabel }}</Link>
        <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-semibold tracking-tight">{{ title }}</h1>
            <div class="flex gap-2">
                <a v-if="routes.view" :href="routes.view" target="_blank" class="admin-btn admin-btn-ghost"><AppIcon name="external" class="size-4" /> Lihat</a>
                <button v-if="routes.destroy" type="button" class="admin-btn admin-btn-ghost text-danger" @click="destroy"><AppIcon name="trash" class="size-4" /></button>
            </div>
        </div>

        <form class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3" @submit.prevent="save">
            <section class="admin-card p-5 lg:col-span-2">
                <LocaleTabs :errors="form.errors" class="mb-4" />
                <SchemaForm v-model="form" :fields="main" :errors="form.errors" />
            </section>
            <aside class="space-y-4">
                <section class="admin-card p-5 lg:sticky lg:top-20">
                    <SchemaForm v-if="sidebar.length" v-model="form" :fields="sidebar" :errors="form.errors" />
                    <button type="submit" class="admin-btn admin-btn-primary mt-5 w-full" :disabled="form.processing">
                        {{ form.processing ? 'Menyimpan…' : editing ? 'Simpan perubahan' : 'Simpan' }}
                    </button>
                    <p v-if="form.isDirty" class="mt-2 text-center text-xs text-warning">Ada perubahan yang belum disimpan.</p>
                    <p v-if="Object.keys(form.errors).length" class="mt-2 text-center text-xs text-danger">Periksa isian yang ditandai merah (cek juga tab bahasa lain).</p>
                </section>
            </aside>
        </form>
    </div>
</template>
