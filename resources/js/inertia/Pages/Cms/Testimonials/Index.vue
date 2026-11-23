<script setup>
import { ref, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import EmptyState from '../../../components/EmptyState.vue';
import { initials } from '../../../lib/format';
import { useSortable } from '../../../lib/sortable';

const props = defineProps({ testimonials: Array });
const items = ref([...props.testimonials]);
watch(() => props.testimonials, (v) => (items.value = [...v]));
const list = ref(null);
useSortable(list, { list: items, url: route('admin.testimonials.reorder') });
</script>

<template>
    <Head title="Testimoni" />

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Testimoni</h1>
            <p class="mt-1 text-sm text-fg-muted">Seret untuk mengatur urutan. Ulasan dari portal klien bisa dipublikasikan otomatis dari menu <Link :href="route('app.reviews.index')" class="text-accent hover:underline">Ulasan klien</Link>.</p>
        </div>
        <Link :href="route('admin.testimonials.create')" class="admin-btn admin-btn-primary"><AppIcon name="plus" class="size-4" /> Testimoni baru</Link>
    </div>

    <div class="admin-card mt-6 overflow-hidden">
        <ul v-if="items.length" ref="list" class="divide-y divide-border">
            <li v-for="t in items" :key="t.id" :data-id="t.id" class="flex items-start gap-3 px-3 py-3 sm:px-4" :class="{ 'opacity-60': !t.is_visible }">
                <button type="button" data-drag class="mt-2 cursor-grab text-fg-subtle hover:text-fg" aria-label="Seret untuk mengurutkan"><AppIcon name="grip" class="size-4" /></button>
                <img v-if="t.avatar" :src="t.avatar" alt="" class="size-10 shrink-0 rounded-full object-cover" loading="lazy" />
                <span v-else class="inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-surface-2 text-xs font-semibold">{{ initials(t.name) }}</span>
                <Link :href="route('admin.testimonials.edit', t.id)" class="min-w-0 flex-1">
                    <span class="flex flex-wrap items-center gap-2">
                        <span class="font-medium hover:underline">{{ t.name }}</span>
                        <span v-if="t.rating" class="text-xs text-warning">{{ '★'.repeat(t.rating) }}</span>
                        <span v-if="!t.is_visible" class="rounded-full bg-surface-2 px-2 py-0.5 text-[11px] text-fg-muted">Disembunyikan</span>
                        <AppIcon v-if="t.is_featured" name="star" class="size-3.5 text-warning" />
                    </span>
                    <span v-if="t.byline" class="block text-xs text-fg-muted">{{ t.byline }}<template v-if="t.project"> · {{ t.project }}</template></span>
                    <span class="mt-1 line-clamp-2 block text-sm text-fg-muted">“{{ t.quote }}”</span>
                </Link>
            </li>
        </ul>
        <EmptyState v-else icon="quote" title="Belum ada testimoni" />
    </div>
</template>
