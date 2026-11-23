<script setup>
import { onBeforeUnmount, onMounted } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import MonthlyChart from '../../../components/MonthlyChart.vue';
import { date, money } from '../../../lib/format';
import { listen, reloadSoon } from '../../../lib/realtime';

const props = defineProps({
    cash: Array, totalCash: Number, month: Object, lastMonth: Object, year: Object,
    receivable: Number, taxPayable: Number, monthly: Array, topExpenses: Array,
    taxDue: Array, taxUnrecorded: String, recent: Array,
});

const delta = (now, before) => {
    if (!before) return null;
    return Math.round(((now - before) / Math.abs(before)) * 100);
};

let stop = () => {};
onMounted(() => (stop = listen('admin', '.billing.changed', () => reloadSoon(['cash', 'totalCash', 'month', 'year', 'receivable', 'monthly', 'recent']))));
onBeforeUnmount(() => stop());
</script>

<template>
    <Head title="Keuangan" />

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Keuangan</h1>
            <p class="mt-1 text-sm text-fg-muted">Dari jurnal otomatis (invoice, pembayaran, pengeluaran, pajak) dan jurnal manual.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <Link :href="route('app.accounting.reports')" class="admin-btn admin-btn-ghost"><AppIcon name="chart" class="size-4" /> Laporan</Link>
            <Link :href="route('app.accounting.expenses.index', { new: 1 })" class="admin-btn admin-btn-primary"><AppIcon name="plus" class="size-4" /> Pengeluaran</Link>
        </div>
    </div>

    <!-- Pengingat pajak -->
    <div v-if="taxUnrecorded || taxDue.length" class="mt-5 space-y-2">
        <Link v-if="taxUnrecorded" :href="route('app.accounting.tax')" class="flex items-center gap-3 rounded-xl border border-warning/50 bg-warning/5 p-3 text-sm hover:bg-warning/10">
            <AppIcon name="alert" class="size-4 shrink-0 text-warning" /> PPh Final {{ taxUnrecorded }} belum dicatat. <span class="ml-auto font-medium text-accent">Catat →</span>
        </Link>
        <Link v-for="t in taxDue" :key="t.label" :href="route('app.accounting.tax')" class="flex items-center gap-3 rounded-xl border p-3 text-sm"
              :class="t.overdue ? 'border-danger/40 bg-danger/5' : 'border-border bg-card'">
            <AppIcon name="clock" class="size-4 shrink-0" :class="t.overdue ? 'text-danger' : 'text-fg-muted'" />
            PPh Final {{ t.label }}: setor {{ money(t.amount) }} paling lambat {{ date(t.due_date) }}
            <span class="ml-auto font-medium text-accent">Setor →</span>
        </Link>
    </div>

    <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="admin-card p-4">
            <p class="text-xs text-fg-muted">Kas & bank</p>
            <p class="mt-1 text-xl font-semibold tabular-nums">{{ money(totalCash) }}</p>
        </div>
        <div class="admin-card p-4">
            <p class="text-xs text-fg-muted">Pendapatan bulan ini</p>
            <p class="mt-1 text-xl font-semibold tabular-nums">{{ money(month.revenue) }}</p>
            <p v-if="delta(month.revenue, lastMonth.revenue) !== null" class="text-xs" :class="delta(month.revenue, lastMonth.revenue) >= 0 ? 'text-success' : 'text-danger'">
                {{ delta(month.revenue, lastMonth.revenue) >= 0 ? '▲' : '▼' }} {{ Math.abs(delta(month.revenue, lastMonth.revenue)) }}% vs bulan lalu
            </p>
        </div>
        <div class="admin-card p-4">
            <p class="text-xs text-fg-muted">Beban bulan ini</p>
            <p class="mt-1 text-xl font-semibold tabular-nums">{{ money(month.expense) }}</p>
        </div>
        <div class="admin-card p-4">
            <p class="text-xs text-fg-muted">Laba bulan ini</p>
            <p class="mt-1 text-xl font-semibold tabular-nums" :class="{ 'text-danger': month.net < 0 }">{{ money(month.net) }}</p>
            <p class="text-xs text-fg-subtle">Tahun ini {{ money(year.net) }}</p>
        </div>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="admin-card p-5 lg:col-span-2">
            <h2 class="mb-4 font-semibold">Pendapatan & beban — 12 bulan</h2>
            <MonthlyChart :data="monthly" />
        </section>

        <div class="space-y-6">
            <section class="admin-card p-5">
                <h2 class="font-semibold">Saldo kas & bank</h2>
                <ul class="mt-3 space-y-2 text-sm">
                    <li v-for="c in cash" :key="c.id">
                        <Link :href="route('app.accounting.ledger', { account: c.id })" class="flex items-center justify-between gap-3 rounded-lg px-2 py-1.5 hover:bg-surface">
                            <span class="truncate">{{ c.name }}</span>
                            <span class="font-medium tabular-nums" :class="{ 'text-danger': c.balance < 0 }">{{ money(c.balance) }}</span>
                        </Link>
                    </li>
                </ul>
            </section>
            <section class="admin-card space-y-2 p-5 text-sm">
                <Link :href="route('app.invoices.index')" class="flex justify-between rounded-lg px-2 py-1.5 hover:bg-surface"><span class="text-fg-muted">Piutang (invoice belum dibayar)</span><span class="font-medium tabular-nums">{{ money(receivable) }}</span></Link>
                <Link :href="route('app.accounting.tax')" class="flex justify-between rounded-lg px-2 py-1.5 hover:bg-surface"><span class="text-fg-muted">Utang PPh Final</span><span class="font-medium tabular-nums">{{ money(taxPayable) }}</span></Link>
            </section>
        </div>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="admin-card p-5">
            <h2 class="font-semibold">Beban terbesar bulan ini</h2>
            <ul v-if="topExpenses.length" class="mt-3 space-y-3 text-sm">
                <li v-for="e in topExpenses" :key="e.id">
                    <div class="flex justify-between gap-3"><span class="truncate">{{ e.name }}</span><span class="tabular-nums">{{ money(e.balance) }}</span></div>
                    <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-surface"><div class="h-full rounded-full bg-fg-subtle" :style="{ width: `${(e.balance / topExpenses[0].balance) * 100}%` }" /></div>
                </li>
            </ul>
            <p v-else class="mt-2 text-sm text-fg-muted">Belum ada beban bulan ini.</p>
        </section>

        <section class="admin-card p-5 lg:col-span-2">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold">Jurnal terbaru</h2>
                <Link :href="route('app.accounting.journals.index')" class="text-sm text-accent">Semua →</Link>
            </div>
            <ul class="mt-3 divide-y divide-border text-sm">
                <li v-for="e in recent" :key="e.id" class="flex items-center gap-3 py-2">
                    <span class="w-20 shrink-0 text-xs text-fg-subtle">{{ date(e.date, { day: 'numeric', month: 'short' }) }}</span>
                    <span class="min-w-0 flex-1 truncate" :class="{ 'text-fg-muted line-through': e.reversed }">{{ e.description }}</span>
                    <span class="font-medium tabular-nums">{{ money(e.total) }}</span>
                </li>
                <li v-if="!recent.length" class="py-4 text-center text-fg-muted">Belum ada jurnal.</li>
            </ul>
        </section>
    </div>
</template>
