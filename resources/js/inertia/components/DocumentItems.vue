<script setup>
// Tabel item + total (read-only) untuk invoice/penawaran. Label bisa diganti (portal bilingual).
import { money } from '../lib/format';

const props = defineProps({
    doc: { type: Object, required: true },
    showBalance: { type: Boolean, default: false },
    labels: {
        type: Object,
        default: () => ({
            description: 'Deskripsi', qty: 'Jml', price: 'Harga', amount: 'Jumlah', subtotal: 'Subtotal',
            discount: 'Diskon', ppn: 'PPN :rate%', total: 'Total', paid: 'Sudah dibayar', balance: 'Sisa tagihan',
        }),
    },
});

const qty = (item) => `${Number(item.qty).toLocaleString('id-ID', { maximumFractionDigits: 2 })}${item.unit ? ' ' + item.unit : ''}`;
const ppnLabel = () => props.labels.ppn.replace(':rate', Number(props.doc.ppn_rate).toLocaleString('id-ID', { maximumFractionDigits: 2 }));
</script>

<template>
    <div>
        <!-- Desktop: tabel; mobile: kartu -->
        <table class="hidden w-full text-sm sm:table">
            <thead>
                <tr class="border-b border-border text-left text-xs font-semibold tracking-wide text-fg-subtle uppercase">
                    <th class="py-2 pr-3">{{ labels.description }}</th>
                    <th class="py-2 pr-3 text-right">{{ labels.qty }}</th>
                    <th class="py-2 pr-3 text-right">{{ labels.price }}</th>
                    <th class="py-2 text-right">{{ labels.amount }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(item, i) in doc.items" :key="i" class="border-b border-border/60 align-top">
                    <td class="py-3 pr-3 whitespace-pre-line">{{ item.description }}</td>
                    <td class="py-3 pr-3 text-right whitespace-nowrap tabular-nums">{{ qty(item) }}</td>
                    <td class="py-3 pr-3 text-right whitespace-nowrap tabular-nums">{{ money(item.price) }}</td>
                    <td class="py-3 text-right whitespace-nowrap tabular-nums">{{ money(item.amount) }}</td>
                </tr>
            </tbody>
        </table>
        <ul class="divide-y divide-border/60 sm:hidden">
            <li v-for="(item, i) in doc.items" :key="i" class="py-3 text-sm">
                <p class="whitespace-pre-line">{{ item.description }}</p>
                <p class="mt-1 flex justify-between text-fg-muted tabular-nums"><span>{{ qty(item) }} × {{ money(item.price) }}</span><span class="font-medium text-fg">{{ money(item.amount) }}</span></p>
            </li>
        </ul>

        <dl class="mt-4 ml-auto w-full max-w-xs space-y-1.5 text-sm">
            <div class="flex justify-between"><dt class="text-fg-muted">{{ labels.subtotal }}</dt><dd class="tabular-nums">{{ money(doc.subtotal) }}</dd></div>
            <div v-if="doc.discount > 0" class="flex justify-between"><dt class="text-fg-muted">{{ labels.discount }}</dt><dd class="tabular-nums">− {{ money(doc.discount) }}</dd></div>
            <div v-if="doc.ppn_rate > 0" class="flex justify-between"><dt class="text-fg-muted">{{ ppnLabel() }}</dt><dd class="tabular-nums">{{ money(doc.ppn_amount) }}</dd></div>
            <div class="flex justify-between border-t border-border pt-2 text-base font-semibold"><dt>{{ labels.total }}</dt><dd class="tabular-nums">{{ money(doc.total) }}</dd></div>
            <template v-if="showBalance && doc.amount_paid > 0">
                <div class="flex justify-between"><dt class="text-fg-muted">{{ labels.paid }}</dt><dd class="tabular-nums">− {{ money(doc.amount_paid) }}</dd></div>
                <div class="flex justify-between rounded-lg bg-surface px-2 py-1.5 font-semibold"><dt>{{ labels.balance }}</dt><dd class="tabular-nums">{{ money(doc.balance) }}</dd></div>
            </template>
        </dl>
    </div>
</template>
