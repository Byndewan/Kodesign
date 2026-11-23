<script setup>
defineProps({
    status: { type: Object, required: true }, // { label, tone }
    dot: { type: Boolean, default: true },
});

const tones = {
    neutral: 'bg-surface-2 text-fg-muted',
    info: 'bg-info/12 text-info',
    accent: 'bg-accent-soft text-accent',
    warning: 'bg-warning/15 text-warning',
    success: 'bg-success/12 text-success',
    danger: 'bg-danger/12 text-danger',
};
</script>

<template>
    <span :class="['inline-flex shrink-0 items-center gap-1.5 rounded-full px-2 py-0.5 text-[11px] font-semibold whitespace-nowrap', tones[status.tone] ?? tones.neutral]">
        <span v-if="dot" class="size-1.5 rounded-full bg-current" aria-hidden="true" />
        {{ status.label }}
    </span>
</template>
