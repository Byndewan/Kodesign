<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import AppModal from '../../../components/AppModal.vue';
import FormField from '../../../components/FormField.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import DocumentItems from '../../../components/DocumentItems.vue';
import ActivityTimeline from '../../../components/ActivityTimeline.vue';
import { date, dateTime, money } from '../../../lib/format';
import { listen, reloadSoon } from '../../../lib/realtime';
import { confirmDialog } from '../../../lib/confirm';

const props = defineProps({
    invoice: Object,
    payments: Array,
    locked: Boolean,
    accounts: Array,
    methods: Array,
    pph23Rate: Number,
    pphFinalRate: Number,
    activities: Array,
});

const visit = { preserveScroll: true };
const state = computed(() => props.invoice.state);
const outstanding = computed(() => ['sent', 'partial'].includes(state.value));
const pending = computed(() => props.payments.filter((p) => p.status.value === 'pending'));

const clientName = computed(() => props.invoice.client.company || props.invoice.client.name);

const issue = async () => {
    const inv = props.invoice;
    const ok = await confirmDialog({
        title: 'Terbitkan & kirim invoice ini?',
        message: 'Cek sekali lagi sebelum terkirim ke klien. Kesalahan nominal setelah terbit harus dikoreksi lewat revisi atau pembatalan.',
        icon: 'send',
        details: [
            { label: 'Klien', value: clientName.value },
            { label: 'Dikirim ke', value: inv.client.email },
            { label: 'Judul', value: inv.title },
            inv.project && { label: 'Project', value: inv.project.code },
            { label: 'Jatuh tempo', value: date(inv.due_date) },
            { label: 'Rincian', value: `${inv.items.length} item` },
            inv.discount > 0 && { label: 'Diskon', value: `− ${money(inv.discount)}` },
            inv.ppn_amount > 0 && { label: `PPN ${Number(inv.ppn_rate)}%`, value: money(inv.ppn_amount) },
            { label: 'Total tagihan', value: money(inv.total), strong: true },
        ],
        notesTitle: 'Setelah diterbitkan:',
        notes: [
            'Invoice mendapat nomor resmi dan tidak bisa dihapus lagi, hanya bisa dibatalkan.',
            'Email + PDF langsung dikirim ke klien dan invoice muncul di portal klien.',
            'Piutang & pendapatan otomatis tercatat di pembukuan.',
        ],
        acknowledge: 'Saya sudah mengecek klien, rincian, dan total invoice ini.',
        confirmText: 'Terbitkan & kirim',
    });
    if (ok) router.post(route('app.invoices.issue', props.invoice.id), { email: true }, visit);
};
const remind = async () => {
    const ok = await confirmDialog({
        title: 'Kirim pengingat pembayaran?',
        message: `Email pengingat dikirim ke ${props.invoice.client.email}.`,
        icon: 'bell',
        details: [
            { label: 'Sisa tagihan', value: money(props.invoice.balance), strong: true },
            { label: 'Jatuh tempo', value: date(props.invoice.due_date) },
        ],
        confirmText: 'Kirim pengingat',
    });
    if (ok) router.post(route('app.invoices.remind', props.invoice.id), {}, visit);
};
const duplicate = () => router.post(route('app.invoices.duplicate', props.invoice.id));
const destroy = async () => {
    const ok = await confirmDialog({ title: 'Hapus invoice draf ini?', message: 'Draf belum pernah dikirim ke klien. Tindakan ini tidak bisa dibatalkan.', tone: 'danger', confirmText: 'Hapus draf' });
    if (ok) router.delete(route('app.invoices.destroy', props.invoice.id));
};

/** Ringkasan dampak sebuah pembayaran terhadap invoice (dipakai saat verifikasi & catat manual). */
const paymentDetails = (amount, tax, taxType) => {
    const settled = amount + tax;
    const after = Math.max(props.invoice.balance - settled, 0);
    return [
        { label: 'Klien', value: clientName.value },
        { label: 'Uang diterima', value: money(amount), strong: true },
        tax > 0 && { label: taxType === 'pph_final' ? 'Dipotong PPh Final' : 'Dipotong PPh 23', value: money(tax) },
        { label: 'Melunasi', value: `${money(settled)} dari sisa ${money(props.invoice.balance)}` },
        { label: 'Status setelah ini', value: after === 0 ? 'Lunas' : `Dibayar sebagian (sisa ${money(after)})` },
    ];
};
const paymentNotes = ['Kwitansi resmi langsung dikirim ke email klien.', 'Kas, piutang, dan pajak otomatis tercatat di pembukuan.'];

// Potongan pajak oleh klien = tarif × DPP, proporsional terhadap sisa tagihan (bisa diubah manual).
// PPh 23 (2%) → kredit pajak; PPh Final (0,5%, bila klien menerima Suket PP 55) → mengurangi setoran PPh Final.
const dpp = computed(() => props.invoice.subtotal - props.invoice.discount);
const rateFor = (type) => (type === 'pph_final' ? props.pphFinalRate : props.pph23Rate);
const suggest = (type) => Math.round(((rateFor(type) / 100) * dpp.value * props.invoice.balance) / Math.max(props.invoice.total, 1));
const suggestedPph = computed(() => suggest('pph23'));
const withholdingTypes = [{ value: 'pph23', label: 'PPh 23' }, { value: 'pph_final', label: 'PPh Final (Suket PP 55)' }];

// ---------------------------------------------------------------- verifikasi bukti dari klien
const withholding = reactive({});
const withholdingType = reactive({});
const verify = async (payment) => {
    const tax = Number(withholding[payment.id]) || 0;
    const type = withholdingType[payment.id] || 'pph23';
    const ok = await confirmDialog({
        title: 'Verifikasi pembayaran ini?',
        message: 'Pastikan dana benar-benar sudah masuk di mutasi rekening, bukan hanya dari bukti yang dikirim klien.',
        icon: 'wallet',
        details: paymentDetails(payment.amount, tax, type),
        notes: paymentNotes,
        acknowledge: `Dana ${money(payment.amount)} sudah saya cek masuk di mutasi rekening.`,
        confirmText: 'Verifikasi',
    });
    if (ok) router.post(route('app.payments.verify', payment.id), { withholding_amount: tax, withholding_type: type }, visit);
};

const reasonModal = ref(null); // { kind: 'reject'|'reverse'|'void', payment? }
const reasonForm = useForm({ reason: '' });
const openReason = (kind, payment = null) => {
    reasonForm.reset();
    reasonForm.clearErrors();
    reasonModal.value = { kind, payment };
};
const submitReason = () => {
    const { kind, payment } = reasonModal.value;
    const url = kind === 'void'
        ? route('app.invoices.void', props.invoice.id)
        : route(kind === 'reject' ? 'app.payments.reject' : 'app.payments.reverse', payment.id);
    reasonForm.post(url, { ...visit, onSuccess: () => (reasonModal.value = null) });
};
const reasonCopy = {
    reject: { title: 'Tolak bukti pembayaran', text: 'Klien akan menerima email berisi alasan ini dan bisa mengirim ulang bukti.', button: 'Tolak bukti' },
    reverse: { title: 'Batalkan verifikasi', text: 'Gunakan bila dana ternyata tidak masuk / salah catat. Status invoice & pembukuan ikut dikoreksi.', button: 'Batalkan verifikasi' },
    void: { title: 'Batalkan invoice', text: 'Invoice tidak perlu dibayar lagi; klien diberi tahu lewat email. Bukti bayar yang menunggu verifikasi ikut ditolak.', button: 'Batalkan invoice' },
};

// ---------------------------------------------------------------- catat pembayaran oleh tim
const showRecord = ref(false);
const record = useForm({ amount: null, withholding_amount: null, withholding_type: 'pph23', method: 'bank', payment_account_id: null, paid_at: new Date().toISOString().slice(0, 10), reference: '', notes: '', proof: null });
const openRecord = () => {
    record.reset();
    record.clearErrors();
    record.amount = props.invoice.balance;
    showRecord.value = true;
};
const accountOptions = computed(() => props.accounts.filter((a) => a.type.value === record.method).map((a) => ({ value: a.id, label: `${a.provider}${a.account_number ? ' · ' + a.account_number : ''}` })));
// Uang diterima + potongan pajak tidak boleh melebihi sisa tagihan (salah ketik nol terlihat langsung).
const recordSettled = computed(() => (Number(record.amount) || 0) + (Number(record.withholding_amount) || 0));
const recordOver = computed(() => recordSettled.value > props.invoice.balance);
const recordAmountError = computed(() => record.errors.amount || (recordOver.value ? `Melebihi sisa tagihan ${money(props.invoice.balance)}. Cek lagi jumlah angka nolnya.` : ''));

const submitRecord = async () => {
    if (!recordSettled.value || recordOver.value) return;
    const ok = await confirmDialog({
        title: 'Simpan pembayaran ini?',
        message: 'Pembayaran yang dicatat tim langsung terverifikasi.',
        icon: 'wallet',
        details: [...paymentDetails(Number(record.amount) || 0, Number(record.withholding_amount) || 0, record.withholding_type), { label: 'Tanggal diterima', value: date(record.paid_at) }],
        notes: paymentNotes,
        acknowledge: 'Dana ini sudah saya cek masuk di mutasi rekening.',
        confirmText: 'Simpan & kirim kwitansi',
    });
    if (ok) sendRecord();
};
const sendRecord = () => record.post(route('app.invoices.payments.store', props.invoice.id), { ...visit, forceFormData: true, onSuccess: () => (showRecord.value = false) });
const applyPph = () => {
    const value = suggest(record.withholding_type);
    record.withholding_amount = value;
    record.amount = Math.max(props.invoice.balance - value, 0);
};

let stop = () => {};
onMounted(() => (stop = listen('admin', '.billing.changed', () => reloadSoon(['invoice', 'payments', 'locked', 'activities']))));
onBeforeUnmount(() => stop());
</script>

<template>
    <Head :title="invoice.number" />

    <Link :href="route('app.invoices.index')" class="inline-flex items-center gap-1.5 text-sm text-fg-muted hover:text-fg"><AppIcon name="arrow-left" class="size-4" /> Invoice</Link>

    <div class="mt-3 flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-2xl font-semibold tracking-tight tabular-nums">{{ invoice.number }}</h1>
                <StatusBadge :status="invoice.status" />
            </div>
            <p class="mt-1 text-fg-muted">{{ invoice.title }}</p>
            <p class="mt-1 text-sm">
                <Link :href="route('app.clients.show', invoice.client.id)" class="font-medium hover:underline">{{ invoice.client.company || invoice.client.name }}</Link>
                <template v-if="invoice.project"> · <Link :href="route('app.projects.show', invoice.project.code)" class="text-fg-muted hover:underline">{{ invoice.project.code }}</Link></template>
                <template v-if="invoice.quote"> · <Link :href="route('app.quotes.show', invoice.quote.id)" class="text-fg-muted hover:underline">{{ invoice.quote.number }}</Link></template>
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a :href="invoice.pdf_url" target="_blank" class="admin-btn admin-btn-ghost"><AppIcon name="download" class="size-4" /> PDF</a>
            <template v-if="state === 'draft'">
                <Link :href="route('app.invoices.edit', invoice.id)" class="admin-btn admin-btn-ghost"><AppIcon name="pencil" class="size-4" /> Edit</Link>
                <button type="button" class="admin-btn admin-btn-ghost text-danger" @click="destroy"><AppIcon name="trash" class="size-4" /></button>
                <button type="button" class="admin-btn admin-btn-accent" @click="issue"><AppIcon name="send" class="size-4" /> Terbitkan & kirim</button>
            </template>
            <template v-else-if="state !== 'void'">
                <Link :href="route('app.invoices.edit', invoice.id)" class="admin-btn admin-btn-ghost"><AppIcon name="pencil" class="size-4" /> Edit</Link>
                <button v-if="outstanding" type="button" class="admin-btn admin-btn-ghost" @click="remind"><AppIcon name="bell" class="size-4" /> Kirim pengingat</button>
                <button v-if="outstanding" type="button" class="admin-btn admin-btn-primary" @click="openRecord"><AppIcon name="wallet" class="size-4" /> Catat pembayaran</button>
            </template>
            <button type="button" class="admin-btn admin-btn-ghost" title="Duplikat" @click="duplicate"><AppIcon name="copy" class="size-4" /></button>
            <button v-if="!['draft', 'void'].includes(state) && !locked" type="button" class="admin-btn admin-btn-ghost text-danger" title="Batalkan invoice" @click="openReason('void')"><AppIcon name="ban" class="size-4" /></button>
        </div>
    </div>

    <!-- Bukti bayar menunggu verifikasi -->
    <section v-for="p in pending" :key="p.id" class="mt-6 rounded-xl border border-warning/50 bg-warning/5 p-4 sm:p-5">
        <div class="flex flex-col gap-4 md:flex-row md:items-start md:justify-between">
            <div>
                <p class="flex items-center gap-2 text-sm font-semibold"><AppIcon name="clock" class="size-4 text-warning" /> Bukti pembayaran menunggu verifikasi</p>
                <p class="mt-2 text-2xl font-semibold tabular-nums">{{ money(p.amount) }}</p>
                <p class="mt-1 text-sm text-fg-muted">{{ p.method.label }}<template v-if="p.account"> → {{ p.account }}</template> · {{ date(p.paid_at) }}<template v-if="p.reference"> · ref {{ p.reference }}</template></p>
                <p class="text-xs text-fg-subtle">Dikirim {{ p.submitted_by }} · {{ dateTime(p.created_at) }}</p>
                <p v-if="p.notes" class="mt-2 rounded-lg bg-card px-3 py-2 text-sm whitespace-pre-line">{{ p.notes }}</p>
                <a v-if="p.proof_url" :href="p.proof_url" target="_blank" class="mt-3 inline-flex items-center gap-1.5 text-sm font-medium text-accent hover:underline"><AppIcon name="paperclip" class="size-4" /> {{ p.proof_name || 'Lihat bukti' }}</a>
            </div>
            <div class="w-full space-y-2 md:w-72">
                <div class="grid grid-cols-2 gap-2">
                    <FormField v-model="withholdingType[p.id]" type="select" label="Potongan pajak" :options="withholdingTypes" />
                    <FormField v-model="withholding[p.id]" type="money" label="Jumlah (opsional)" />
                </div>
                <button v-if="invoice.balance - p.amount > 0" type="button" class="text-xs font-medium text-accent" @click="withholding[p.id] = Math.min(suggest(withholdingType[p.id] || 'pph23'), invoice.balance - p.amount)">Isi {{ rateFor(withholdingType[p.id] || 'pph23') }}% dari DPP ({{ money(Math.min(suggest(withholdingType[p.id] || 'pph23'), Math.max(invoice.balance - p.amount, 0))) }})</button>
                <p :class="['text-xs', p.amount + (Number(withholding[p.id]) || 0) > invoice.balance ? 'font-medium text-danger' : 'text-fg-muted']">
                    Melunasi: {{ money(p.amount + (Number(withholding[p.id]) || 0)) }} dari sisa {{ money(invoice.balance) }}<template v-if="p.amount + (Number(withholding[p.id]) || 0) > invoice.balance"> — melebihi sisa tagihan</template>
                </p>
                <div class="flex gap-2 pt-1">
                    <button type="button" class="admin-btn admin-btn-ghost flex-1 text-danger" @click="openReason('reject', p)">Tolak</button>
                    <button type="button" class="admin-btn admin-btn-accent flex-1" :disabled="p.amount + (Number(withholding[p.id]) || 0) > invoice.balance" @click="verify(p)"><AppIcon name="check" class="size-4" /> Verifikasi</button>
                </div>
            </div>
        </div>
    </section>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="admin-card p-5 lg:col-span-2">
            <dl class="mb-5 grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
                <div><dt class="text-xs text-fg-subtle">Tanggal</dt><dd class="font-medium">{{ date(invoice.issue_date) }}</dd></div>
                <div><dt class="text-xs text-fg-subtle">Jatuh tempo</dt><dd class="font-medium" :class="{ 'text-danger': invoice.overdue }">{{ date(invoice.due_date) }}<span v-if="invoice.overdue" class="block text-xs">telat {{ invoice.days_overdue }} hari</span></dd></div>
                <div><dt class="text-xs text-fg-subtle">Total</dt><dd class="font-medium tabular-nums">{{ money(invoice.total) }}</dd></div>
                <div><dt class="text-xs text-fg-subtle">Sisa</dt><dd class="font-semibold tabular-nums" :class="invoice.balance ? '' : 'text-success'">{{ money(invoice.balance) }}</dd></div>
            </dl>
            <DocumentItems :doc="invoice" show-balance />
            <div v-if="invoice.notes" class="mt-5 rounded-lg bg-surface p-3 text-sm whitespace-pre-line"><span class="font-medium">Catatan:</span> {{ invoice.notes }}</div>
            <p v-if="invoice.void_reason" class="mt-4 text-sm text-danger">Dibatalkan: {{ invoice.void_reason }}</p>
            <p class="mt-4 text-xs text-fg-subtle">
                <template v-if="invoice.sent_at">Dikirim {{ dateTime(invoice.sent_at) }}</template>
                <template v-if="invoice.last_reminded_at"> · pengingat terakhir {{ dateTime(invoice.last_reminded_at) }}</template>
                <template v-if="invoice.paid_at"> · lunas {{ dateTime(invoice.paid_at) }}</template>
            </p>
        </section>

        <aside class="space-y-6">
            <section class="admin-card p-5">
                <h2 class="font-semibold">Pembayaran</h2>
                <ul v-if="payments.length" class="mt-3 space-y-3">
                    <li v-for="p in payments" :key="p.id" class="rounded-lg border border-border p-3 text-sm">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="font-semibold tabular-nums">{{ money(p.settled) }}</p>
                                <p v-if="p.withholding_amount" class="text-xs text-fg-muted">kas {{ money(p.amount) }} + {{ p.withholding_type === 'pph_final' ? 'PPh Final' : 'PPh 23' }} {{ money(p.withholding_amount) }}</p>
                                <p class="text-xs text-fg-muted">{{ p.method.label }} · {{ date(p.paid_at) }}</p>
                            </div>
                            <StatusBadge :status="p.status" />
                        </div>
                        <p v-if="p.rejection_reason" class="mt-1 text-xs text-danger">{{ p.rejection_reason }}</p>
                        <div class="mt-2 flex flex-wrap gap-x-3 gap-y-1 text-xs">
                            <a v-if="p.receipt_url" :href="p.receipt_url" target="_blank" class="font-medium text-accent hover:underline">Kwitansi {{ p.number }}</a>
                            <a v-if="p.proof_url" :href="p.proof_url" target="_blank" class="text-fg-muted hover:underline">Bukti</a>
                            <button v-if="p.status.value === 'verified'" type="button" class="text-fg-muted hover:text-danger" @click="openReason('reverse', p)">Batalkan verifikasi</button>
                        </div>
                        <p v-if="p.verified_by" class="mt-1 text-[11px] text-fg-subtle">Diverifikasi {{ p.verified_by }}</p>
                    </li>
                </ul>
                <p v-else class="mt-2 text-sm text-fg-muted">Belum ada pembayaran.</p>
            </section>

            <section class="admin-card p-5">
                <h2 class="font-semibold">Riwayat</h2>
                <ActivityTimeline :activities="activities" class="mt-3" />
            </section>
        </aside>
    </div>

    <!-- Alasan: tolak / batalkan verifikasi / void -->
    <AppModal :show="!!reasonModal" :title="reasonModal ? reasonCopy[reasonModal.kind].title : ''" :description="reasonModal ? reasonCopy[reasonModal.kind].text : ''" @close="reasonModal = null">
        <form id="reason-form" @submit.prevent="submitReason">
            <FormField v-model="reasonForm.reason" type="textarea" :rows="3" label="Alasan" :error="reasonForm.errors.reason" required />
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="reasonModal = null">Batal</button>
            <button type="submit" form="reason-form" class="admin-btn admin-btn-danger" :disabled="reasonForm.processing">{{ reasonModal ? reasonCopy[reasonModal.kind].button : '' }}</button>
        </template>
    </AppModal>

    <!-- Catat pembayaran -->
    <AppModal :show="showRecord" title="Catat pembayaran" description="Untuk dana yang sudah kamu cek di mutasi rekening. Langsung terverifikasi & kwitansi dikirim ke klien." @close="showRecord = false">
        <form id="record-form" class="grid grid-cols-1 gap-4 sm:grid-cols-2" @submit.prevent="submitRecord">
            <FormField v-model="record.amount" type="money" label="Uang diterima" :error="recordAmountError" required />
            <div>
                <FormField v-model="record.withholding_amount" type="money" label="Pajak dipotong klien (opsional)" :error="record.errors.withholding_amount" />
                <button type="button" class="mt-1 text-xs font-medium text-accent" @click="applyPph">Hitung {{ rateFor(record.withholding_type) }}% dari DPP</button>
            </div>
            <FormField v-model="record.withholding_type" type="select" label="Jenis potongan" :options="withholdingTypes" />
            <FormField v-model="record.method" type="select" label="Metode" :options="methods" />
            <FormField v-model="record.payment_account_id" type="select" label="Ke rekening" :options="accountOptions" empty-option="—" />
            <FormField v-model="record.paid_at" type="date" label="Tanggal diterima" :error="record.errors.paid_at" required />
            <FormField v-model="record.reference" label="Referensi (opsional)" />
            <FormField v-model="record.notes" type="textarea" :rows="2" label="Catatan internal" class="sm:col-span-2" />
            <label class="sm:col-span-2">
                <span class="admin-label">Bukti (opsional)</span>
                <input type="file" accept="image/*,application/pdf" class="admin-input py-1.5" @input="record.proof = $event.target.files[0]" />
                <p v-if="record.errors.proof" class="mt-1.5 text-[13px] text-danger">{{ record.errors.proof }}</p>
            </label>
            <p :class="['rounded-lg px-3 py-2 text-sm sm:col-span-2', recordOver ? 'bg-danger/10 text-danger' : recordSettled === invoice.balance ? 'bg-success/10 text-success' : 'bg-surface text-fg-muted']">
                Melunasi <strong class="tabular-nums">{{ money(recordSettled) }}</strong> dari sisa <strong class="tabular-nums">{{ money(invoice.balance) }}</strong>
                <template v-if="recordOver"> — melebihi sisa tagihan.</template>
                <template v-else-if="recordSettled === invoice.balance"> — lunas.</template>
                <template v-else-if="recordSettled"> — sisa {{ money(invoice.balance - recordSettled) }}.</template>
            </p>
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="showRecord = false">Batal</button>
            <button type="submit" form="record-form" class="admin-btn admin-btn-primary" :disabled="record.processing || !recordSettled || recordOver">Simpan & kirim kwitansi</button>
        </template>
    </AppModal>
</template>
