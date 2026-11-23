<script setup>
import { onBeforeUnmount, watch } from 'vue';
import AppIcon from './AppIcon.vue';

const props = defineProps({
    show: { type: Boolean, default: false },
    title: { type: String, default: '' },
    description: { type: String, default: '' },
    width: { type: String, default: 'max-w-lg' },
});

const emit = defineEmits(['close']);

const onKey = (event) => {
    if (event.key === 'Escape' && props.show) emit('close');
};

watch(
    () => props.show,
    (open) => {
        document.documentElement.style.overflow = open ? 'hidden' : '';
        open ? window.addEventListener('keydown', onKey) : window.removeEventListener('keydown', onKey);
    },
    { immediate: true },
);

onBeforeUnmount(() => {
    document.documentElement.style.overflow = '';
    window.removeEventListener('keydown', onKey);
});
</script>

<template>
    <Teleport to="body">
        <Transition enter-active-class="transition duration-150" enter-from-class="opacity-0" leave-active-class="transition duration-100" leave-to-class="opacity-0">
            <div v-if="show" class="fixed inset-0 z-[80] flex items-end justify-center bg-black/40 sm:items-center sm:p-4" @mousedown.self="emit('close')">
                <div :class="['flex max-h-[92dvh] w-full flex-col overflow-hidden rounded-t-2xl bg-bg shadow-2xl sm:rounded-2xl', width]" role="dialog" aria-modal="true">
                    <header class="flex items-start justify-between gap-4 border-b border-border px-5 py-4">
                        <div class="min-w-0">
                            <h2 class="text-base font-semibold">{{ title }}</h2>
                            <p v-if="description" class="mt-0.5 text-sm text-fg-muted">{{ description }}</p>
                        </div>
                        <button type="button" class="admin-icon-btn -mr-1" aria-label="Tutup" @click="emit('close')">
                            <AppIcon name="x" class="size-4" />
                        </button>
                    </header>
                    <div class="overflow-y-auto px-5 py-5">
                        <slot />
                    </div>
                    <footer v-if="$slots.footer" class="flex flex-wrap items-center justify-end gap-2 border-t border-border bg-surface/50 px-5 py-3">
                        <slot name="footer" />
                    </footer>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
