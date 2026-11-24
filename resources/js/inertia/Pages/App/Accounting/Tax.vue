<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import AppModal from '../../../components/AppModal.vue';
import FormField from '../../../components/FormField.vue';
import { date, money } from '../../../lib/format';
import { confirmDialog } from '../../../lib/confirm';

const props = defineProps({ year: Number, rows: Array, settings: Object, pph23: Number, cashAccounts: Array });

const thisYear = new Date().getFullYear();
const years = computed(() => Array.from({ length: Math.max(thisYear - 2023, 1) }, (_, i) => thisYear - i).map((y) => ({ value: y, label: String(y) })));
const changeYear = (year) => router.get(route('app.accounting.tax'), { year }, { preserveState: true, replace: true });

const accrue = async (row) => {
    const ok = await confirmDialog({
        title: `${row.recorded ? 'Hitung ulang' : 'Catat'} PPh Final ${row.label}?`,
        icon: 'receipt',
        details: [
            { label: 'Omzet', value: money(row.live.turnover) },
            { label: 'PPh Final', value: money(row.live.tax_amount) },
            row.live.withheld_amount > 0 && { label: 'Sudah dipotong klien', value: `− ${money(row.live.withheld_amount)}` },
            { label: 'Harus disetor', value: money(Math.max(row.live.tax_amount - row.live.withheld_amount, 0)), strong: true },
        ],
        notes: [
            'Jurnal Beban PPh Final / Utang PPh Final dicatat di akhir bulan.',
            !row.month_closed && 'Bulan ini belum selesai; angkanya bisa berubah dan perlu dihitung ulang nanti.',
        ],
        confirmText: row.recorded ? 'Hitung ulang' : 'Catat',
    });
    if (ok) router.post(route('app.accounting.tax.accrue'), { year: props.year, month: row.month }, { preserveScroll: true });
};
const unpay = async (row) => {
    const ok = await confirmDialog({ title: `Batalkan catatan setoran ${row.label}?`, message: 'Setoran ditandai belum dibayar dan jurnalnya dibalik.', tone: 'danger', confirmText: 'Batalkan setoran' });
    if (ok) router.delete(route('app.accounting.tax.unpay', row.recorded.id), { preserveScroll: true });
};

const paying = ref(null);
const pay = useForm({ paid_at: '', account_id: null, amount: null, reference: '' });
const openPay = (row) => {
    pay.reset();
    pay.clearErrors();
    pay.paid_at = new Date().toLocaleDateString('sv-SE');
    pay.account_id = props.cashAccounts[0]?.value ?? null;
    pay.amount = row.recorded.payable;
    paying.value = row;
};
const submitPay = async () => {
    const ok = await confirmDialog({
        title: `Catat setoran PPh ${paying.value.label}?`,
        icon: 'receipt',
        details: [
            { label: 'Nominal disetor', value: money(Number(pay.amount) || 0), strong: true },
            { label: 'Dari akun', value: props.cashAccounts.find((a) => a.value === pay.account_id)?.label ?? '—' },
            { label: 'Tanggal setor', value: date(pay.paid_at) },
            pay.reference && { label: 'NTPN / referensi', value: pay.reference },
        ],
        notes: ['Pengeluaran kas & pelunasan utang pajak langsung dicatat di pembukuan.'],
        acknowledge: 'Nominal & tanggal sudah sesuai bukti setor (NTPN).',
        confirmText: 'Catat setoran',
    });
    if (ok) sendPay();
};
const sendPay = () => pay.post(route('app.accounting.tax.pay', paying.value.recorded.id), { preserveScroll: true, onSuccess: () => (paying.value = null) });

const showSettings = ref(false);
const settingsForm = useForm({ pph_final_basis: props.settings.basis, pph_final_threshold: props.settings.threshold, pph_final_rate: props.settings.rate });
const saveSettings = () => settingsForm.put(route('app.accounting.tax.settings'), { preserveScroll: true, onSuccess: () => (showSettings.value = false) });

const totals = computed(() => props.rows.reduce((t, r) => ({
    turnover: t.turnover + r.live.turnover,
    tax: t.tax + (r.recorded?.tax_amount ?? r.live.tax_amount),
    paid: t.paid + (r.recorded?.paid_amount ?? 0),
}), { turnover: 0, tax: 0, paid: 0 }));
const today = new Date().toLocaleDateString('sv-SE');
</script>

<template>
    <Head title="PPh Final" />

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">PPh Final UMKM</h1>
            <p class="mt-1 text-sm text-fg-muted">
                {{ settings.rate }}% × omzet bulanan ({{ settings.basis === 'cash' ? 'dasar kas: uang diterima' : 'dasar akrual: invoice terbit' }}).
                Setor paling lambat tanggal 15 bulan berikutnya.
                <template v-if="settings.threshold"> Omzet s.d. {{ money(settings.threshold) }}/tahun bebas pajak.</template>
            </p>
        </div>
        <div class="flex gap-2">
            <FormField :model-value="year" type="select" :options="years" class="w-28" @update:model-value="changeYear" />
            <button type="button" class="admin-btn admin-btn-ghost" @click="showSettings = true"><AppIcon name="percent" class="size-4" /> Pengaturan</button>
        </div>
    </div>

    <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="admin-card p-4"><p class="text-xs text-fg-muted">Omzet {{ year }}</p><p class="mt-1 text-lg font-semibold tabular-nums">{{ money(totals.turnover) }}</p></div>
        <div class="admin-card p-4"><p class="text-xs text-fg-muted">PPh Final terutang</p><p class="mt-1 text-lg font-semibold tabular-nums">{{ money(totals.tax) }}</p></div>
        <div class="admin-card p-4"><p class="text-xs text-fg-muted">Sudah disetor</p><p class="mt-1 text-lg font-semibold tabular-nums">{{ money(totals.paid) }}</p></div>
        <div class="admin-card p-4"><p class="text-xs text-fg-muted">PPh 23 dipotong klien</p><p class="mt-1 text-lg font-semibold tabular-nums">{{ money(pph23) }}</p><p class="text-[11px] text-fg-subtle">Kredit pajak — simpan bukti potongnya</p></div>
    </div>

    <section class="admin-card mt-6 overflow-x-auto">
        <table class="w-full min-w-[760px] text-sm">
            <thead>
                <tr class="border-b border-border text-left text-xs text-fg-subtle">
                    <th class="px-4 py-2.5 font-medium">Masa</th>
                    <th class="py-2.5 pr-3 text-right font-medium">Omzet</th>
                    <th class="py-2.5 pr-3 text-right font-medium">Terutang</th>
                    <th class="py-2.5 pr-3 text-right font-medium">Dipotong klien</th>
                    <th class="py-2.5 pr-3 text-right font-medium">Harus disetor</th>
                    <th class="px-4 py-2.5 text-right font-medium">Status</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="r in rows" :key="r.month" class="border-b border-border/60">
                    <td class="px-4 py-3 font-medium">{{ r.label }}</td>
                    <td class="py-3 pr-3 text-right tabular-nums">{{ money(r.live.turnover) }}</td>
                    <td class="py-3 pr-3 text-right tabular-nums">{{ money(r.recorded?.tax_amount ?? r.live.tax_amount) }}</td>
                    <td class="py-3 pr-3 text-right text-fg-muted tabular-nums">{{ money(r.recorded?.withheld_amount ?? r.live.withheld_amount) }}</td>
                    <td class="py-3 pr-3 text-right font-medium tabular-nums">{{ money(r.recorded ? r.recorded.payable : Math.max(r.live.tax_amount - r.live.withheld_amount, 0)) }}</td>
                    <td class="px-4 py-3 text-right">
                        <div class="flex flex-wrap items-center justify-end gap-2">
                            <template v-if="r.recorded?.paid_at">
                                <span class="text-xs text-success">✓ Disetor {{ date(r.recorded.paid_at) }}<template v-if="r.recorded.reference"> · {{ r.recorded.reference }}</template></span>
                                <button type="button" class="text-xs text-fg-muted hover:text-danger" @click="unpay(r)">Batalkan</button>
                            </template>
                            <template v-else-if="r.recorded?.accrued_at">
                                <span v-if="r.outdated" class="text-xs text-warning">Angka berubah</span>
                                <button v-if="r.outdated" type="button" class="admin-btn admin-btn-ghost h-8" @click="accrue(r)">Hitung ulang</button>
                                <span v-if="r.recorded.payable === 0" class="text-xs text-fg-muted">Tidak ada yang disetor</span>
                                <button v-else type="button" class="admin-btn h-8" :class="r.due_date < today ? 'admin-btn-danger' : 'admin-btn-primary'" @click="openPay(r)">Setor{{ r.due_date < today ? ' (telat)' : '' }}</button>
                            </template>
                            <template v-else-if="r.live.tax_amount > 0 || r.live.turnover > 0">
                                <span v-if="!r.month_closed" class="text-xs text-fg-subtle">Bulan berjalan</span>
                                <button type="button" class="admin-btn admin-btn-ghost h-8" @click="accrue(r)">Catat</button>
                            </template>
                            <span v-else class="text-xs text-fg-subtle">—</span>
                        </div>
                        <p v-if="!r.recorded?.paid_at && (r.recorded?.payable || r.live.tax_amount)" class="mt-1 text-[11px] text-fg-subtle">Batas setor {{ date(r.due_date) }}</p>
                    </td>
                </tr>
            </tbody>
        </table>
    </section>
    <p class="mt-3 text-xs text-fg-muted">
        "Catat" membuat jurnal Beban PPh Final / Utang PPh Final di akhir bulan. Bila klien memotong PPh Final (kamu punya Suket PP 55), pilih jenis potongan "PPh Final" saat verifikasi pembayaran — jumlahnya otomatis mengurangi yang harus disetor.
    </p>

    <AppModal :show="!!paying" :title="paying ? `Setor PPh Final ${paying.label}` : ''" description="Catat setoran setelah membayar kode billing di DJP Online / bank." @close="paying = null">
        <form id="tax-pay" class="grid grid-cols-1 gap-4 sm:grid-cols-2" @submit.prevent="submitPay">
            <FormField v-model="pay.amount" type="money" label="Jumlah disetor" :error="pay.errors.amount" required />
            <FormField v-model="pay.paid_at" type="date" label="Tanggal setor" :error="pay.errors.paid_at" required />
            <FormField v-model="pay.account_id" type="select" label="Dari akun" :options="cashAccounts" :error="pay.errors.account_id" />
            <FormField v-model="pay.reference" label="NTPN (opsional)" :error="pay.errors.reference" />
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="paying = null">Batal</button>
            <button type="submit" form="tax-pay" class="admin-btn admin-btn-primary" :disabled="pay.processing">Simpan setoran</button>
        </template>
    </AppModal>

    <AppModal :show="showSettings" title="Pengaturan PPh Final" @close="showSettings = false">
        <form id="tax-settings" class="space-y-4" @submit.prevent="saveSettings">
            <FormField v-model="settingsForm.pph_final_rate" type="number" min="0" label="Tarif (%)" :error="settingsForm.errors.pph_final_rate" />
            <FormField v-model="settingsForm.pph_final_basis" type="select" label="Dasar omzet" :options="[{ value: 'cash', label: 'Kas — saat uang diterima (umum untuk UMKM)' }, { value: 'accrual', label: 'Akrual — saat invoice terbit' }]" />
            <FormField v-model="settingsForm.pph_final_threshold" type="money" label="Batas omzet bebas pajak per tahun" hint="Isi Rp 500.000.000 bila terdaftar sebagai WP orang pribadi. Biarkan 0 untuk badan (CV/PT)." :error="settingsForm.errors.pph_final_threshold" />
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="showSettings = false">Batal</button>
            <button type="submit" form="tax-settings" class="admin-btn admin-btn-primary" :disabled="settingsForm.processing">Simpan</button>
        </template>
    </AppModal>
</template>
