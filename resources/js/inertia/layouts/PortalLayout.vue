<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AppIcon from '../components/AppIcon.vue';
import FlashToasts from '../components/FlashToasts.vue';
import { initials } from '../lib/format';
import { listen } from '../lib/realtime';
import { t } from '../lib/i18n';

const page = usePage();
const menu = ref(false);
const client = computed(() => page.props.auth?.client);

watch(() => page.url, () => (menu.value = false));

const logout = () => router.post(route('portal.logout'));

// Developer sedang "Lihat sebagai klien" (hanya-baca).
const viewAs = computed(() => page.props.viewAs);
const stopViewAs = () => router.post(route('portal.view-as.stop'));

// Tagihan baru / pembayaran diterima → toast di halaman portal mana pun.
let stop = () => {};
onMounted(() => {
    if (!client.value || viewAs.value) return;
    stop = listen(`client.${client.value.id}`, '.billing.changed', (e) => {
        if (e.client_message) window.dispatchEvent(new CustomEvent('app-toast', { detail: { message: e.client_message, type: 'info' } }));
    });
});
onBeforeUnmount(() => stop());
const toggleTheme = () => window.toggleTheme?.();
</script>

<template>
    <div class="min-h-dvh bg-surface">
        <header class="sticky top-0 z-30 border-b border-border bg-bg/85 backdrop-blur-lg">
            <div v-if="viewAs" class="bg-warning text-sm text-black" role="status">
                <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-x-4 gap-y-1 px-4 py-2 sm:px-6">
                    <p class="flex items-center gap-2"><AppIcon name="eye" class="size-4 shrink-0" /> <span>Lihat sebagai klien: <strong>{{ viewAs.client }}</strong> · hanya-baca, semua aksi diblokir · tercatat di riwayat klien</span></p>
                    <button type="button" class="rounded-full bg-black/85 px-3 py-1 text-xs font-semibold text-white hover:bg-black" @click="stopViewAs">Selesai</button>
                </div>
            </div>
            <div class="mx-auto flex h-16 max-w-6xl items-center gap-4 px-4 sm:px-6">
                <Link :href="route('portal.dashboard')" class="flex items-center gap-2">
                    <img v-if="page.props.site?.logo" :src="page.props.site.logo" :alt="page.props.site.name" class="h-7 w-auto" />
                    <span v-else class="text-lg font-bold tracking-[-0.04em]">{{ page.props.site?.name }}<span class="text-accent">.</span></span>
                </Link>
                <span class="hidden rounded-md bg-surface-2 px-1.5 py-0.5 text-[10px] font-semibold tracking-wider text-fg-muted uppercase sm:inline">Portal</span>

                <nav class="ml-4 hidden items-center gap-1 sm:flex">
                    <Link :href="route('portal.dashboard')" prefetch class="rounded-lg px-3 py-1.5 text-sm font-medium text-fg-muted transition hover:bg-surface hover:text-fg"
                          :class="{ 'bg-surface text-fg': route().current('portal.dashboard') || route().current('portal.projects.*') }">
                        {{ t('nav.dashboard') }}
                    </Link>
                    <Link :href="route('portal.billing')" prefetch class="rounded-lg px-3 py-1.5 text-sm font-medium text-fg-muted transition hover:bg-surface hover:text-fg"
                          :class="{ 'bg-surface text-fg': route().current('portal.billing') || route().current('portal.invoices.*') }">
                        {{ t('nav.invoices') }}
                    </Link>
                    <Link :href="route('portal.profile')" prefetch class="rounded-lg px-3 py-1.5 text-sm font-medium text-fg-muted transition hover:bg-surface hover:text-fg"
                          :class="{ 'bg-surface text-fg': route().current('portal.profile') }">
                        {{ t('nav.profile') }}
                    </Link>
                </nav>

                <div class="flex-1" />

                <button type="button" class="admin-icon-btn size-9" :aria-label="'Theme'" @click="toggleTheme">
                    <AppIcon name="moon" class="size-[18px] dark:hidden" />
                    <AppIcon name="sun" class="hidden size-[18px] dark:block" />
                </button>

                <div class="relative">
                    <button type="button" class="flex items-center gap-2 rounded-full py-1 pr-2 pl-1 text-sm hover:bg-surface" :aria-expanded="menu" @click="menu = !menu">
                        <span class="inline-flex size-8 items-center justify-center rounded-full bg-accent text-xs font-semibold text-accent-fg">{{ initials(client?.name) }}</span>
                        <span class="hidden max-w-40 truncate font-medium sm:inline">{{ client?.name }}</span>
                        <AppIcon name="chevron-down" class="size-4 text-fg-subtle" />
                    </button>
                    <div v-if="menu" class="absolute top-full right-0 z-10 mt-2 w-56 rounded-xl border border-border bg-card p-1 shadow-lg" @mouseleave="menu = false">
                        <p class="truncate px-3 pt-2 pb-1 text-xs text-fg-subtle">{{ client?.email }}</p>
                        <Link :href="route('portal.dashboard')" class="admin-nav-link sm:hidden"><AppIcon name="dashboard" class="size-4" /> {{ t('nav.dashboard') }}</Link>
                        <Link :href="route('portal.billing')" class="admin-nav-link sm:hidden"><AppIcon name="receipt" class="size-4" /> {{ t('nav.invoices') }}</Link>
                        <Link :href="route('portal.profile')" class="admin-nav-link"><AppIcon name="user" class="size-4" /> {{ t('nav.profile') }}</Link>
                        <a :href="page.props.site?.home" class="admin-nav-link"><AppIcon name="external" class="size-4" /> {{ t('nav.website') }}</a>
                        <button v-if="!viewAs" type="button" class="admin-nav-link w-full" @click="logout"><AppIcon name="log-out" class="size-4" /> {{ t('nav.logout') }}</button>
                    </div>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full max-w-6xl px-4 py-6 sm:px-6 sm:py-10">
            <slot />
        </main>

        <FlashToasts />
    </div>
</template>
