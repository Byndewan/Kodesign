<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';
import { date, money } from '../../../lib/format';
import { listen, reloadSoon } from '../../../lib/realtime';

const props = defineProps({ invoices: Object, stats: Object, filter: String, search: String });

const filters = [
    { value: 'open', label: 'Belum lunas' },
    { value: 'overdue', label: 'Lewat jatuh tempo' },
    { value: 'draft', label: 'Draf' },
    { value: 'paid', label: 'Lunas' },
    { value: 'void', label: 'Dibatalkan' },
    { value: 'all', label: 'Semua' },
];

const q = ref(props.search ?? '');
const status = ref(props.filter ?? 'open');
let timer;
const apply = () => router.get(route('app.invoices.index'), { status: status.value, ...(q.value ? { q: q.value } : {}) }, { preserveState: true, replace: true });
watch(q, () => { clearTimeout(timer); timer = setTimeout(apply, 300); });
watch(status, apply);

let stop = () => {};
onMounted(() => (stop = listen('admin', '.billing.changed', () => reloadSoon(['invoices', 'stats']))));
onBeforeUnmount(() => stop());
</script>

<template>
    <Head title="Invoice" />

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Invoice</h1>
            <p class="mt-1 text-sm text-fg-muted">Tagihan ke klien. Pembayaran manual (transfer, e-wallet, QRIS) diverifikasi dari bukti transfer.</p>
        </div>
        <Link :href="route('app.invoices.create')" class="admin-btn admin-btn-primary"><AppIcon name="plus" class="size-4" /> Invoice baru</Link>
    </div>

    <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="admin-card p-4">
            <p class="text-xs text-fg-muted">Belum dibayar</p>
            <p class="mt-1 text-xl font-semibold tabular-nums">{{ money(stats.outstanding) }}</p>
            <p class="text-xs text-fg-subtle">{{ stats.outstanding_count }} invoice</p>
        </div>
        <div class="admin-card p-4" :class="{ 'border-danger/40': stats.overdue_count }">
            <p class="text-xs text-fg-muted">Lewat jatuh tempo</p>
            <p class="mt-1 text-xl font-semibold tabular-nums" :class="{ 'text-danger': stats.overdue_count }">{{ money(stats.overdue) }}</p>
            <p class="text-xs text-fg-subtle">{{ stats.overdue_count }} invoice</p>
        </div>
        <div class="admin-card p-4">
            <p class="text-xs text-fg-muted">Diterima bulan ini</p>
            <p class="mt-1 text-xl font-semibold text-success tabular-nums">{{ money(stats.paid_this_month) }}</p>
        </div>
        <Link :href="route('app.payments.index')" class="admin-card p-4 transition hover:border-border-strong" :class="{ 'border-warning/50': stats.pending_payments }">
            <p class="text-xs text-fg-muted">Bukti bayar menunggu verifikasi</p>
            <p class="mt-1 text-xl font-semibold tabular-nums">{{ stats.pending_payments }}</p>
            <p class="text-xs text-accent">Buka antrean →</p>
        </Link>
    </div>

    <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="flex gap-1 overflow-x-auto rounded-lg bg-surface p-1">
            <button v-for="f in filters" :key="f.value" type="button" class="shrink-0 rounded-md px-3 py-1.5 text-sm font-medium transition"
                    :class="status === f.value ? 'bg-card text-fg shadow-sm' : 'text-fg-muted hover:text-fg'" @click="status = f.value">{{ f.label }}</button>
        </div>
        <div class="relative w-full sm:ml-auto sm:w-72">
            <AppIcon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-fg-subtle" />
            <input v-model="q" type="search" placeholder="Cari nomor, judul, klien…" class="admin-input pl-9" />
        </div>
    </div>

    <div class="admin-card mt-4 overflow-hidden">
        <div v-if="invoices.data.length" class="divide-y divide-border">
            <Link v-for="inv in invoices.data" :key="inv.id" :href="route('app.invoices.show', inv.id)" prefetch
                  class="flex flex-col gap-2 px-4 py-3 transition hover:bg-surface/60 sm:flex-row sm:items-center sm:gap-4">
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <span class="text-sm font-semibold tabular-nums">{{ inv.number }}</span>
                        <StatusBadge :status="inv.status" />
                        <span v-if="inv.pending_payments" class="inline-flex items-center gap-1 rounded-full bg-warning/15 px-2 py-0.5 text-[11px] font-semibold text-warning"><AppIcon name="clock" class="size-3" /> {{ inv.pending_payments }} bukti baru</span>
                    </div>
                    <p class="mt-0.5 truncate text-sm">{{ inv.title }}</p>
                    <p class="truncate text-xs text-fg-muted">{{ inv.client?.company || inv.client?.name }}<template v-if="inv.project"> · {{ inv.project.code }}</template></p>
                </div>
                <div class="flex items-center justify-between gap-6 text-sm sm:justify-end">
                    <div class="text-xs text-fg-muted sm:text-right">
                        <p>Jatuh tempo</p>
                        <p class="font-medium" :class="inv.overdue ? 'text-danger' : 'text-fg'">{{ date(inv.due_date) }}</p>
                    </div>
                    <div class="text-right">
                        <p class="font-semibold tabular-nums">{{ money(inv.total) }}</p>
                        <p v-if="inv.amount_paid > 0 && inv.balance > 0" class="text-xs text-fg-muted tabular-nums">sisa {{ money(inv.balance) }}</p>
                    </div>
                </div>
            </Link>
        </div>
        <EmptyState v-else icon="receipt" title="Tidak ada invoice" text="Buat invoice dari project (termin) atau dari penawaran yang sudah diterima." />
    </div>
    <Pagination :paginator="invoices" />
</template>
