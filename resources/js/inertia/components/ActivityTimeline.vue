<script setup>
import { dateTime, relative } from '../lib/format';

defineProps({
    activities: { type: Array, required: true },
    emptyText: { type: String, default: 'Belum ada riwayat.' },
    showVisibility: { type: Boolean, default: false },
});

const dot = { client: 'bg-accent', team: 'bg-fg-muted', system: 'bg-border-strong' };
</script>

<template>
    <ol v-if="activities.length" class="relative space-y-4 border-l border-border pl-5">
        <li v-for="item in activities" :key="item.id" class="relative">
            <span class="absolute top-1.5 -left-[25px] size-2.5 rounded-full ring-4 ring-bg" :class="dot[item.causer_type] ?? dot.system" />
            <p class="text-sm">{{ item.description }}</p>
            <p class="mt-0.5 text-xs text-fg-subtle" :title="dateTime(item.created_at)">
                {{ item.causer }} · {{ relative(item.created_at) }}
                <span v-if="showVisibility && !item.visible_to_client" class="ml-1 rounded bg-surface-2 px-1 text-[10px]">internal</span>
            </p>
        </li>
    </ol>
    <p v-else class="py-6 text-center text-sm text-fg-muted">{{ emptyText }}</p>
</template>
