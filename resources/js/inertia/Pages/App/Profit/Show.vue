<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import AppModal from '../../../components/AppModal.vue';
import FormField from '../../../components/FormField.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import { date, dateTime, money } from '../../../lib/format';
import { confirmDialog } from '../../../lib/confirm';

const props = defineProps({ distribution: Object, cashAccounts: Array });
const page = usePage();
const me = page.props.auth.user?.id;

const badge = {
    draft: { label: 'Draf', tone: 'neutral' },
    approved: { label: 'Disetujui — belum cair semua', tone: 'warning' },
    paid: { label: 'Sudah cair', tone: 'success' },
    cancelled: { label: 'Dibatalkan', tone: 'danger' },
};
const visit = { preserveScroll: true };
const approve = async () => {
    const d = props.distribution;
    const ok = await confirmDialog({
        title: 'Setujui pembagian hasil ini?',
        message: 'Cek nominal dan porsi tiap orang sebelum disetujui.',
        icon: 'check-circle',
        details: [
            { label: 'Nomor', value: d.number },
            d.scheme_name && { label: 'Skema', value: d.scheme_name },
            ...d.shares.map((s) => ({ label: s.label, value: money(s.amount) })),
            { label: 'Total dibagikan', value: money(d.amount), strong: true },
        ],
        notes: ['Nominal dikunci dan jurnalnya langsung dicatat di pembukuan.', 'Koreksi setelah ini hanya bisa lewat pembatalan.'],
        acknowledge: 'Nominal dan porsi ini sudah disepakati para founder.',
        confirmText: 'Setujui',
    });
    if (ok) router.post(route('app.profit.approve', props.distribution.id), {}, visit);
};
const cancel = async () => {
    const ok = await confirmDialog({ title: 'Batalkan pembagian ini?', message: `${props.distribution.number} dibatalkan dan jurnalnya dibalik otomatis.`, tone: 'danger', confirmText: 'Batalkan pembagian' });
    if (ok) router.post(route('app.profit.cancel', props.distribution.id), {}, visit);
};
const unpay = async (s) => {
    const ok = await confirmDialog({ title: `Batalkan pencairan untuk ${s.label}?`, message: `Pencairan ${money(s.amount)} ditandai belum dibayar dan jurnalnya dibalik.`, tone: 'danger', confirmText: 'Batalkan pencairan' });
    if (ok) router.delete(route('app.profit.shares.unpay', s.id), visit);
};

const paying = ref(null);
const pay = useForm({ paid_at: '', account_id: null, reference: '' });
const openPay = (share) => {
    pay.reset();
    pay.clearErrors();
    pay.paid_at = new Date().toLocaleDateString('sv-SE');
    pay.account_id = props.cashAccounts.find((a) => a.label !== 'Kas')?.value ?? props.cashAccounts[0]?.value ?? null;
    paying.value = share;
};
const submitPay = async () => {
    const ok = await confirmDialog({
        title: `Cairkan bagian ${paying.value.label}?`,
        icon: 'wallet',
        details: [
            { label: 'Penerima', value: paying.value.label },
            { label: 'Nominal', value: money(paying.value.amount), strong: true },
            { label: 'Dari akun', value: props.cashAccounts.find((a) => a.value === pay.account_id)?.label ?? '—' },
            { label: 'Tanggal', value: date(pay.paid_at) },
        ],
        notes: ['Pengeluaran kas ini langsung dicatat di pembukuan.'],
        acknowledge: 'Transfer ke penerima sudah dilakukan dengan nominal ini.',
        confirmText: 'Catat pencairan',
    });
    if (ok) sendPay();
};
const sendPay = () => pay.post(route('app.profit.shares.pay', paying.value.id), { ...visit, onSuccess: () => (paying.value = null) });
</script>

<template>
    <Head :title="distribution.number" />

    <Link :href="route('app.profit.index')" class="inline-flex items-center gap-1.5 text-sm text-fg-muted hover:text-fg"><AppIcon name="arrow-left" class="size-4" /> Bagi hasil</Link>

    <div class="mt-3 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-2xl font-semibold tracking-tight tabular-nums">{{ distribution.number }}</h1>
                <StatusBadge :status="badge[distribution.status]" />
            </div>
            <p class="mt-1 text-fg-muted">
                {{ distribution.basis === 'project' ? 'Per project' : 'Per bulan' }} ·
                <Link v-if="distribution.project_code" :href="route('app.projects.show', distribution.project_code)" class="hover:underline">{{ distribution.period }}</Link>
                <template v-else>{{ distribution.period }}</template>
                · skema {{ distribution.scheme_name }}
            </p>
        </div>
        <div class="flex gap-2">
            <button v-if="['draft', 'approved'].includes(distribution.status)" type="button" class="admin-btn admin-btn-ghost text-danger" @click="cancel">Batalkan</button>
            <button v-if="distribution.status === 'draft'" type="button" class="admin-btn admin-btn-primary" @click="approve"><AppIcon name="check" class="size-4" /> Setujui</button>
        </div>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-5">
        <section class="admin-card overflow-hidden lg:col-span-3">
            <h2 class="border-b border-border px-5 py-3 font-semibold">Porsi</h2>
            <ul class="divide-y divide-border">
                <li v-for="s in distribution.shares" :key="s.id" class="flex flex-col gap-2 px-5 py-3 sm:flex-row sm:items-center sm:gap-4">
                    <div class="min-w-0 flex-1">
                        <p class="font-medium">{{ s.label }} <span class="text-sm font-normal text-fg-subtle">{{ s.percent }}%</span><span v-if="s.user_id === me" class="ml-1 rounded bg-accent-soft px-1.5 text-[11px] text-accent">kamu</span></p>
                        <p v-if="s.retained" class="text-xs text-fg-muted">Tetap di kas perusahaan</p>
                        <p v-else-if="s.paid_at" class="text-xs text-success">✓ Ditransfer {{ date(s.paid_at) }} dari {{ s.paid_from }}<template v-if="s.reference"> · {{ s.reference }}</template></p>
                        <p v-else-if="distribution.status === 'approved'" class="text-xs text-warning">Belum ditransfer</p>
                    </div>
                    <div class="flex items-center gap-3">
                        <span class="font-semibold tabular-nums">{{ money(s.amount) }}</span>
                        <button v-if="!s.retained && !s.paid_at && distribution.status === 'approved'" type="button" class="admin-btn admin-btn-primary h-8" @click="openPay(s)">Cairkan</button>
                        <button v-if="s.paid_at" type="button" class="text-xs text-fg-muted hover:text-danger" @click="unpay(s)">Batalkan</button>
                    </div>
                </li>
            </ul>
            <div class="flex justify-between border-t border-border px-5 py-3 font-semibold"><span>Total dibagi</span><span class="tabular-nums">{{ money(distribution.amount) }}</span></div>
        </section>

        <aside class="space-y-6 lg:col-span-2">
            <section class="admin-card p-5 text-sm">
                <h2 class="mb-3 font-semibold">Perhitungan (saat dibuat)</h2>
                <div v-for="l in distribution.calculation.lines" :key="l.label" class="flex justify-between py-1" :class="{ 'text-fg-muted': l.kind === 'info' }">
                    <span>{{ l.kind === 'minus' ? '−' : l.kind === 'plus' ? '+' : '' }} {{ l.label }}</span><span class="tabular-nums">{{ money(l.amount) }}</span>
                </div>
                <div class="mt-1 flex justify-between border-t border-border pt-2 font-medium"><span>Usulan</span><span class="tabular-nums">{{ money(distribution.suggested_amount) }}</span></div>
                <p v-if="distribution.amount !== distribution.suggested_amount" class="mt-2 text-xs text-warning">Nominal disesuaikan menjadi {{ money(distribution.amount) }}.</p>
                <p v-if="distribution.notes" class="mt-2 rounded-lg bg-surface p-2 text-xs whitespace-pre-line">{{ distribution.notes }}</p>
            </section>
            <section class="admin-card space-y-1 p-5 text-xs text-fg-muted">
                <p>Dibuat {{ dateTime(distribution.created_at) }}<template v-if="distribution.creator"> oleh {{ distribution.creator }}</template></p>
                <p v-if="distribution.approved_at">Disetujui {{ dateTime(distribution.approved_at) }}<template v-if="distribution.approver"> oleh {{ distribution.approver }}</template></p>
                <p class="pt-2">Jurnal: saat disetujui Dr Pembagian Laba / Cr Utang Bagi Hasil; saat dicairkan Dr Utang Bagi Hasil / Cr Kas-Bank.</p>
                <Link :href="route('app.accounting.journals.index', { q: distribution.number })" class="inline-block pt-1 font-medium text-accent">Lihat jurnal →</Link>
            </section>
        </aside>
    </div>

    <AppModal :show="!!paying" :title="paying ? `Cairkan untuk ${paying.label}` : ''" :description="paying ? `Transfer ${money(paying.amount)} lalu catat di sini.` : ''" @close="paying = null">
        <form id="pay-share" class="grid grid-cols-1 gap-4 sm:grid-cols-2" @submit.prevent="submitPay">
            <FormField v-model="pay.paid_at" type="date" label="Tanggal transfer" :error="pay.errors.paid_at" required />
            <FormField v-model="pay.account_id" type="select" label="Dari akun" :options="cashAccounts" :error="pay.errors.account_id" />
            <FormField v-model="pay.reference" label="Referensi (opsional)" class="sm:col-span-2" />
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="paying = null">Batal</button>
            <button type="submit" form="pay-share" class="admin-btn admin-btn-primary" :disabled="pay.processing">Simpan pencairan</button>
        </template>
    </AppModal>
</template>
