<script setup>
// Halaman error untuk portal & panel. Tanpa layout agar tetap tampil walau data lain
// (menu, akun) gagal dimuat. Teks & tautan disiapkan server sesuai bahasa pengguna.
// reference = error teknis (5xx) berkode; 4xx (tidak ditemukan, akses ditolak, …) tanpa kode.
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import AppIcon from '../components/AppIcon.vue';
import ErrorReference from '../components/ErrorReference.vue';

const props = defineProps({
    status: Number,
    title: String,
    text: String,
    retry: { type: String, default: null },
    home: Object,
    reference: { type: Object, default: null },
});

const look = computed(() => ({
    403: { icon: 'lock', tone: 'bg-warning/15 text-warning' },
    404: { icon: 'compass', tone: 'bg-accent/10 text-accent' },
    413: { icon: 'upload', tone: 'bg-warning/15 text-warning' },
    419: { icon: 'clock', tone: 'bg-warning/15 text-warning' },
    429: { icon: 'clock', tone: 'bg-warning/15 text-warning' },
})[props.status] ?? { icon: 'alert', tone: 'bg-danger/10 text-danger' });

// Muat ulang penuh: halaman yang gagal diminta lagi dari awal.
const reload = () => window.location.reload();
</script>

<template>
    <Head :title="title" />

    <main class="flex min-h-dvh items-center justify-center bg-bg px-4 py-12 text-fg">
        <div class="w-full max-w-lg rounded-2xl border border-border bg-card p-6 shadow-sm sm:p-8">
            <span :class="['flex size-14 items-center justify-center rounded-full', look.tone]">
                <AppIcon :name="look.icon" class="size-7" />
            </span>
            <p class="mt-5 text-xs font-semibold tracking-[0.2em] text-fg-subtle tabular-nums">{{ status }}</p>
            <h1 class="mt-1 text-xl font-semibold tracking-tight text-balance sm:text-2xl">{{ title }}</h1>
            <p class="mt-2 text-sm text-pretty text-fg-muted sm:text-base">{{ text }}</p>

            <ErrorReference v-if="reference" :reference="reference" large class="mt-6 rounded-xl border border-border bg-surface/50 p-4" />

            <div class="mt-6 flex flex-wrap gap-2 border-t border-border pt-5">
                <button v-if="retry" type="button" class="admin-btn admin-btn-primary" @click="reload"><AppIcon name="refresh" class="size-4" /> {{ retry }}</button>
                <a :href="home.url" :class="['admin-btn', retry ? 'admin-btn-ghost' : 'admin-btn-primary']"><AppIcon name="arrow-left" class="size-4" /> {{ home.label }}</a>
            </div>
        </div>
    </main>
</template>
