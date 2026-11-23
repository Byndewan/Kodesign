<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';
import { date, money } from '../../../lib/format';
import { listen, reloadSoon } from '../../../lib/realtime';

const props = defineProps({ quotes: Object, filter: String, search: String, statuses: Array, stats: Object });

const q = ref(props.search ?? '');
const status = ref(props.filter ?? 'all');
let timer;
const apply = () => router.get(route('app.quotes.index'), { status: status.value, ...(q.value ? { q: q.value } : {}) }, { preserveState: true, replace: true });
watch(q, () => { clearTimeout(timer); timer = setTimeout(apply, 300); });
watch(status, apply);

let stop = () => {};
onMounted(() => (stop = listen('admin', '.billing.changed', () => reloadSoon(['quotes', 'stats']))));
onBeforeUnmount(() => stop());
</script>

<template>
    <Head title="Penawaran" />

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Penawaran</h1>
            <p class="mt-1 text-sm text-fg-muted">Kirim penawaran ke lead atau klien. Mereka bisa menerima/menolak lewat link tanpa login.</p>
        </div>
        <Link :href="route('app.quotes.create')" class="admin-btn admin-btn-primary"><AppIcon name="plus" class="size-4" /> Penawaran baru</Link>
    </div>

    <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3">
        <div class="admin-card p-4"><p class="text-xs text-fg-muted">Menunggu tanggapan</p><p class="mt-1 text-xl font-semibold tabular-nums">{{ money(stats.open) }}</p><p class="text-xs text-fg-subtle">{{ stats.open_count }} penawaran</p></div>
        <div class="admin-card p-4"><p class="text-xs text-fg-muted">Diterima bulan ini</p><p class="mt-1 text-xl font-semibold text-success tabular-nums">{{ money(stats.accepted_month) }}</p></div>
    </div>

    <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center">
        <select v-model="status" class="admin-input sm:w-56">
            <option value="all">Semua status</option>
            <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
        </select>
        <div class="relative w-full sm:w-72">
            <AppIcon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-fg-subtle" />
            <input v-model="q" type="search" placeholder="Cari nomor, judul, penerima…" class="admin-input pl-9" />
        </div>
    </div>

    <div class="admin-card mt-4 overflow-hidden">
        <div v-if="quotes.data.length" class="divide-y divide-border">
            <Link v-for="quote in quotes.data" :key="quote.id" :href="route('app.quotes.show', quote.id)" prefetch
                  class="flex flex-col gap-2 px-4 py-3 transition hover:bg-surface/60 sm:flex-row sm:items-center sm:gap-4">
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <span class="text-sm font-semibold tabular-nums">{{ quote.number }}</span>
                        <StatusBadge :status="quote.status" />
                        <span v-if="quote.viewed_at && quote.status.value === 'sent'" class="text-[11px] text-fg-subtle"><AppIcon name="eye" class="inline size-3" /> dilihat</span>
                    </div>
                    <p class="mt-0.5 truncate text-sm">{{ quote.title }}</p>
                    <p class="truncate text-xs text-fg-muted">{{ quote.recipient_company || quote.recipient_name }}<template v-if="quote.lead && !quote.client"> · lead</template></p>
                </div>
                <div class="flex items-center justify-between gap-6 sm:justify-end">
                    <p v-if="quote.valid_until" class="text-xs text-fg-muted">s/d {{ date(quote.valid_until) }}</p>
                    <p class="font-semibold tabular-nums">{{ money(quote.total) }}</p>
                </div>
            </Link>
        </div>
        <EmptyState v-else icon="file-text" title="Belum ada penawaran" text="Buat penawaran dari halaman lead (Pipeline) atau langsung dari sini." />
    </div>
    <Pagination :paginator="quotes" />
</template>
