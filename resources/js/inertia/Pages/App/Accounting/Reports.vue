<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import FormField from '../../../components/FormField.vue';
import { date, money } from '../../../lib/format';

const props = defineProps({ type: String, from: String, to: String, project: Number, projects: Array, report: [Object, Array] });

const tabs = [
    { key: 'pl', label: 'Laba rugi' },
    { key: 'bs', label: 'Neraca' },
    { key: 'tb', label: 'Neraca saldo' },
    { key: 'projects', label: 'Laba per project' },
];
const filter = ref({ from: props.from, to: props.to, project: props.project });
const params = (type = props.type) => ({ type, from: filter.value.from, to: filter.value.to, ...(type === 'pl' && filter.value.project ? { project: filter.value.project } : {}) });
const go = (type = props.type) => router.get(route('app.accounting.reports'), params(type), { preserveState: true, replace: true });

// Preset periode cepat.
const iso = (d) => d.toLocaleDateString('sv-SE');
const presets = computed(() => {
    const now = new Date();
    return [
        { label: 'Bulan ini', from: iso(new Date(now.getFullYear(), now.getMonth(), 1)), to: iso(now) },
        { label: 'Bulan lalu', from: iso(new Date(now.getFullYear(), now.getMonth() - 1, 1)), to: iso(new Date(now.getFullYear(), now.getMonth(), 0)) },
        { label: 'Tahun ini', from: iso(new Date(now.getFullYear(), 0, 1)), to: iso(now) },
        { label: 'Tahun lalu', from: iso(new Date(now.getFullYear() - 1, 0, 1)), to: iso(new Date(now.getFullYear() - 1, 11, 31)) },
    ];
});
const preset = (p) => {
    filter.value.from = p.from;
    filter.value.to = p.to;
    go();
};
const projectOptions = computed(() => props.projects.map((p) => ({ value: p.id, label: `${p.code} — ${p.title}` })));
const ledgerLink = (id) => route('app.accounting.ledger', { account: id, from: filter.value.from, to: filter.value.to });
</script>

<template>
    <Head title="Laporan keuangan" />

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <h1 class="text-2xl font-semibold tracking-tight">Laporan keuangan</h1>
        <a :href="route('app.accounting.export', params())" class="admin-btn admin-btn-ghost"><AppIcon name="download" class="size-4" /> Ekspor CSV</a>
    </div>

    <div class="mt-6 flex gap-1 overflow-x-auto rounded-lg bg-surface p-1 sm:w-fit">
        <button v-for="t in tabs" :key="t.key" type="button" class="shrink-0 rounded-md px-3 py-1.5 text-sm font-medium transition"
                :class="type === t.key ? 'bg-card text-fg shadow-sm' : 'text-fg-muted hover:text-fg'" @click="go(t.key)">{{ t.label }}</button>
    </div>

    <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end">
        <FormField v-if="type !== 'bs'" v-model="filter.from" type="date" label="Dari" class="sm:w-40" />
        <FormField v-model="filter.to" type="date" :label="type === 'bs' ? 'Per tanggal' : 'Sampai'" class="sm:w-40" />
        <FormField v-if="type === 'pl'" v-model="filter.project" type="select" label="Project" :options="projectOptions" empty-option="Semua (perusahaan)" class="sm:w-64" />
        <button type="button" class="admin-btn admin-btn-ghost" @click="go()">Terapkan</button>
        <div v-if="type !== 'bs'" class="flex flex-wrap gap-1 sm:ml-auto">
            <button v-for="p in presets" :key="p.label" type="button" class="rounded-md px-2 py-1 text-xs text-fg-muted hover:bg-surface hover:text-fg" @click="preset(p)">{{ p.label }}</button>
        </div>
    </div>

    <!-- ============ LABA RUGI ============ -->
    <section v-if="type === 'pl'" class="admin-card mt-4 max-w-3xl p-5 sm:p-6">
        <p class="text-sm text-fg-muted">{{ date(from) }} – {{ date(to) }}</p>
        <h2 class="mt-4 text-xs font-semibold tracking-wide text-fg-subtle uppercase">Pendapatan</h2>
        <div v-for="r in report.revenue" :key="r.id" class="flex justify-between border-b border-border/60 py-2 text-sm">
            <Link :href="ledgerLink(r.id)" class="hover:underline">{{ r.code }} · {{ r.name }}</Link><span class="tabular-nums">{{ money(r.balance) }}</span>
        </div>
        <div class="flex justify-between py-2 font-medium"><span>Total pendapatan</span><span class="tabular-nums">{{ money(report.total_revenue) }}</span></div>

        <h2 class="mt-6 text-xs font-semibold tracking-wide text-fg-subtle uppercase">Beban</h2>
        <div v-for="r in report.expense" :key="r.id" class="flex justify-between border-b border-border/60 py-2 text-sm">
            <Link :href="ledgerLink(r.id)" class="hover:underline">{{ r.code }} · {{ r.name }}</Link><span class="tabular-nums">{{ money(r.balance) }}</span>
        </div>
        <div class="flex justify-between py-2 font-medium"><span>Total beban</span><span class="tabular-nums">{{ money(report.total_expense) }}</span></div>

        <div class="mt-4 flex justify-between rounded-lg bg-surface px-3 py-3 text-lg font-semibold">
            <span>Laba bersih</span><span class="tabular-nums" :class="{ 'text-danger': report.net < 0 }">{{ money(report.net) }}</span>
        </div>
    </section>

    <!-- ============ NERACA ============ -->
    <section v-else-if="type === 'bs'" class="mt-4 grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="admin-card p-5">
            <h2 class="text-xs font-semibold tracking-wide text-fg-subtle uppercase">Aset</h2>
            <div v-for="r in report.assets" :key="r.id" class="flex justify-between border-b border-border/60 py-2 text-sm">
                <Link :href="ledgerLink(r.id)" class="hover:underline">{{ r.code }} · {{ r.name }}</Link><span class="tabular-nums">{{ money(r.balance) }}</span>
            </div>
            <div class="mt-2 flex justify-between rounded-lg bg-surface px-3 py-2 font-semibold"><span>Total aset</span><span class="tabular-nums">{{ money(report.total_assets) }}</span></div>
        </div>
        <div class="admin-card p-5">
            <h2 class="text-xs font-semibold tracking-wide text-fg-subtle uppercase">Kewajiban</h2>
            <div v-for="r in report.liabilities" :key="r.id" class="flex justify-between border-b border-border/60 py-2 text-sm">
                <Link :href="ledgerLink(r.id)" class="hover:underline">{{ r.code }} · {{ r.name }}</Link><span class="tabular-nums">{{ money(r.balance) }}</span>
            </div>
            <div class="flex justify-between py-2 text-sm font-medium"><span>Total kewajiban</span><span class="tabular-nums">{{ money(report.total_liabilities) }}</span></div>
            <h2 class="mt-4 text-xs font-semibold tracking-wide text-fg-subtle uppercase">Ekuitas</h2>
            <div v-for="r in report.equity" :key="r.id" class="flex justify-between border-b border-border/60 py-2 text-sm">
                <Link :href="ledgerLink(r.id)" class="hover:underline">{{ r.code }} · {{ r.name }}</Link><span class="tabular-nums">{{ money(r.balance) }}</span>
            </div>
            <div class="flex justify-between border-b border-border/60 py-2 text-sm"><span>Laba ditahan (tahun-tahun lalu)</span><span class="tabular-nums">{{ money(report.retained_prior) }}</span></div>
            <div class="flex justify-between border-b border-border/60 py-2 text-sm"><span>Laba tahun berjalan</span><span class="tabular-nums">{{ money(report.current_earnings) }}</span></div>
            <div class="mt-2 flex justify-between rounded-lg bg-surface px-3 py-2 font-semibold"><span>Total kewajiban + ekuitas</span><span class="tabular-nums">{{ money(report.total_liabilities + report.total_equity) }}</span></div>
            <p class="mt-3 text-xs" :class="report.balanced ? 'text-success' : 'text-danger'">{{ report.balanced ? '✓ Neraca seimbang' : '⚠ Neraca tidak seimbang — cek jurnal manual.' }}</p>
        </div>
    </section>

    <!-- ============ NERACA SALDO ============ -->
    <section v-else-if="type === 'tb'" class="admin-card mt-4 overflow-x-auto">
        <table class="w-full min-w-[640px] text-sm">
            <thead>
                <tr class="border-b border-border text-left text-xs text-fg-subtle">
                    <th class="px-4 py-2.5 font-medium">Akun</th>
                    <th class="py-2.5 pr-3 text-right font-medium">Mutasi debit</th>
                    <th class="py-2.5 pr-3 text-right font-medium">Mutasi kredit</th>
                    <th class="py-2.5 pr-3 text-right font-medium">Saldo debit</th>
                    <th class="px-4 py-2.5 text-right font-medium">Saldo kredit</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="r in report.rows" :key="r.id" class="border-b border-border/60">
                    <td class="px-4 py-2"><Link :href="ledgerLink(r.id)" class="hover:underline">{{ r.code }} · {{ r.name }}</Link></td>
                    <td class="py-2 pr-3 text-right tabular-nums">{{ money(r.debit) }}</td>
                    <td class="py-2 pr-3 text-right tabular-nums">{{ money(r.credit) }}</td>
                    <td class="py-2 pr-3 text-right tabular-nums">{{ r.balance_debit ? money(r.balance_debit) : '' }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ r.balance_credit ? money(r.balance_credit) : '' }}</td>
                </tr>
            </tbody>
            <tfoot>
                <tr class="font-semibold">
                    <td class="px-4 py-3">Total</td>
                    <td class="py-3 pr-3 text-right tabular-nums">{{ money(report.total_debit) }}</td>
                    <td class="py-3 pr-3 text-right tabular-nums">{{ money(report.total_credit) }}</td>
                    <td class="py-3 pr-3 text-right tabular-nums">{{ money(report.total_balance_debit) }}</td>
                    <td class="px-4 py-3 text-right tabular-nums">{{ money(report.total_balance_credit) }}</td>
                </tr>
            </tfoot>
        </table>
    </section>

    <!-- ============ LABA PER PROJECT ============ -->
    <section v-else class="admin-card mt-4 overflow-x-auto">
        <table class="w-full min-w-[720px] text-sm">
            <thead>
                <tr class="border-b border-border text-left text-xs text-fg-subtle">
                    <th class="px-4 py-2.5 font-medium">Project</th>
                    <th class="py-2.5 pr-3 text-right font-medium">Nilai kontrak</th>
                    <th class="py-2.5 pr-3 text-right font-medium">Pendapatan</th>
                    <th class="py-2.5 pr-3 text-right font-medium">Beban</th>
                    <th class="py-2.5 pr-3 text-right font-medium">Laba</th>
                    <th class="px-4 py-2.5 text-right font-medium">Margin</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="r in report" :key="r.id" class="border-b border-border/60">
                    <td class="px-4 py-2">
                        <Link v-if="r.code" :href="route('app.projects.show', r.code)" class="font-medium hover:underline">{{ r.code }}</Link>
                        <span class="block truncate text-xs text-fg-muted">{{ r.title }} · {{ r.client }}</span>
                    </td>
                    <td class="py-2 pr-3 text-right text-fg-muted tabular-nums">{{ money(r.contract_value || 0) }}</td>
                    <td class="py-2 pr-3 text-right tabular-nums">{{ money(r.revenue) }}</td>
                    <td class="py-2 pr-3 text-right tabular-nums">{{ money(r.expense) }}</td>
                    <td class="py-2 pr-3 text-right font-medium tabular-nums" :class="{ 'text-danger': r.profit < 0 }">{{ money(r.profit) }}</td>
                    <td class="px-4 py-2 text-right tabular-nums">{{ r.margin === null ? '—' : `${r.margin}%` }}</td>
                </tr>
                <tr v-if="!report.length"><td colspan="6" class="px-4 py-8 text-center text-fg-muted">Belum ada pendapatan/beban yang ditandai project di periode ini.</td></tr>
            </tbody>
        </table>
    </section>
</template>
