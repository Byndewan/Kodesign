<script setup>
import { computed, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import AppModal from '../../../components/AppModal.vue';
import FormField from '../../../components/FormField.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import EmptyState from '../../../components/EmptyState.vue';
import LineItemsEditor from '../../../components/LineItemsEditor.vue';
import { date, money } from '../../../lib/format';
import { confirmDialog } from '../../../lib/confirm';

const props = defineProps({ templates: Array, monthlyRecurring: Number, clients: Array, projects: Array, intervals: Array, ppnEnabled: Boolean, ppnRate: Number, dueDays: Number });

const visit = { preserveScroll: true };
const editing = ref(null);
const firstOfNextMonth = () => {
    const d = new Date();
    return new Date(d.getFullYear(), d.getMonth() + 1, 1).toLocaleDateString('sv-SE');
};
const form = useForm({
    client_id: null, client_project_id: null, title: '', items: [], discount: 0, ppn: false,
    every_months: 1, next_issue_date: '', end_date: '', due_days: 14, auto_send: true, is_active: true, notes: '',
});
const projectOptions = computed(() => props.projects.filter((p) => p.client_id === form.client_id).map((p) => ({ value: p.id, label: `${p.code} — ${p.title}` })));
watch(() => form.client_id, () => {
    if (form.client_project_id && !projectOptions.value.some((p) => p.value === form.client_project_id)) form.client_project_id = null;
});

const open = (tpl = null, preset = {}) => {
    form.reset();
    form.clearErrors();
    if (tpl) {
        Object.assign(form, {
            client_id: tpl.client_id, client_project_id: tpl.client_project_id, title: tpl.title, discount: tpl.discount, ppn: tpl.ppn,
            every_months: tpl.every_months, next_issue_date: tpl.next_issue_date, end_date: tpl.end_date ?? '', due_days: tpl.due_days,
            auto_send: tpl.auto_send, is_active: tpl.is_active, notes: tpl.notes ?? '',
        });
        form.items = tpl.items.map((i) => ({ ...i }));
    } else {
        form.items = [{ description: 'Maintenance & support website (hosting, update keamanan, backup, perubahan minor)', qty: 1, unit: 'bulan', price: 0 }];
        form.title = 'Maintenance website';
        form.next_issue_date = firstOfNextMonth();
        form.due_days = props.dueDays;
        Object.assign(form, preset);
    }
    editing.value = tpl ?? {};
};
const save = () => editing.value.id
    ? form.transform((d) => ({ ...d, end_date: d.end_date || null })).put(route('app.recurring.update', editing.value.id), { ...visit, onSuccess: () => (editing.value = null) })
    : form.transform((d) => ({ ...d, end_date: d.end_date || null })).post(route('app.recurring.store'), { ...visit, onSuccess: () => (editing.value = null) });
const toggle = (tpl) => router.post(route('app.recurring.toggle', tpl.id), {}, visit);
const issueNow = async (tpl) => {
    const ok = await confirmDialog({
        title: 'Terbitkan invoice periode berikutnya sekarang?',
        message: 'Invoice dibuat dari jadwal ini lebih awal dari tanggal otomatisnya.',
        icon: 'send',
        details: [
            { label: 'Jadwal', value: tpl.title },
            { label: 'Klien', value: tpl.client },
            { label: 'Periode', value: date(tpl.next_issue_date) },
            { label: 'Total tagihan', value: money(tpl.amount), strong: true },
        ],
        notes: ['Invoice langsung terbit, dikirim ke email klien, dan tercatat di pembukuan.', 'Jadwal otomatis berikutnya bergeser ke periode setelahnya.'],
        acknowledge: 'Saya sudah mengecek klien dan nominal tagihan ini.',
        confirmText: 'Terbitkan sekarang',
    });
    if (ok) router.post(route('app.recurring.issue', tpl.id));
};
const destroy = async () => {
    const ok = await confirmDialog({ title: 'Hapus jadwal ini?', message: 'Invoice berikutnya tidak akan dibuat lagi. Invoice yang sudah terbit tetap ada.', tone: 'danger', confirmText: 'Hapus jadwal' });
    if (ok) router.delete(route('app.recurring.destroy', editing.value.id), { ...visit, onSuccess: () => (editing.value = null) });
};

// Dibuka dari tab Keuangan project (?project=ID) → langsung isi klien & project.
onMounted(() => {
    const projectId = Number(new URLSearchParams(window.location.search).get('project'));
    const project = props.projects.find((p) => p.id === projectId);
    if (project) open(null, { client_id: project.client_id, client_project_id: project.id, title: `Maintenance ${project.title}` });
});
</script>

<template>
    <Head title="Invoice berulang" />

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Invoice berulang</h1>
            <p class="mt-1 text-sm text-fg-muted">Maintenance, retainer, atau langganan: invoice terbit & terkirim otomatis setiap pagi pada tanggalnya.</p>
        </div>
        <button type="button" class="admin-btn admin-btn-primary" :disabled="!clients.length" @click="open()"><AppIcon name="plus" class="size-4" /> Jadwal baru</button>
    </div>

    <div class="admin-card mt-6 w-fit p-4">
        <p class="text-xs text-fg-muted">Pendapatan berulang aktif (rata-rata per bulan, sebelum PPN)</p>
        <p class="mt-1 text-xl font-semibold tabular-nums">{{ money(monthlyRecurring) }}</p>
    </div>

    <div class="mt-4 space-y-3">
        <section v-for="tpl in templates" :key="tpl.id" class="admin-card p-4" :class="{ 'opacity-60': !tpl.is_active }">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="font-semibold">{{ tpl.title }}</p>
                        <StatusBadge :status="tpl.is_active ? { label: tpl.interval, tone: 'info' } : { label: 'Dijeda / selesai', tone: 'neutral' }" />
                        <span v-if="!tpl.auto_send" class="text-[11px] text-fg-subtle">draf dulu</span>
                    </div>
                    <p class="mt-0.5 text-sm text-fg-muted">{{ tpl.client }}<template v-if="tpl.project"> · {{ tpl.project }}</template></p>
                    <p class="mt-1 text-xs text-fg-subtle">
                        <template v-if="tpl.is_active">Berikutnya {{ date(tpl.next_issue_date) }}</template>
                        <template v-if="tpl.end_date"> · sampai {{ date(tpl.end_date) }}</template>
                        · {{ tpl.invoices_count }} invoice terbit
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="font-semibold tabular-nums">{{ money(tpl.amount) }}</span>
                    <button v-if="tpl.is_active" type="button" class="admin-btn admin-btn-ghost h-8 text-xs" @click="issueNow(tpl)">Terbitkan sekarang</button>
                    <button type="button" class="admin-btn admin-btn-ghost h-8 text-xs" @click="toggle(tpl)">{{ tpl.is_active ? 'Jeda' : 'Lanjutkan' }}</button>
                    <button type="button" class="admin-icon-btn size-8" aria-label="Edit" @click="open(tpl)"><AppIcon name="pencil" class="size-4" /></button>
                </div>
            </div>
            <div v-if="tpl.recent.length" class="mt-3 flex flex-wrap gap-2">
                <Link v-for="inv in tpl.recent" :key="inv.id" :href="route('app.invoices.show', inv.id)" class="inline-flex items-center gap-2 rounded-lg border border-border px-2 py-1 text-xs hover:border-border-strong">
                    {{ inv.number }} <StatusBadge :status="inv.status" />
                </Link>
            </div>
        </section>
        <div v-if="!templates.length" class="admin-card"><EmptyState icon="refresh" title="Belum ada jadwal" text="Buat jadwal maintenance bulanan/tahunan untuk klien yang websitenya sudah live." /></div>
    </div>

    <AppModal :show="editing !== null" :title="editing?.id ? 'Edit jadwal' : 'Jadwal invoice berulang'" width="max-w-3xl" @close="editing = null">
        <form id="recurring-form" class="space-y-5" @submit.prevent="save">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <FormField v-model="form.client_id" type="select" label="Klien" :options="clients" empty-option="— Pilih klien —" :error="form.errors.client_id" required />
                <FormField v-model="form.client_project_id" type="select" label="Project (opsional)" :options="projectOptions" empty-option="— Tanpa project —" />
                <FormField v-model="form.title" label="Judul" hint="Periode ditambahkan otomatis, mis. “— Desember 2026”." class="sm:col-span-2" :error="form.errors.title" required />
                <FormField v-model.number="form.every_months" type="select" label="Setiap" :options="intervals" />
                <FormField v-model="form.next_issue_date" type="date" :label="editing?.id ? 'Terbit berikutnya' : 'Terbit pertama'" :error="form.errors.next_issue_date" required />
                <FormField v-model="form.end_date" type="date" label="Berhenti setelah (opsional)" :error="form.errors.end_date" />
                <FormField v-model.number="form.due_days" type="number" min="0" label="Jatuh tempo (hari)" :error="form.errors.due_days" />
            </div>
            <LineItemsEditor v-model:items="form.items" v-model:discount="form.discount" v-model:ppn="form.ppn" :errors="form.errors" :ppn-enabled="ppnEnabled" :ppn-rate="ppnRate" />
            <FormField v-model="form.notes" type="textarea" :rows="2" label="Catatan di invoice (opsional)" />
            <label class="flex items-start gap-3 rounded-lg border border-border p-3 text-sm">
                <input v-model="form.auto_send" type="checkbox" class="mt-0.5 size-4 accent-[var(--color-accent)]" />
                <span><span class="font-medium">Terbitkan & kirim otomatis</span><span class="block text-xs text-fg-muted">Matikan bila ingin mengecek draf dulu (tim dapat email saat draf dibuat).</span></span>
            </label>
        </form>
        <template #footer>
            <button v-if="editing?.id" type="button" class="admin-btn admin-btn-ghost mr-auto text-danger" @click="destroy">Hapus</button>
            <button type="button" class="admin-btn admin-btn-ghost" @click="editing = null">Batal</button>
            <button type="submit" form="recurring-form" class="admin-btn admin-btn-primary" :disabled="form.processing">Simpan jadwal</button>
        </template>
    </AppModal>
</template>
