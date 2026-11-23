<script setup>
defineProps({
    value: { type: Number, default: 0 },
    showLabel: { type: Boolean, default: true },
    size: { type: String, default: 'h-1.5' },
});
</script>

<template>
    <div class="flex items-center gap-2.5">
        <div :class="['flex-1 overflow-hidden rounded-full bg-surface-2', size]" role="progressbar" :aria-valuenow="value" aria-valuemin="0" aria-valuemax="100">
            <div class="h-full rounded-full transition-[width] duration-500" :class="value >= 100 ? 'bg-success' : 'bg-accent'" :style="{ width: `${Math.min(100, Math.max(0, value))}%` }" />
        </div>
        <span v-if="showLabel" class="w-9 text-right text-xs font-medium text-fg-muted tabular-nums">{{ value }}%</span>
    </div>
</template>
