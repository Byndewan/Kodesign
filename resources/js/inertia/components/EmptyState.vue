<script setup>
import AppIcon from './AppIcon.vue';

defineProps({
    icon: { type: String, default: 'inbox' },
    title: { type: String, required: true },
    text: { type: String, default: '' },
});
</script>

<template>
    <div class="flex flex-col items-center px-6 py-12 text-center">
        <span class="inline-flex size-12 items-center justify-center rounded-full bg-surface text-fg-subtle">
            <AppIcon :name="icon" />
        </span>
        <p class="mt-4 font-medium">{{ title }}</p>
        <p v-if="text" class="mt-1 max-w-sm text-sm text-fg-muted">{{ text }}</p>
        <div v-if="$slots.default" class="mt-5"><slot /></div>
    </div>
</template>
