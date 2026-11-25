<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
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

const props = defineProps({ quote: Object, invoices: Array, activities: Array });

const visit = { preserveScroll: true };
const state = computed(() => props.quote.status.value);
const editable = computed(() => ['draft', 'sent', 'expired'].includes(state.value));

const send = async () => {
    const q = props.quote;
    const resend = state.value !== 'draft';
    const ok = await confirmDialog({
        title: resend ? 'Kirim ulang penawaran ini?' : 'Kirim penawaran ini?',
        message: 'Cek sekali lagi sebelum terkirim. Klien bisa langsung menerima penawaran ini secara online.',
        icon: 'send',
        details: [
            { label: 'Kepada', value: q.recipient_company || q.recipient_name },
            { label: 'Dikirim ke', value: q.recipient_email },
            { label: 'Judul', value: q.title },
            q.valid_until && { label: 'Berlaku sampai', value: date(q.valid_until) },
            { label: 'Rincian', value: `${q.items.length} item` },
            { label: 'Total penawaran', value: money(q.total), strong: true },
        ],
        notesTitle: 'Setelah dikirim:',
        notes: ['Email berisi PDF dan link penawaran dikirim ke klien.', 'Bila klien menerima, harga & rincian ini menjadi dasar invoice.'],
        acknowledge: 'Saya sudah mengecek penerima, rincian, dan total penawaran ini.',
        confirmText: resend ? 'Kirim ulang' : 'Kirim penawaran',
    });
    if (ok) router.post(route('app.quotes.send', props.quote.id), {}, visit);
};
const duplicate = () => router.post(route('app.quotes.duplicate', props.quote.id));
// ================================================================ buat invoice: penuh atau termin
const addDays = (days) => {
    const d = new Date();
    d.setDate(d.getDate() + days);
    return d.toLocaleDateString('sv-SE');
};
const showInvoice = ref(false);
const invoiceForm = useForm({ mode: 'full', rows: [] });
const openInvoice = () => {
    invoiceForm.clearErrors();
    invoiceForm.mode = 'full';
    invoiceForm.rows = [
        { label: 'Termin 1 — DP', percent: 50, due_date: addDays(7) },
        { label: 'Pelunasan', percent: 50, due_date: addDays(30) },
    ];
    showInvoice.value = true;
};
const dpp = computed(() => Math.max((props.quote.subtotal || 0) - (props.quote.discount || 0), 0));
const percentTotal = computed(() => invoiceForm.rows.reduce((sum, r) => sum + (Number(r.percent) || 0), 0));
const isFull = computed(() => Math.abs(percentTotal.value - 100) < 0.0001);
const rowAmounts = computed(() => {
    const amounts = invoiceForm.rows.map((r) => Math.round((dpp.value * (Number(r.percent) || 0)) / 100));
    // Sama seperti server: termin terakhir menyerap selisih pembulatan bila total tepat 100%.
    if (isFull.value && amounts.length) amounts[amounts.length - 1] = dpp.value - amounts.slice(0, -1).reduce((a, b) => a + b, 0);
    const rate = props.quote.ppn_rate || 0;
    return amounts.map((base) => base + Math.round((base * rate) / 100));
});
const addRow = () => invoiceForm.rows.push({
    label: `Termin ${invoiceForm.rows.length + 1}`,
    percent: Math.max(Math.round((100 - percentTotal.value) * 100) / 100, 0),
    due_date: addDays(30 * invoiceForm.rows.length),
});
const rowError = (i, field) => invoiceForm.errors[`rows.${i}.${field}`];
const percentInvalid = computed(() => invoiceForm.mode === 'installments' && (percentTotal.value <= 0 || percentTotal.value > 100.0001));
const submitInvoice = () => invoiceForm
    .transform((data) => (data.mode === 'full' ? { mode: 'full' } : data))
    .post(route('app.quotes.invoice', props.quote.id), { preserveScroll: true, onSuccess: () => (showInvoice.value = false) });
// Invoice yang dibatalkan tidak dihitung sebagai tagihan ganda.
const activeInvoices = computed(() => props.invoices.filter((i) => i.state !== 'void'));
const invoiceModes = [
    { value: 'full', title: 'Invoice penuh', desc: 'Satu invoice senilai seluruh penawaran.' },
    { value: 'installments', title: 'Termin', desc: 'Dibagi beberapa invoice, mis. DP 50% + pelunasan.' },
];
const destroy = async () => {
    const ok = await confirmDialog({ title: 'Hapus penawaran ini?', message: `${props.quote.number} akan dihapus permanen.`, tone: 'danger', confirmText: 'Hapus' });
    if (ok) router.delete(route('app.quotes.destroy', props.quote.id));
};

const copied = ref(false);
const copyLink = async () => {
    await navigator.clipboard.writeText(props.quote.public_url);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
};

const respond = ref(null); // true = diterima, false = ditolak
const respondForm = useForm({ accept: true, name: '', reason: '' });
const openRespond = (accept) => {
    respondForm.reset();
    respondForm.accept = accept;
    respondForm.name = accept ? props.quote.recipient_name : '';
    respond.value = accept;
};
const submitRespond = () => respondForm.post(route('app.quotes.respond', props.quote.id), { ...visit, onSuccess: () => (respond.value = null) });

let stop = () => {};
onMounted(() => (stop = listen('admin', '.billing.changed', () => reloadSoon(['quote', 'invoices', 'activities']))));
onBeforeUnmount(() => stop());
</script>

<template>
    <Head :title="quote.number" />

    <Link :href="route('app.quotes.index')" class="inline-flex items-center gap-1.5 text-sm text-fg-muted hover:text-fg"><AppIcon name="arrow-left" class="size-4" /> Penawaran</Link>

    <div class="mt-3 flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-2xl font-semibold tracking-tight tabular-nums">{{ quote.number }}</h1>
                <StatusBadge :status="quote.status" />
            </div>
            <p class="mt-1 text-fg-muted">{{ quote.title }}</p>
            <p class="mt-1 text-sm">
                {{ quote.recipient_company || quote.recipient_name }} · {{ quote.recipient_email }}
                <template v-if="quote.lead"> · <Link :href="route('app.leads.show', quote.lead.id)" class="text-accent hover:underline">lead</Link></template>
                <template v-if="quote.project"> · <Link :href="route('app.projects.show', quote.project.code)" class="text-accent hover:underline">{{ quote.project.code }}</Link></template>
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a :href="quote.pdf_url" target="_blank" class="admin-btn admin-btn-ghost"><AppIcon name="download" class="size-4" /> PDF</a>
            <button v-if="state !== 'draft'" type="button" class="admin-btn admin-btn-ghost" @click="copyLink"><AppIcon :name="copied ? 'check' : 'link'" class="size-4" /> {{ copied ? 'Tersalin' : 'Salin link' }}</button>
            <Link v-if="editable" :href="route('app.quotes.edit', quote.id)" class="admin-btn admin-btn-ghost"><AppIcon name="pencil" class="size-4" /> Edit</Link>
            <button type="button" class="admin-btn admin-btn-ghost" title="Duplikat" @click="duplicate"><AppIcon name="copy" class="size-4" /></button>
            <button v-if="!invoices.length" type="button" class="admin-btn admin-btn-ghost text-danger" title="Hapus" @click="destroy"><AppIcon name="trash" class="size-4" /></button>
            <button v-if="editable" type="button" class="admin-btn admin-btn-accent" @click="send"><AppIcon name="send" class="size-4" /> {{ state === 'draft' ? 'Kirim' : 'Kirim ulang' }}</button>
            <button v-if="state === 'accepted'" type="button" class="admin-btn admin-btn-primary" @click="openInvoice"><AppIcon name="receipt" class="size-4" /> Buat invoice</button>
        </div>
    </div>

    <div v-if="state === 'sent'" class="mt-6 flex flex-col gap-3 rounded-xl border border-info/40 bg-info/5 p-4 text-sm sm:flex-row sm:items-center sm:justify-between">
        <p>
            Menunggu tanggapan penerima.
            <template v-if="quote.viewed_at">Sudah dibuka {{ dateTime(quote.viewed_at) }}.</template>
            <template v-else>Belum dibuka.</template>
        </p>
        <div class="flex gap-2">
            <button type="button" class="admin-btn admin-btn-ghost" @click="openRespond(false)">Tandai ditolak</button>
            <button type="button" class="admin-btn admin-btn-ghost" @click="openRespond(true)"><AppIcon name="check" class="size-4" /> Tandai diterima</button>
        </div>
    </div>
    <div v-else-if="state === 'accepted'" class="mt-6 rounded-xl border border-success/40 bg-success/5 p-4 text-sm">
        ✓ Diterima oleh <strong>{{ quote.accepted_by_name }}</strong> · {{ dateTime(quote.responded_at) }}.
        <template v-if="!quote.client && quote.lead">Buka <Link :href="route('app.leads.show', quote.lead.id)" class="font-medium text-accent hover:underline">lead</Link> lalu klik <strong>Deal</strong> untuk membuat klien & project.</template>
    </div>
    <div v-else-if="state === 'declined'" class="mt-6 rounded-xl border border-danger/40 bg-danger/5 p-4 text-sm">
        Ditolak · {{ dateTime(quote.responded_at) }}<template v-if="quote.decline_reason">: “{{ quote.decline_reason }}”</template>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="admin-card p-5 lg:col-span-2">
            <dl class="mb-5 grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
                <div><dt class="text-xs text-fg-subtle">Tanggal</dt><dd class="font-medium">{{ date(quote.issue_date) }}</dd></div>
                <div><dt class="text-xs text-fg-subtle">Berlaku sampai</dt><dd class="font-medium">{{ date(quote.valid_until) }}</dd></div>
                <div><dt class="text-xs text-fg-subtle">Bahasa</dt><dd class="font-medium">{{ quote.locale === 'en' ? 'English' : 'Indonesia' }}</dd></div>
                <div><dt class="text-xs text-fg-subtle">Total</dt><dd class="font-semibold tabular-nums">{{ money(quote.total) }}</dd></div>
            </dl>
            <DocumentItems :doc="quote" />
            <div v-if="quote.notes" class="mt-5 rounded-lg bg-surface p-3 text-sm whitespace-pre-line">{{ quote.notes }}</div>
        </section>

        <aside class="space-y-6">
            <section v-if="invoices.length" class="admin-card p-5">
                <h2 class="font-semibold">Invoice</h2>
                <ul class="mt-3 space-y-2">
                    <li v-for="inv in invoices" :key="inv.id">
                        <Link :href="route('app.invoices.show', inv.id)" class="flex items-center justify-between gap-2 rounded-lg border border-border p-3 text-sm hover:border-border-strong">
                            <span class="font-medium">{{ inv.number }}</span><StatusBadge :status="inv.status" />
                        </Link>
                    </li>
                </ul>
            </section>
            <section class="admin-card p-5">
                <h2 class="font-semibold">Riwayat</h2>
                <ActivityTimeline :activities="activities" class="mt-3" />
            </section>
        </aside>
    </div>

    <AppModal :show="respond !== null" :title="respond ? 'Tandai penawaran diterima' : 'Tandai penawaran ditolak'" description="Untuk persetujuan yang diterima di luar link (mis. WhatsApp atau telepon)." @close="respond = null">
        <form id="respond-form" @submit.prevent="submitRespond">
            <FormField v-if="respond" v-model="respondForm.name" label="Disetujui oleh" :error="respondForm.errors.name" />
            <FormField v-else v-model="respondForm.reason" type="textarea" :rows="3" label="Alasan (opsional)" />
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="respond = null">Batal</button>
            <button type="submit" form="respond-form" class="admin-btn" :class="respond ? 'admin-btn-accent' : 'admin-btn-danger'" :disabled="respondForm.processing">Simpan</button>
        </template>
    </AppModal>

    <AppModal :show="showInvoice" title="Buat invoice dari penawaran" :description="`${quote.number} · total ${money(quote.total)}`" width="max-w-2xl" @close="showInvoice = false">
        <form id="invoice-form" class="space-y-4" @submit.prevent="submitInvoice">
            <p v-if="activeInvoices.length" class="rounded-lg border border-warning/40 bg-warning/10 p-3 text-sm">
                Penawaran ini sudah punya {{ activeInvoices.length }} invoice aktif ({{ activeInvoices.map((i) => i.number).join(', ') }}). Pastikan tidak menagih dua kali.
            </p>

            <div class="grid gap-3 sm:grid-cols-2" role="radiogroup" aria-label="Jenis invoice">
                <label v-for="opt in invoiceModes" :key="opt.value"
                       class="flex cursor-pointer gap-3 rounded-xl border p-4 text-sm transition"
                       :class="invoiceForm.mode === opt.value ? 'border-accent bg-accent/5' : 'border-border hover:border-border-strong'">
                    <input v-model="invoiceForm.mode" type="radio" name="mode" :value="opt.value" class="mt-0.5">
                    <span><span class="block font-medium">{{ opt.title }}</span><span class="mt-0.5 block text-fg-muted">{{ opt.desc }}</span></span>
                </label>
            </div>

            <template v-if="invoiceForm.mode === 'installments'">
                <p class="text-sm text-fg-muted">
                    Persentase dihitung dari nilai sebelum PPN ({{ money(dpp) }})<template v-if="quote.ppn_rate > 0">; PPN {{ quote.ppn_rate }}% ditambahkan di tiap invoice</template>.
                    Semua termin dibuat sebagai draf di project — terbitkan satu per satu saat waktunya menagih.
                </p>
                <div class="space-y-3">
                    <div v-for="(row, i) in invoiceForm.rows" :key="i" class="grid grid-cols-12 items-start gap-2 rounded-lg border border-border p-3">
                        <div class="col-span-12 sm:col-span-5">
                            <label class="text-xs text-fg-subtle" :for="`row-label-${i}`">Nama termin</label>
                            <input :id="`row-label-${i}`" v-model="row.label" type="text" class="admin-input mt-1" maxlength="100">
                            <p v-if="rowError(i, 'label')" class="mt-1 text-xs text-danger">{{ rowError(i, 'label') }}</p>
                        </div>
                        <div class="col-span-4 sm:col-span-2">
                            <label class="text-xs text-fg-subtle" :for="`row-percent-${i}`">%</label>
                            <input :id="`row-percent-${i}`" v-model.number="row.percent" type="number" min="0.01" max="100" step="0.01" class="admin-input mt-1 tabular-nums">
                            <p v-if="rowError(i, 'percent')" class="mt-1 text-xs text-danger">{{ rowError(i, 'percent') }}</p>
                        </div>
                        <div class="col-span-6 sm:col-span-4">
                            <label class="text-xs text-fg-subtle" :for="`row-due-${i}`">Jatuh tempo</label>
                            <input :id="`row-due-${i}`" v-model="row.due_date" type="date" class="admin-input mt-1">
                            <p v-if="rowError(i, 'due_date')" class="mt-1 text-xs text-danger">{{ rowError(i, 'due_date') }}</p>
                        </div>
                        <div class="col-span-2 flex justify-end pt-6 sm:col-span-1">
                            <button v-if="invoiceForm.rows.length > 1" type="button" class="admin-btn admin-btn-ghost px-2 text-danger" title="Hapus termin" aria-label="Hapus termin" @click="invoiceForm.rows.splice(i, 1)"><AppIcon name="trash" class="size-4" /></button>
                        </div>
                        <p class="col-span-12 text-xs text-fg-muted">Ditagih <strong class="tabular-nums text-fg">{{ money(rowAmounts[i]) }}</strong><template v-if="quote.ppn_rate > 0"> (termasuk PPN)</template></p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                    <button v-if="invoiceForm.rows.length < 12" type="button" class="admin-btn admin-btn-ghost" @click="addRow"><AppIcon name="plus" class="size-4" /> Tambah termin</button>
                    <span class="tabular-nums" :class="percentInvalid ? 'text-danger' : isFull ? 'text-success' : 'text-warning'">
                        Total {{ Math.round(percentTotal * 100) / 100 }}%<template v-if="percentTotal > 100.0001"> — maksimal 100%</template><template v-else-if="!isFull"> — sisa {{ Math.round((100 - percentTotal) * 100) / 100 }}% belum ditagih</template>
                    </span>
                </div>
                <p v-if="invoiceForm.errors.rows" class="text-sm text-danger">{{ invoiceForm.errors.rows }}</p>
            </template>
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="showInvoice = false">Batal</button>
            <button type="submit" form="invoice-form" class="admin-btn admin-btn-primary" :disabled="invoiceForm.processing || percentInvalid">
                {{ invoiceForm.mode === 'full' ? 'Buat invoice' : `Buat ${invoiceForm.rows.length} invoice termin` }}
            </button>
        </template>
    </AppModal>
</template>
