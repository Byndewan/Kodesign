<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { confirmDialog } from '../../../lib/confirm';
import AppIcon from '../../../components/AppIcon.vue';
import EmptyState from '../../../components/EmptyState.vue';
import { date } from '../../../lib/format';

defineProps({ pages: Array });
const destroy = async (p) => {
    const ok = await confirmDialog({ title: `Hapus halaman "${p.title}"?`, message: 'Halaman beserta semua section-nya dihapus dan tidak bisa dibuka lagi di website.', tone: 'danger', confirmText: 'Hapus halaman' });
    if (ok) router.delete(route('admin.pages.destroy', p.id), { preserveScroll: true });
};
</script>

<template>
    <Head title="Halaman" />

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Halaman</h1>
            <p class="mt-1 text-sm text-fg-muted">Setiap halaman tersusun dari section (hero, tentang, project, testimoni, founder, …) dengan gaya masing-masing.</p>
        </div>
        <Link :href="route('admin.pages.create')" class="admin-btn admin-btn-primary"><AppIcon name="plus" class="size-4" /> Halaman baru</Link>
    </div>

    <div class="admin-card mt-6 overflow-hidden">
        <ul v-if="pages.length" class="divide-y divide-border">
            <li v-for="p in pages" :key="p.id" class="flex items-center gap-3 px-4 py-3">
                <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-lg bg-surface"><AppIcon :name="p.is_home ? 'home' : 'file'" class="size-5 text-fg-muted" /></span>
                <Link :href="route('admin.pages.edit', p.id)" prefetch class="min-w-0 flex-1">
                    <span class="flex flex-wrap items-center gap-2">
                        <span class="font-medium hover:underline">{{ p.title }}</span>
                        <span v-if="p.is_home" class="rounded-full bg-accent-soft px-2 py-0.5 text-[11px] font-semibold text-accent">Home</span>
                        <span v-if="!p.published" class="rounded-full bg-surface-2 px-2 py-0.5 text-[11px] text-fg-muted">Draft</span>
                    </span>
                    <span class="block truncate text-xs text-fg-muted">/{{ p.is_home ? '' : p.slug }} · {{ p.sections_count }} section · diubah {{ date(p.updated_at) }}</span>
                </Link>
                <a :href="p.url" target="_blank" class="admin-icon-btn size-8" aria-label="Lihat di website"><AppIcon name="external" class="size-4" /></a>
                <button v-if="!p.is_home" type="button" class="admin-icon-btn size-8 text-danger" aria-label="Hapus halaman" @click="destroy(p)"><AppIcon name="trash" class="size-4" /></button>
            </li>
        </ul>
        <EmptyState v-else icon="layout" title="Belum ada halaman" />
    </div>
</template>
