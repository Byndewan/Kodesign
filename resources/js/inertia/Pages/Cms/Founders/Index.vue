<script setup>
import { ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import EmptyState from '../../../components/EmptyState.vue';
import { initials } from '../../../lib/format';
import { useSortable } from '../../../lib/sortable';

const props = defineProps({ founders: Array });
const items = ref([...props.founders]);
watch(() => props.founders, (v) => (items.value = [...v]));
const list = ref(null);
useSortable(list, { list: items, url: route('admin.founders.reorder') });
</script>

<template>
    <Head title="Founder" />

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Founder</h1>
            <p class="mt-1 text-sm text-fg-muted">Tampil di section Founder. Seret untuk mengatur urutan.</p>
        </div>
        <Link :href="route('admin.founders.create')" class="admin-btn admin-btn-primary"><AppIcon name="plus" class="size-4" /> Founder baru</Link>
    </div>

    <div class="admin-card mt-6 overflow-hidden">
        <ul v-if="items.length" ref="list" class="divide-y divide-border">
            <li v-for="f in items" :key="f.id" :data-id="f.id" class="flex items-center gap-3 px-3 py-3 sm:px-4" :class="{ 'opacity-60': !f.is_visible }">
                <button type="button" data-drag class="cursor-grab text-fg-subtle hover:text-fg" aria-label="Seret untuk mengurutkan"><AppIcon name="grip" class="size-4" /></button>
                <img v-if="f.photo" :src="f.photo" alt="" class="size-11 shrink-0 rounded-full object-cover" loading="lazy" />
                <span v-else class="inline-flex size-11 shrink-0 items-center justify-center rounded-full bg-surface-2 text-sm font-semibold">{{ initials(f.name) }}</span>
                <Link :href="route('admin.founders.edit', f.id)" class="min-w-0 flex-1">
                    <span class="block font-medium hover:underline">{{ f.name }}</span>
                    <span class="block truncate text-xs text-fg-muted">{{ f.role || '—' }}</span>
                </Link>
                <span v-if="!f.is_visible" class="rounded-full bg-surface-2 px-2 py-0.5 text-[11px] text-fg-muted">Disembunyikan</span>
            </li>
        </ul>
        <EmptyState v-else icon="users" title="Belum ada founder" />
    </div>
</template>
