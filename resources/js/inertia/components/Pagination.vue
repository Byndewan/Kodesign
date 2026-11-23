<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({ paginator: { type: Object, required: true } });

const label = (text) => text.replace('&laquo;', '‹').replace('&raquo;', '›').replace(/Previous|Sebelumnya/, '').replace(/Next|Berikutnya/, '').trim() || text;
</script>

<template>
    <nav v-if="paginator.last_page > 1" class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm" aria-label="Halaman">
        <p class="text-fg-muted">{{ paginator.from }}–{{ paginator.to }} dari {{ paginator.total }}</p>
        <div class="flex flex-wrap gap-1">
            <template v-for="(link, i) in paginator.links" :key="i">
                <Link v-if="link.url" :href="link.url" preserve-scroll prefetch
                      class="inline-flex h-8 min-w-8 items-center justify-center rounded-md px-2 font-medium"
                      :class="link.active ? 'bg-fg text-bg' : 'text-fg-muted hover:bg-card hover:text-fg'">{{ label(link.label) }}</Link>
                <span v-else class="inline-flex h-8 min-w-8 items-center justify-center px-2 text-fg-subtle">{{ label(link.label) }}</span>
            </template>
        </div>
    </nav>
</template>
