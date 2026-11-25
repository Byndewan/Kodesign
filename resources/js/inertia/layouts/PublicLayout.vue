<script setup>
// Layout halaman publik portal (mis. penawaran via link) — tanpa menu akun.
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AppIcon from '../components/AppIcon.vue';
import FlashToasts from '../components/FlashToasts.vue';

const page = usePage();
const toggleTheme = () => window.toggleTheme?.();
// Klien yang sedang login (mis. membuka penawaran dari portal) diarahkan kembali ke portal, bukan ke beranda situs.
const client = computed(() => page.props.auth?.client ?? null);
const homeUrl = computed(() => (client.value ? route('portal.dashboard') : page.props.site?.home));
</script>

<template>
    <div class="min-h-dvh bg-surface">
        <header class="border-b border-border bg-bg/85 backdrop-blur-lg">
            <div class="mx-auto flex h-16 max-w-4xl items-center gap-4 px-4 sm:px-6">
                <a :href="homeUrl" class="flex items-center gap-2">
                    <img v-if="page.props.site?.logo" :src="page.props.site.logo" :alt="page.props.site.name" class="h-7 w-auto" />
                    <span v-else class="text-lg font-bold tracking-[-0.04em]">{{ page.props.site?.name }}<span class="text-accent">.</span></span>
                </a>
                <div class="flex-1" />
                <a v-if="client" :href="route('portal.dashboard')" class="admin-btn admin-btn-secondary h-9 text-sm"><AppIcon name="user" class="size-4" /> {{ client.name }}</a>
                <button type="button" class="admin-icon-btn size-9" aria-label="Theme" @click="toggleTheme">
                    <AppIcon name="moon" class="size-[18px] dark:hidden" />
                    <AppIcon name="sun" class="hidden size-[18px] dark:block" />
                </button>
            </div>
        </header>
        <main class="mx-auto w-full max-w-4xl px-4 py-6 sm:px-6 sm:py-10">
            <slot />
        </main>
        <FlashToasts />
    </div>
</template>
