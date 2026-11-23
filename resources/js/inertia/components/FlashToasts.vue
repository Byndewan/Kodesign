<script setup>
// Toast dari flash session (setelah aksi) dan dari event realtime (window 'app-toast').
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AppIcon from './AppIcon.vue';

const page = usePage();
const items = ref([]);
let seq = 0;

function add(message, type = 'success') {
    if (!message) return;
    const id = ++seq;
    items.value.push({ id, message, type });
    setTimeout(() => remove(id), type === 'error' ? 7000 : 4500);
}

function remove(id) {
    items.value = items.value.filter((t) => t.id !== id);
}

let lastFlash = null;
watch(
    () => page.props.flash?.id,
    (id) => {
        if (!id || id === lastFlash) return;
        lastFlash = id;
        add(page.props.flash.success, 'success');
        add(page.props.flash.error, 'error');
    },
    { immediate: true },
);

// Error validasi tanpa field yang terlihat (mis. di modal yang tertutup) tetap diberi tahu.
watch(
    () => page.props.errors,
    (errors) => {
        if (errors && Object.keys(errors).length) add('Ada isian yang perlu diperbaiki.', 'error');
    },
);

const onToast = (event) => add(event.detail?.message, event.detail?.type);
onMounted(() => window.addEventListener('app-toast', onToast));
onBeforeUnmount(() => window.removeEventListener('app-toast', onToast));
</script>

<template>
    <div class="pointer-events-none fixed right-4 bottom-4 z-[100] flex w-[min(24rem,calc(100vw-2rem))] flex-col gap-2" aria-live="polite">
        <TransitionGroup enter-active-class="transition duration-200" enter-from-class="opacity-0 translate-y-2" leave-active-class="transition duration-150" leave-to-class="opacity-0">
            <div
                v-for="toast in items"
                :key="toast.id"
                :class="['pointer-events-auto flex items-start gap-3 rounded-xl border bg-card p-4 text-sm shadow-lg', toast.type === 'error' ? 'border-danger/40' : 'border-border']"
            >
                <span :class="['mt-1 size-2 shrink-0 rounded-full', toast.type === 'error' ? 'bg-danger' : toast.type === 'info' ? 'bg-accent' : 'bg-success']" />
                <p class="flex-1 text-fg">{{ toast.message }}</p>
                <button type="button" class="text-fg-subtle hover:text-fg" aria-label="Tutup" @click="remove(toast.id)">
                    <AppIcon name="x" class="size-4" />
                </button>
            </div>
        </TransitionGroup>
    </div>
</template>
