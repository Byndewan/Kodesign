<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import EmptyState from '../../../components/EmptyState.vue';
import { date } from '../../../lib/format';
import { useSortable } from '../../../lib/sortable';

const props = defineProps({ projects: Array, status: String, search: String, canReorder: Boolean, statuses: Array, total: Number });

const items = ref([...props.projects]);
watch(() => props.projects, (v) => (items.value = [...v]));
const list = ref(null);
useSortable(list, { list: items, url: route('admin.projects.reorder'), enabled: () => props.canReorder });

const q = ref(props.search ?? '');
let timer;
const go = (params) => router.get(route('admin.projects.index'), params, { preserveState: true, replace: true });
watch(q, () => { clearTimeout(timer); timer = setTimeout(() => go({ ...(props.status ? { status: props.status } : {}), ...(q.value ? { q: q.value } : {}) }), 300); });
const tone = { ongoing: 'bg-info/15 text-info', testing: 'bg-warning/15 text-warning', done: 'bg-success/15 text-success' };
</script>

<template>
    <Head title="Portfolio" />

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Portfolio</h1>
            <p class="mt-1 text-sm text-fg-muted">Project yang tampil di website (berjalan, tahap uji, selesai). Seret untuk mengatur urutan.</p>
        </div>
        <Link :href="route('admin.projects.create')" class="admin-btn admin-btn-primary"><AppIcon name="plus" class="size-4" /> Project baru</Link>
    </div>

    <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="flex gap-1 overflow-x-auto rounded-lg bg-surface p-1">
            <button type="button" class="shrink-0 rounded-md px-3 py-1.5 text-sm font-medium" :class="!status ? 'bg-card shadow-sm' : 'text-fg-muted'" @click="go({})">Semua <span class="text-fg-subtle">{{ total }}</span></button>
            <button v-for="s in statuses" :key="s.value" type="button" class="shrink-0 rounded-md px-3 py-1.5 text-sm font-medium" :class="status === s.value ? 'bg-card shadow-sm' : 'text-fg-muted'" @click="go({ status: s.value })">
                {{ s.label }} <span class="text-fg-subtle">{{ s.count }}</span>
            </button>
        </div>
        <div class="relative w-full sm:ml-auto sm:w-64">
            <AppIcon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-fg-subtle" />
            <input v-model="q" type="search" placeholder="Cari judul, klien…" class="admin-input pl-9" />
        </div>
    </div>

    <div class="admin-card mt-4 overflow-hidden">
        <ul v-if="items.length" ref="list" class="divide-y divide-border">
            <li v-for="p in items" :key="p.id" :data-id="p.id" class="flex items-center gap-3 px-3 py-2.5 sm:px-4">
                <button v-if="canReorder" type="button" data-drag class="cursor-grab text-fg-subtle hover:text-fg" aria-label="Seret untuk mengurutkan"><AppIcon name="grip" class="size-4" /></button>
                <img v-if="p.cover" :src="p.cover" alt="" class="h-10 w-16 shrink-0 rounded-md object-cover" loading="lazy" />
                <span v-else class="flex h-10 w-16 shrink-0 items-center justify-center rounded-md bg-surface"><AppIcon name="image" class="size-4 text-fg-subtle" /></span>
                <Link :href="route('admin.projects.edit', p.id)" class="min-w-0 flex-1">
                    <span class="block truncate font-medium hover:underline">{{ p.title || '(tanpa judul)' }}</span>
                    <span class="block truncate text-xs text-fg-muted">{{ p.client || '—' }} · diubah {{ date(p.updated_at) }}</span>
                </Link>
                <span class="hidden rounded-full px-2 py-0.5 text-[11px] font-semibold sm:inline" :class="tone[p.status.value] ?? 'bg-surface-2'">{{ p.status.label }}</span>
                <span v-if="!p.is_published" class="rounded-full bg-surface-2 px-2 py-0.5 text-[11px] text-fg-muted">Draft</span>
                <AppIcon v-if="p.is_featured" name="star" class="size-4 text-warning" title="Unggulan" />
                <a v-if="p.url" :href="p.url" target="_blank" class="admin-icon-btn size-8" aria-label="Lihat di website"><AppIcon name="external" class="size-4" /></a>
            </li>
        </ul>
        <EmptyState v-else icon="folder" title="Belum ada project" text="Tambahkan project portfolio — atau buat dari project klien yang sudah selesai." />
    </div>
</template>
