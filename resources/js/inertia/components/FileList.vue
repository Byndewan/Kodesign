<script setup>
import AppIcon from './AppIcon.vue';
import StatusBadge from './StatusBadge.vue';
import { bytes, relative } from '../lib/format';

defineProps({
    files: { type: Array, required: true },
    compact: { type: Boolean, default: false },
    showCategory: { type: Boolean, default: false },
});
</script>

<template>
    <ul :class="compact ? 'flex flex-wrap gap-2' : 'divide-y divide-border'">
        <li v-for="file in files" :key="file.id" :class="compact ? '' : 'flex items-center gap-3 py-3'">
            <a :href="file.url" target="_blank" rel="noopener"
               :class="compact ? 'flex items-center gap-2 rounded-lg border border-border bg-card px-2.5 py-1.5 text-xs hover:border-border-strong' : 'flex min-w-0 flex-1 items-center gap-3'">
                <img v-if="file.is_image && !compact" :src="file.url" :alt="file.name" loading="lazy" class="size-11 shrink-0 rounded-md border border-border object-cover" />
                <span v-else-if="!compact" class="inline-flex size-11 shrink-0 items-center justify-center rounded-md bg-surface-2 text-fg-muted"><AppIcon name="file" /></span>
                <AppIcon v-else :name="file.is_image ? 'image' : 'paperclip'" class="size-3.5 text-fg-subtle" />
                <span class="min-w-0">
                    <span class="block truncate font-medium" :class="compact ? 'max-w-48' : 'text-sm'">{{ file.name }}</span>
                    <span v-if="!compact" class="block text-xs text-fg-subtle">{{ bytes(file.size) }} · {{ file.uploader.name }} · {{ relative(file.created_at) }}</span>
                </span>
            </a>
            <StatusBadge v-if="showCategory && !compact" :status="file.category" :dot="false" class="hidden sm:inline-flex" />
            <slot name="actions" :file="file" />
        </li>
    </ul>
</template>
