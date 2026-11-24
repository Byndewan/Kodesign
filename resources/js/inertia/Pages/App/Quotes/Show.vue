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
const toInvoice = () => router.post(route('app.quotes.invoice', props.quote.id));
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
            <button v-if="state === 'accepted'" type="button" class="admin-btn admin-btn-primary" @click="toInvoice"><AppIcon name="receipt" class="size-4" /> Buat invoice</button>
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
</template>
