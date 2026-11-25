<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import FormField from '../../../components/FormField.vue';
import LineItemsEditor from '../../../components/LineItemsEditor.vue';
import DocumentItems from '../../../components/DocumentItems.vue';
import { confirmDialog } from '../../../lib/confirm';
import { date, money } from '../../../lib/format';

const props = defineProps({
    invoice: Object,
    defaults: Object,
    clients: Array,
    projects: Array,
    ppnEnabled: Boolean,
    ppnRate: Number,
    termsByLocale: Object,
});

const editing = computed(() => !!props.invoice);
const locked = computed(() => !!props.invoice?.locked);
const issued = computed(() => editing.value && props.invoice.state !== 'draft');

const source = props.invoice
    ? {
        client_id: props.invoice.client_id,
        client_project_id: props.invoice.client_project_id,
        title: props.invoice.title,
        issue_date: props.invoice.issue_date,
        due_date: props.invoice.due_date,
        items: props.invoice.items.map((i) => ({ description: i.description, qty: i.qty, unit: i.unit, price: i.price })),
        discount: props.invoice.discount,
        ppn: props.invoice.ppn_rate > 0,
        notes: props.invoice.notes ?? '',
        terms: props.invoice.terms ?? '',
    }
    : { ...props.defaults, items: props.defaults.items.map((i) => ({ ...i })) };

const form = useForm({ ...source, issue: false });

const clientOptions = computed(() => props.clients.map((c) => ({ value: c.id, label: `${c.name}${c.company ? ' — ' + c.company : ''}` })));
const projectOptions = computed(() => props.projects.filter((p) => p.client_id === form.client_id).map((p) => ({ value: p.id, label: `${p.code} — ${p.title}` })));

// Ganti klien → project lama yang bukan milik klien itu dilepas, dan syarat default ikut bahasa
// klien (bila belum diubah manual) agar klien berbahasa Inggris tidak menerima syarat berbahasa Indonesia.
watch(() => form.client_id, () => {
    const locale = props.clients.find((c) => c.id === form.client_id)?.locale === 'en' ? 'en' : 'id';
    if (Object.values(props.termsByLocale ?? {}).includes(form.terms)) form.terms = props.termsByLocale[locale];
    if (form.client_project_id && !projectOptions.value.some((p) => p.value === form.client_project_id)) form.client_project_id = null;
});

const editor = ref(null);
const newTotal = () => (locked.value ? props.invoice.total : editor.value?.total ?? 0);

const confirmIssue = () => {
    const client = props.clients.find((c) => c.id === form.client_id);
    const project = props.projects.find((p) => p.id === form.client_project_id);
    return confirmDialog({
        title: 'Simpan & kirim invoice ke klien?',
        message: 'Cek sekali lagi sebelum terkirim. Kesalahan nominal setelah terbit harus dikoreksi lewat revisi atau pembatalan.',
        icon: 'send',
        details: [
            { label: 'Klien', value: client ? client.company || client.name : '—' },
            { label: 'Dikirim ke', value: client?.email ?? '—' },
            { label: 'Judul', value: form.title || '—' },
            project && { label: 'Project', value: project.code },
            { label: 'Jatuh tempo', value: form.due_date ? date(form.due_date) : '—' },
            { label: 'Rincian', value: `${form.items.length} item` },
            { label: 'Total tagihan', value: money(newTotal()), strong: true },
        ],
        notesTitle: 'Setelah dikirim:',
        notes: [
            'Invoice mendapat nomor resmi dan tidak bisa dihapus lagi, hanya bisa dibatalkan.',
            'Email + PDF langsung dikirim ke klien dan invoice muncul di portal klien.',
            'Piutang & pendapatan otomatis tercatat di pembukuan.',
        ],
        acknowledge: 'Saya sudah mengecek klien, rincian, dan total invoice ini.',
        confirmText: 'Simpan & kirim',
    });
};

// Invoice yang sudah terbit: perubahan langsung tampil ke klien & mengoreksi pembukuan.
const confirmRevision = () => {
    const before = props.invoice.total;
    const after = newTotal();
    return confirmDialog({
        title: 'Simpan perubahan invoice terbit?',
        message: `${props.invoice.number} sudah dikirim ke klien.`,
        tone: 'warning',
        details: [
            { label: 'Total sebelumnya', value: money(before) },
            { label: 'Total baru', value: money(after), strong: true },
            before !== after && { label: 'Selisih', value: `${after > before ? '+' : '−'} ${money(Math.abs(after - before))}` },
        ],
        notes: [
            'Perubahan langsung terlihat di portal & PDF klien (tanpa email ulang).',
            before !== after ? 'Pembukuan otomatis dikoreksi sesuai total baru.' : null,
            'Perubahan tercatat di riwayat invoice sebagai revisi.',
        ],
        acknowledge: before !== after ? 'Perubahan nominal ini sudah disepakati dengan klien.' : undefined,
        confirmText: 'Simpan perubahan',
    });
};

const submit = async (issue = false) => {
    if (issue && !(await confirmIssue())) return;
    if (!issue && issued.value && !locked.value && !(await confirmRevision())) return;

    form.issue = issue;
    editing.value
        ? form.put(route('app.invoices.update', props.invoice.id), { preserveScroll: true })
        : form.post(route('app.invoices.store'), { preserveScroll: true });
};
</script>

<template>
    <Head :title="editing ? `Edit ${invoice.number}` : 'Invoice baru'" />

    <Link :href="editing ? route('app.invoices.show', invoice.id) : route('app.invoices.index')" class="inline-flex items-center gap-1.5 text-sm text-fg-muted hover:text-fg">
        <AppIcon name="arrow-left" class="size-4" /> {{ editing ? invoice.number : 'Invoice' }}
    </Link>
    <h1 class="mt-3 text-2xl font-semibold tracking-tight">{{ editing ? `Edit invoice ${invoice.number}` : 'Invoice baru' }}</h1>

    <div v-if="locked" class="mt-4 flex gap-3 rounded-xl border border-warning/40 bg-warning/10 p-4 text-sm">
        <AppIcon name="lock" class="mt-0.5 size-4 shrink-0 text-warning" />
        <p>Invoice ini sudah ada pembayaran terverifikasi, jadi rincian tagihan dikunci. Kamu masih bisa mengubah jatuh tempo, catatan, dan syarat.</p>
    </div>
    <div v-else-if="issued" class="mt-4 flex gap-3 rounded-xl border border-info/40 bg-info/10 p-4 text-sm">
        <AppIcon name="alert" class="mt-0.5 size-4 shrink-0 text-info" />
        <p>Invoice ini sudah terkirim ke klien. Perubahan langsung terlihat di portal dan tercatat sebagai revisi.</p>
    </div>

    <form class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3" @submit.prevent="submit(false)">
        <div class="space-y-6 lg:col-span-2">
            <section class="admin-card space-y-4 p-5">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <FormField v-if="!editing" v-model="form.client_id" type="select" label="Klien" :options="clientOptions" empty-option="— Pilih klien —" :error="form.errors.client_id" required />
                    <FormField v-if="!editing" v-model="form.client_project_id" type="select" label="Project (opsional)" :options="projectOptions" empty-option="— Tanpa project —" :error="form.errors.client_project_id" />
                    <FormField v-model="form.title" label="Judul tagihan" placeholder="mis. Website PT Maju — Termin 1 (DP 50%)" class="sm:col-span-2" :error="form.errors.title" required />
                </div>
            </section>

            <section class="admin-card p-5">
                <h2 class="mb-4 font-semibold">Rincian</h2>
                <DocumentItems v-if="locked" :doc="invoice" show-balance />
                <LineItemsEditor v-else ref="editor" v-model:items="form.items" v-model:discount="form.discount" v-model:ppn="form.ppn" :errors="form.errors" :ppn-enabled="ppnEnabled || form.ppn" :ppn-rate="ppnEnabled ? ppnRate : invoice?.ppn_rate ?? 0" />
            </section>

            <section class="admin-card grid gap-4 p-5">
                <FormField v-model="form.notes" type="textarea" :rows="3" label="Catatan untuk klien (opsional)" :error="form.errors.notes" />
                <FormField v-model="form.terms" type="textarea" :rows="3" label="Syarat & ketentuan" hint="Default bisa diubah di Pengaturan → Tagihan & pajak." :error="form.errors.terms" />
            </section>
        </div>

        <aside class="space-y-4">
            <section class="admin-card space-y-4 p-5 lg:sticky lg:top-20">
                <FormField v-if="!locked" v-model="form.issue_date" type="date" label="Tanggal invoice" :error="form.errors.issue_date" />
                <FormField v-model="form.due_date" type="date" label="Jatuh tempo" :error="form.errors.due_date" required />
                <div class="flex flex-col gap-2 border-t border-border pt-4">
                    <button v-if="!issued" type="button" class="admin-btn admin-btn-accent w-full" :disabled="form.processing" @click="submit(true)">
                        <AppIcon name="send" class="size-4" /> Simpan & kirim ke klien
                    </button>
                    <button type="submit" class="admin-btn w-full" :class="issued ? 'admin-btn-primary' : 'admin-btn-ghost'" :disabled="form.processing">
                        {{ issued ? 'Simpan perubahan' : 'Simpan sebagai draf' }}
                    </button>
                    <p v-if="!issued" class="text-xs text-fg-muted">Kirim = invoice diberi nomor, dikirim ke email klien (PDF terlampir), dan muncul di portal.</p>
                </div>
            </section>
        </aside>
    </form>
</template>
