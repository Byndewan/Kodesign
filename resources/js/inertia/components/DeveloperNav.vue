<script setup>
// Judul + tab Mode Developer + kotak "cari kode error" + filter periode global (dipakai di semua halaman developer).
// Periode terakhir diingat browser lewat cookie "dev_period" sehingga server langsung memakainya saat tab dibuka.
// Cari kode, cek kesehatan, dan badge menu tidak mengikuti periode.
import { ref, watch } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import AppIcon from './AppIcon.vue';

const props = defineProps({
    title: { type: String, required: true },
    description: { type: String, default: '' },
    period: { type: Object, default: null },
});

const tabs = [
    { label: 'Ringkasan', icon: 'dashboard', route: 'app.developer.index' },
    { label: 'Error', icon: 'alert', route: 'app.developer.errors.*', href: 'app.developer.errors.index' },
    { label: 'Job gagal', icon: 'refresh', route: 'app.developer.jobs.*', href: 'app.developer.jobs.index' },
    { label: 'Email', icon: 'mail', route: 'app.developer.emails.*', href: 'app.developer.emails.index' },
    { label: 'Log', icon: 'list', route: 'app.developer.logs' },
];

const code = ref('');
const lookup = () => code.value.trim() && router.get(route('app.developer.lookup'), { code: code.value.trim() });

// ---------------------------------------------------------------- periode
const today = () => new Date().toLocaleDateString('sv-SE');
const custom = ref({ from: props.period?.from ?? today(), to: props.period?.to ?? today() });
const showCustom = ref(props.period?.key === 'custom');
watch(() => props.period, (p) => {
    showCustom.value = p?.key === 'custom';
    if (p?.key === 'custom') custom.value = { from: p.from, to: p.to };
});

const remember = (value) => {
    try {
        document.cookie = `dev_period=${encodeURIComponent(value)}; path=/; max-age=${60 * 60 * 24 * 365}; SameSite=Lax`;
    } catch {
        // Cookie diblokir: periode tetap berlaku lewat URL.
    }
};
// Periode yang datang dari tautan (mis. "Lihat semua") ikut diingat agar tab lain memakai periode yang sama.
// Pencarian kode di Log memakai "Semua" sementara, jadi tidak disimpan.
watch(() => props.period, (p) => {
    if (!p || new URLSearchParams(window.location.search).get('period') === null) return;
    if (route().current('app.developer.logs') && /^ERR-/i.test(new URLSearchParams(window.location.search).get('search') ?? '')) return;
    remember(p.key === 'custom' ? `custom:${p.from}:${p.to}` : p.key);
}, { immediate: true });

const apply = (key, from = null, to = null) => {
    remember(key === 'custom' ? `custom:${from}:${to}` : key);
    const query = Object.fromEntries(new URLSearchParams(window.location.search));
    delete query.page;
    delete query.from;
    delete query.to;
    router.get(window.location.pathname, { ...query, period: key, ...(key === 'custom' ? { from, to } : {}) }, { preserveScroll: true, preserveState: true, replace: true });
};

const choose = (key) => {
    if (key === 'custom') {
        showCustom.value = true;
        return;
    }
    showCustom.value = false;
    apply(key);
};
const applyCustom = () => custom.value.from && custom.value.to && apply('custom', custom.value.from, custom.value.to);
</script>

<template>
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div class="min-w-0">
            <p class="flex items-center gap-1.5 text-xs font-semibold tracking-wide text-accent uppercase"><AppIcon name="code" class="size-3.5" /> Mode Developer</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight">{{ title }}</h1>
            <p v-if="description" class="mt-1 text-sm text-fg-muted">{{ description }}</p>
        </div>
        <form class="flex w-full gap-2 lg:w-auto" @submit.prevent="lookup">
            <input v-model="code" type="text" class="admin-input font-mono uppercase lg:w-56" placeholder="ERR-2611-7KQ3P" aria-label="Kode error dari pengguna (tidak dibatasi periode)" autocomplete="off" />
            <button type="submit" class="admin-btn admin-btn-primary shrink-0"><AppIcon name="search" class="size-4" /> Cari kode</button>
        </form>
    </div>

    <nav class="-mx-1 mt-5 flex gap-1 overflow-x-auto border-b border-border px-1">
        <Link
            v-for="tab in tabs"
            :key="tab.label"
            :href="route(tab.href ?? tab.route)"
            :class="['-mb-px flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2.5 text-sm font-medium transition', route().current(tab.route) ? 'border-accent text-fg' : 'border-transparent text-fg-muted hover:text-fg']"
        >
            <AppIcon :name="tab.icon" class="size-4" /> {{ tab.label }}
        </Link>
    </nav>

    <div v-if="period" class="mt-4 flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
        <div class="flex items-center gap-2">
            <AppIcon name="calendar" class="size-4 shrink-0 text-fg-subtle" />
            <div class="-mx-1 flex gap-1 overflow-x-auto px-1" role="group" aria-label="Periode">
                <button
                    v-for="(label, key) in period.options"
                    :key="key"
                    type="button"
                    :aria-pressed="(key === 'custom' ? showCustom : !showCustom && period.key === key).toString()"
                    :class="['shrink-0 rounded-full border px-3 py-1 text-xs font-medium transition',
                             (key === 'custom' ? showCustom : !showCustom && period.key === key) ? 'border-accent bg-accent/10 text-fg' : 'border-border text-fg-muted hover:text-fg']"
                    @click="choose(key)"
                >{{ label }}</button>
            </div>
        </div>
        <form v-if="showCustom" class="flex flex-wrap items-center gap-2" @submit.prevent="applyCustom">
            <input v-model="custom.from" type="date" class="admin-input h-8 w-auto py-0 text-xs" aria-label="Dari tanggal" :max="custom.to || undefined" required />
            <span class="text-xs text-fg-subtle">s/d</span>
            <input v-model="custom.to" type="date" class="admin-input h-8 w-auto py-0 text-xs" aria-label="Sampai tanggal" :min="custom.from || undefined" required />
            <button type="submit" class="admin-btn admin-btn-ghost h-8 py-0 text-xs">Terapkan</button>
        </form>
        <p class="text-xs text-fg-subtle sm:ml-auto">Menampilkan: <span class="font-medium text-fg-muted">{{ period.label }}</span></p>
    </div>
</template>
