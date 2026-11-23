<script setup>
import { ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import FormField from '../../../components/FormField.vue';
import { date, money } from '../../../lib/format';

const props = defineProps({ account: Object, accounts: Array, from: String, to: String, ledger: Object });

const filter = ref({ account: props.account.id, from: props.from, to: props.to });
const apply = () => router.get(route('app.accounting.ledger'), filter.value, { preserveState: true, replace: true });
const exportUrl = () => route('app.accounting.export', { type: 'ledger', ...filter.value });
</script>

<template>
    <Head :title="`Buku besar ${account.code}`" />

    <h1 class="text-2xl font-semibold tracking-tight">Buku besar</h1>
    <p class="mt-1 text-sm text-fg-muted">Mutasi satu akun dengan saldo berjalan.</p>

    <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end">
        <FormField v-model="filter.account" type="select" label="Akun" :options="accounts" class="sm:w-72" @update:model-value="apply" />
        <FormField v-model="filter.from" type="date" label="Dari" class="sm:w-40" />
        <FormField v-model="filter.to" type="date" label="Sampai" class="sm:w-40" />
        <button type="button" class="admin-btn admin-btn-ghost" @click="apply">Terapkan</button>
        <a :href="exportUrl()" class="admin-btn admin-btn-ghost sm:ml-auto"><AppIcon name="download" class="size-4" /> CSV</a>
    </div>

    <section class="admin-card mt-4 overflow-x-auto">
        <table class="w-full min-w-[640px] text-sm">
            <thead>
                <tr class="border-b border-border text-left text-xs text-fg-subtle">
                    <th class="px-4 py-2.5 font-medium">Tanggal</th>
                    <th class="py-2.5 pr-3 font-medium">Keterangan</th>
                    <th class="py-2.5 pr-3 text-right font-medium">Debit</th>
                    <th class="py-2.5 pr-3 text-right font-medium">Kredit</th>
                    <th class="px-4 py-2.5 text-right font-medium">Saldo</th>
                </tr>
            </thead>
            <tbody>
                <tr class="border-b border-border/60 bg-surface/50">
                    <td class="px-4 py-2 text-fg-muted">{{ date(from) }}</td>
                    <td class="py-2 pr-3 font-medium">Saldo awal</td>
                    <td /><td />
                    <td class="px-4 py-2 text-right font-medium tabular-nums">{{ money(ledger.opening) }}</td>
                </tr>
                <tr v-for="(l, i) in ledger.lines" :key="i" class="border-b border-border/60">
                    <td class="px-4 py-2 whitespace-nowrap text-fg-muted">{{ date(l.date) }}<span class="block text-xs text-fg-subtle">{{ l.number }}</span></td>
                    <td class="py-2 pr-3">{{ l.description }}<span v-if="l.memo || l.project" class="block text-xs text-fg-subtle">{{ [l.memo, l.project].filter(Boolean).join(' · ') }}</span></td>
                    <td class="py-2 pr-3 text-right tabular-nums">{{ l.debit ? money(l.debit) : '' }}</td>
                    <td class="py-2 pr-3 text-right tabular-nums">{{ l.credit ? money(l.credit) : '' }}</td>
                    <td class="px-4 py-2 text-right tabular-nums" :class="{ 'text-danger': l.balance < 0 }">{{ money(l.balance) }}</td>
                </tr>
                <tr v-if="!ledger.lines.length"><td colspan="5" class="px-4 py-8 text-center text-fg-muted">Tidak ada mutasi di periode ini.</td></tr>
            </tbody>
            <tfoot>
                <tr class="font-semibold">
                    <td class="px-4 py-3" colspan="2">Saldo akhir</td>
                    <td class="py-3 pr-3 text-right tabular-nums">{{ money(ledger.total_debit) }}</td>
                    <td class="py-3 pr-3 text-right tabular-nums">{{ money(ledger.total_credit) }}</td>
                    <td class="px-4 py-3 text-right tabular-nums">{{ money(ledger.closing) }}</td>
                </tr>
            </tfoot>
        </table>
    </section>
</template>
