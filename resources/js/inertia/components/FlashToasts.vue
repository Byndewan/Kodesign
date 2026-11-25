<script setup>
// Notifikasi (toast) untuk semua area Inertia: panel tim, CMS, portal klien, halaman publik.
// Sumber: flash session setelah aksi, error validasi, dan event window 'app-toast' (realtime/JS).
// Tampil di ATAS TENGAH agar langsung tertangkap mata; berhenti sementara saat disorot kursor.
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AppIcon from './AppIcon.vue';
import ErrorReference from './ErrorReference.vue';
import { t } from '../lib/i18n';

const page = usePage();
const items = ref([]);
const MAX_VISIBLE = 4;
let seq = 0;

// Portal klien memakai bahasa klien; panel tim berbahasa Indonesia.
const label = (key, fallback) => {
    const value = t(`dialog.${key}`);
    return value === `dialog.${key}` ? fallback : value;
};

const TONES = {
    success: { icon: 'check-circle', title: () => label('success', 'Berhasil'), box: 'border-success/40', badge: 'bg-success/15 text-success', bar: 'bg-success' },
    error: { icon: 'alert', title: () => label('error', 'Gagal'), box: 'border-danger/50', badge: 'bg-danger/15 text-danger', bar: 'bg-danger' },
    info: { icon: 'bell', title: () => label('info', 'Info'), box: 'border-accent/40', badge: 'bg-accent/15 text-accent', bar: 'bg-accent' },
};
const tone = (type) => TONES[type] ?? TONES.info;

/** reference = error teknis berkode: tetap tampil sampai ditutup agar kodenya sempat disalin. */
function add(message, type = 'success', reference = null) {
    if (!message) return;
    // Pesan yang sama berturut-turut (mis. dari flash + realtime) cukup sekali.
    if (!reference && items.value.some((item) => item.message === message && item.type === type)) return;

    const duration = reference ? null : type === 'error' ? 9000 : 6000;
    const item = { id: ++seq, message, type, reference, duration, remaining: duration, start: 0, timer: null, paused: false };
    items.value.push(item);
    while (items.value.length > MAX_VISIBLE) remove(items.value[0].id);
    resume(item);
}

function remove(id) {
    const item = items.value.find((i) => i.id === id);
    if (item) clearTimeout(item.timer);
    items.value = items.value.filter((i) => i.id !== id);
}

function pause(item) {
    if (item.paused) return;
    clearTimeout(item.timer);
    item.remaining = Math.max(item.remaining - (Date.now() - item.start), 0);
    item.paused = true;
}

function resume(item) {
    item.paused = false;
    if (item.duration === null) return; // notifikasi berkode tidak hilang sendiri
    item.start = Date.now();
    item.timer = setTimeout(() => remove(item.id), item.remaining);
}

let lastFlash = null;
watch(
    () => page.props.flash?.id,
    (id) => {
        if (!id || id === lastFlash) return;
        lastFlash = id;
        add(page.props.flash.success, 'success');
        add(page.props.flash.error, 'error', page.props.flash.error_ref);
    },
    { immediate: true },
);

// Error validasi tanpa field yang terlihat (mis. di modal yang tertutup) tetap diberi tahu.
watch(
    () => page.props.errors,
    (errors) => {
        if (errors && Object.keys(errors).length) add(label('fix_errors', 'Ada isian yang perlu diperbaiki. Cek kolom yang ditandai merah.'), 'error');
    },
);

const onToast = (event) => add(event.detail?.message, event.detail?.type, event.detail?.reference ?? null);
onMounted(() => window.addEventListener('app-toast', onToast));
onBeforeUnmount(() => {
    window.removeEventListener('app-toast', onToast);
    items.value.forEach((item) => clearTimeout(item.timer));
});
</script>

<template>
    <div class="pointer-events-none fixed inset-x-0 top-3 z-[100] flex flex-col items-center gap-2.5 px-3 sm:top-5">
        <TransitionGroup
            enter-active-class="transition duration-300 ease-out motion-reduce:transition-none"
            enter-from-class="-translate-y-4 scale-95 opacity-0"
            leave-active-class="transition duration-200 ease-in motion-reduce:transition-none"
            leave-to-class="-translate-y-2 opacity-0"
            move-class="transition duration-300"
        >
            <div
                v-for="toast in items"
                :key="toast.id"
                :role="toast.type === 'error' ? 'alert' : 'status'"
                :aria-live="toast.type === 'error' ? 'assertive' : 'polite'"
                :class="['pointer-events-auto relative w-full max-w-md overflow-hidden rounded-2xl border-2 bg-card shadow-2xl shadow-black/15', tone(toast.type).box]"
                @mouseenter="pause(toast)"
                @mouseleave="resume(toast)"
                @focusin="pause(toast)"
                @focusout="resume(toast)"
            >
                <div class="flex items-start gap-3 p-4">
                    <span :class="['flex size-9 shrink-0 items-center justify-center rounded-full', tone(toast.type).badge]">
                        <AppIcon :name="tone(toast.type).icon" class="size-5" />
                    </span>
                    <div class="min-w-0 flex-1 pt-0.5">
                        <p class="text-sm font-semibold text-fg">{{ tone(toast.type).title() }}</p>
                        <p class="mt-0.5 text-sm break-words text-fg-muted">{{ toast.message }}</p>
                        <ErrorReference v-if="toast.reference" :reference="toast.reference" class="mt-3" />
                    </div>
                    <button type="button" class="admin-icon-btn -mt-1 -mr-1" :aria-label="label('close', 'Tutup')" @click="remove(toast.id)">
                        <AppIcon name="x" class="size-4" />
                    </button>
                </div>
                <!-- Sisa waktu tampil; berhenti saat disorot. -->
                <span
                    v-if="toast.duration"
                    :class="['toast-progress absolute bottom-0 left-0 h-1 w-full origin-left', tone(toast.type).bar]"
                    :style="{ animationDuration: `${toast.duration}ms`, animationPlayState: toast.paused ? 'paused' : 'running' }"
                />
            </div>
        </TransitionGroup>
    </div>
</template>

<style>
.toast-progress {
    animation-name: toast-progress;
    animation-timing-function: linear;
    animation-fill-mode: forwards;
}

@keyframes toast-progress {
    from {
        transform: scaleX(1);
    }
    to {
        transform: scaleX(0);
    }
}

@media (prefers-reduced-motion: reduce) {
    .toast-progress {
        animation: none;
    }
}
</style>
