<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';
import { date, dateTime, money } from '../../../lib/format';
import { listen, reloadSoon } from '../../../lib/realtime';

const props = defineProps({ payments: Object, filter: String, counts: Object });

const status = ref(props.filter ?? 'pending');
watch(status, () => router.get(route('app.payments.index'), { status: status.value }, { preserveState: true, replace: true }));

const filters = [
    { value: 'pending', label: 'Menunggu verifikasi' },
    { value: 'verified', label: 'Terverifikasi' },
    { value: 'rejected', label: 'Ditolak' },
    { value: 'all', label: 'Semua' },
];

let stop = () => {};
onMounted(() => (stop = listen('admin', '.billing.changed', () => reloadSoon(['payments', 'counts']))));
onBeforeUnmount(() => stop());
</script>

<template>
    <Head title="Pembayaran" />

    <h1 class="text-2xl font-semibold tracking-tight">Pembayaran</h1>
    <p class="mt-1 text-sm text-fg-muted">Bukti transfer dari portal klien masuk ke sini. Cocokkan dengan mutasi rekening, lalu verifikasi di halaman invoice.</p>

    <div class="mt-6 flex gap-1 overflow-x-auto rounded-lg bg-surface p-1 sm:w-fit">
        <button v-for="f in filters" :key="f.value" type="button" class="shrink-0 rounded-md px-3 py-1.5 text-sm font-medium transition"
                :class="status === f.value ? 'bg-card text-fg shadow-sm' : 'text-fg-muted hover:text-fg'" @click="status = f.value">
            {{ f.label }}<span v-if="f.value === 'pending' && counts.pending" class="ml-1.5 rounded-full bg-warning px-1.5 text-[11px] text-white">{{ counts.pending }}</span>
        </button>
    </div>

    <div class="admin-card mt-4 overflow-hidden">
        <div v-if="payments.data.length" class="divide-y divide-border">
            <Link v-for="p in payments.data" :key="p.id" :href="route('app.invoices.show', p.invoice.id)" prefetch
                  class="flex flex-col gap-2 px-4 py-3 transition hover:bg-surface/60 sm:flex-row sm:items-center sm:gap-4">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-semibold tabular-nums">{{ money(p.amount) }}</span>
                        <StatusBadge :status="p.status" />
                        <span v-if="p.by_client" class="rounded-full bg-surface-2 px-2 py-0.5 text-[11px] font-medium text-fg-muted">dari portal</span>
                    </div>
                    <p class="mt-0.5 truncate text-sm">{{ p.invoice.number }} · {{ p.invoice.client }}</p>
                    <p class="truncate text-xs text-fg-muted">{{ p.method.label }}<template v-if="p.account"> → {{ p.account }}</template> · dibayar {{ date(p.paid_at) }}<template v-if="p.reference"> · {{ p.reference }}</template></p>
                </div>
                <div class="text-xs text-fg-muted sm:text-right">
                    <p>{{ dateTime(p.created_at) }}</p>
                    <p v-if="p.number" class="font-medium text-fg">{{ p.number }}</p>
                    <p v-if="p.status.value === 'pending'" class="font-medium text-accent">Verifikasi →</p>
                </div>
            </Link>
        </div>
        <EmptyState v-else icon="wallet" :title="status === 'pending' ? 'Tidak ada bukti yang menunggu' : 'Belum ada pembayaran'" text="Saat klien mengunggah bukti transfer, kamu akan menerima email & notifikasi di sini." />
    </div>
    <Pagination :paginator="payments" />
</template>
