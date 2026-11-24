<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { confirmDialog } from '../../../lib/confirm';
import AppIcon from '../../../components/AppIcon.vue';
import AppModal from '../../../components/AppModal.vue';
import FormField from '../../../components/FormField.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';
import { date, money } from '../../../lib/format';

const props = defineProps({ distributions: Object, status: String, schemes: Array, mine: Object, users: Array, projects: Array });

const statusBadge = (s) => ({
    draft: { label: 'Draf', tone: 'neutral' },
    approved: { label: 'Disetujui — belum cair semua', tone: 'warning' },
    paid: { label: 'Sudah cair', tone: 'success' },
    cancelled: { label: 'Dibatalkan', tone: 'danger' },
})[s];
const basisLabel = { project: 'Per project', monthly: 'Per bulan', any: 'Project & bulanan' };
const filter = ref(props.status);
watch(filter, (status) => router.get(route('app.profit.index'), { status }, { preserveState: true, replace: true }));

// ---------------------------------------------------------------- pembagian baru + pratinjau
const activeSchemes = computed(() => props.schemes.filter((s) => s.is_active));
const now = new Date();
const showCreate = ref(false);
const form = useForm({ basis: 'project', client_project_id: null, year: now.getFullYear(), month: now.getMonth() + 1, scheme_id: null, amount: null, notes: '', approve: false });
const preview = ref(null);
const previewError = ref('');
const loading = ref(false);

const openCreate = () => {
    form.reset();
    form.clearErrors();
    form.scheme_id = activeSchemes.value.find((s) => s.is_default)?.id ?? activeSchemes.value[0]?.id ?? null;
    preview.value = null;
    previewError.value = '';
    showCreate.value = true;
};

let seq = 0;
const loadPreview = async () => {
    preview.value = null;
    previewError.value = '';
    if (form.basis === 'project' && !form.client_project_id) return;
    const id = ++seq;
    loading.value = true;
    const params = new URLSearchParams(form.basis === 'project'
        ? { basis: 'project', client_project_id: form.client_project_id }
        : { basis: 'monthly', year: form.year, month: form.month });
    try {
        const response = await fetch(`${route('app.profit.preview')}?${params}`, { headers: { Accept: 'application/json' } });
        const data = await response.json();
        if (id !== seq) return;
        if (!response.ok) {
            previewError.value = data.message || Object.values(data.errors ?? {})[0]?.[0] || 'Gagal menghitung.';
            return;
        }
        preview.value = data;
        form.amount = data.suggested || null;
    } finally {
        if (id === seq) loading.value = false;
    }
};
watch(() => [form.basis, form.client_project_id, form.year, form.month], () => showCreate.value && loadPreview());

const scheme = computed(() => props.schemes.find((s) => s.id === form.scheme_id));
const adjusted = computed(() => preview.value && Number(form.amount) !== preview.value.suggested);
const sharePreview = computed(() => (scheme.value?.members ?? []).map((m) => ({ ...m, amount: Math.floor(((Number(form.amount) || 0) * m.percent) / 100) })));
const submit = (approve) => {
    form.approve = approve;
    form.transform((d) => ({
        ...d,
        client_project_id: d.basis === 'project' ? d.client_project_id : null,
        year: d.basis === 'monthly' ? d.year : null,
        month: d.basis === 'monthly' ? d.month : null,
    })).post(route('app.profit.store'), { onSuccess: () => (showCreate.value = false) });
};
const months = Array.from({ length: 12 }, (_, i) => ({ value: i + 1, label: new Date(2000, i, 1).toLocaleDateString('id-ID', { month: 'long' }) }));
const years = Array.from({ length: 4 }, (_, i) => ({ value: now.getFullYear() - i, label: String(now.getFullYear() - i) }));

// ---------------------------------------------------------------- skema
const editingScheme = ref(null);
const schemeForm = useForm({ name: '', basis: 'any', is_default: false, is_active: true, notes: '', members: [] });
const openScheme = (s = null) => {
    schemeForm.reset();
    schemeForm.clearErrors();
    if (s) {
        Object.assign(schemeForm, { name: s.name, basis: s.basis, is_default: s.is_default, is_active: s.is_active, notes: s.notes ?? '' });
        schemeForm.members = s.members.map((m) => ({ user_id: m.user_id, label: m.label ?? '', percent: m.percent }));
    } else {
        const each = Math.floor((100 / Math.max(props.users.length, 1)) * 100) / 100;
        schemeForm.members = props.users.map((u, i) => ({ user_id: u.value, label: '', percent: i === 0 ? Math.round((100 - each * (props.users.length - 1)) * 100) / 100 : each }));
        schemeForm.is_default = !props.schemes.length;
    }
    editingScheme.value = s ?? {};
};
const schemeTotal = computed(() => Math.round(schemeForm.members.reduce((t, m) => t + (Number(m.percent) || 0), 0) * 100) / 100);
const saveScheme = () => editingScheme.value.id
    ? schemeForm.put(route('app.profit.schemes.update', editingScheme.value.id), { preserveScroll: true, onSuccess: () => (editingScheme.value = null) })
    : schemeForm.post(route('app.profit.schemes.store'), { preserveScroll: true, onSuccess: () => (editingScheme.value = null) });
const deleteScheme = async () => {
    const ok = await confirmDialog({ title: 'Hapus skema bagi hasil ini?', message: 'Pembagian yang sudah dibuat dengan skema ini tidak berubah.', tone: 'danger', confirmText: 'Hapus skema' });
    if (ok) router.delete(route('app.profit.schemes.destroy', editingScheme.value.id), { preserveScroll: true, onSuccess: () => (editingScheme.value = null) });
};
const userOptions = computed(() => [{ value: null, label: 'Kas perusahaan (ditahan)' }, ...props.users]);
</script>

<template>
    <Head title="Bagi hasil" />

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Bagi hasil</h1>
            <p class="mt-1 text-sm text-fg-muted">Bagi laba per project (bisa tiap termin cair) atau per bulan, sesuai skema persentase founder.</p>
        </div>
        <button type="button" class="admin-btn admin-btn-primary" :disabled="!activeSchemes.length" @click="openCreate"><AppIcon name="plus" class="size-4" /> Pembagian baru</button>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div class="admin-card p-4"><p class="text-xs text-fg-muted">Bagianku — sudah diterima</p><p class="mt-1 text-xl font-semibold tabular-nums">{{ money(mine.received) }}</p><p class="text-xs text-fg-subtle">Tahun ini {{ money(mine.year) }}</p></div>
        <div class="admin-card p-4"><p class="text-xs text-fg-muted">Bagianku — menunggu transfer</p><p class="mt-1 text-xl font-semibold tabular-nums">{{ money(mine.pending) }}</p></div>
        <div class="admin-card p-4">
            <div class="flex items-center justify-between"><p class="text-xs text-fg-muted">Skema</p><button type="button" class="text-xs font-medium text-accent" @click="openScheme()">+ Skema</button></div>
            <ul class="mt-2 space-y-1 text-sm">
                <li v-for="s in schemes" :key="s.id">
                    <button type="button" class="flex w-full items-center justify-between gap-2 rounded-md px-1 py-0.5 text-left hover:bg-surface" :class="{ 'opacity-50': !s.is_active }" @click="openScheme(s)">
                        <span class="truncate">{{ s.name }}<span v-if="s.is_default" class="ml-1 text-[10px] text-accent">default</span></span>
                        <span class="shrink-0 text-xs text-fg-subtle">{{ s.members.length }} orang</span>
                    </button>
                </li>
                <li v-if="!schemes.length" class="text-fg-muted">Buat skema dulu: siapa dapat berapa %.</li>
            </ul>
        </div>
    </div>

    <div class="mt-6 flex gap-1 overflow-x-auto rounded-lg bg-surface p-1 sm:w-fit">
        <button v-for="f in [{ v: 'all', l: 'Semua' }, { v: 'draft', l: 'Draf' }, { v: 'approved', l: 'Belum cair' }, { v: 'paid', l: 'Sudah cair' }, { v: 'cancelled', l: 'Dibatalkan' }]" :key="f.v" type="button"
                class="shrink-0 rounded-md px-3 py-1.5 text-sm font-medium transition" :class="filter === f.v ? 'bg-card text-fg shadow-sm' : 'text-fg-muted hover:text-fg'" @click="filter = f.v">{{ f.l }}</button>
    </div>

    <div class="admin-card mt-4 overflow-hidden">
        <div v-if="distributions.data.length" class="divide-y divide-border">
            <Link v-for="d in distributions.data" :key="d.id" :href="route('app.profit.show', d.id)" prefetch class="flex flex-col gap-2 px-4 py-3 transition hover:bg-surface/60 sm:flex-row sm:items-center sm:gap-4">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-sm font-semibold tabular-nums">{{ d.number }}</span>
                        <StatusBadge :status="statusBadge(d.status)" />
                        <span class="text-xs text-fg-subtle">{{ basisLabel[d.basis] }}</span>
                    </div>
                    <p class="mt-0.5 truncate text-sm">{{ d.period }}</p>
                    <p class="text-xs text-fg-muted">{{ d.scheme_name }} · {{ date(d.created_at) }}</p>
                </div>
                <div class="text-right">
                    <p class="font-semibold tabular-nums">{{ money(d.amount) }}</p>
                    <p v-if="d.status === 'approved'" class="text-xs text-fg-muted tabular-nums">cair {{ money(d.paid) }} / {{ money(d.payout) }}</p>
                </div>
            </Link>
        </div>
        <EmptyState v-else icon="users" title="Belum ada pembagian" text="Buat skema, lalu bagi laba project yang sudah dibayar klien atau laba bulanan." />
    </div>
    <Pagination :paginator="distributions" />

    <!-- Pembagian baru -->
    <AppModal :show="showCreate" title="Pembagian baru" width="max-w-2xl" @close="showCreate = false">
        <form id="profit-form" class="space-y-5" @submit.prevent="submit(false)">
            <div class="flex gap-1 rounded-lg bg-surface p-1">
                <button v-for="b in [{ v: 'project', l: 'Per project' }, { v: 'monthly', l: 'Per bulan' }]" :key="b.v" type="button" class="flex-1 rounded-md px-3 py-1.5 text-sm font-medium"
                        :class="form.basis === b.v ? 'bg-card shadow-sm' : 'text-fg-muted'" @click="form.basis = b.v">{{ b.l }}</button>
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <FormField v-if="form.basis === 'project'" v-model="form.client_project_id" type="select" label="Project" :options="projects" empty-option="— Pilih project —" class="sm:col-span-2" :error="form.errors.client_project_id" />
                <template v-else>
                    <FormField v-model.number="form.month" type="select" label="Bulan" :options="months" :error="form.errors.month" />
                    <FormField v-model.number="form.year" type="select" label="Tahun" :options="years" :error="form.errors.year" />
                </template>
            </div>

            <div v-if="loading" class="text-sm text-fg-muted">Menghitung…</div>
            <p v-else-if="previewError" class="text-sm text-danger">{{ previewError }}</p>
            <div v-else-if="preview" class="rounded-xl border border-border p-4 text-sm">
                <div v-for="l in preview.lines" :key="l.label" class="flex justify-between py-1" :class="{ 'text-fg-muted': l.kind === 'info' }">
                    <span>{{ l.kind === 'minus' ? '−' : l.kind === 'plus' ? '+' : '' }} {{ l.label }}</span><span class="tabular-nums">{{ money(l.amount) }}</span>
                </div>
                <div class="mt-1 flex justify-between border-t border-border pt-2 font-semibold"><span>Usulan dibagi</span><span class="tabular-nums">{{ money(preview.suggested) }}</span></div>
                <p v-for="w in preview.warnings" :key="w" class="mt-2 text-xs text-warning">⚠ {{ w }}</p>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <FormField v-model="form.scheme_id" type="select" label="Skema" :options="activeSchemes.map((s) => ({ value: s.id, label: s.name }))" :error="form.errors.scheme_id" />
                <FormField v-model="form.amount" type="money" label="Nominal dibagi" :error="form.errors.amount" />
                <FormField v-if="adjusted" v-model="form.notes" type="textarea" :rows="2" label="Alasan nominal berbeda dari usulan" class="sm:col-span-2" :error="form.errors.notes" required />
            </div>
            <p v-if="preview && form.amount > preview.cash_available" class="text-xs text-danger">⚠ Melebihi kas tersedia ({{ money(preview.cash_available) }}, sudah dikurangi utang pajak & bagi hasil yang belum cair).</p>

            <ul v-if="scheme && form.amount" class="divide-y divide-border rounded-xl border border-border text-sm">
                <li v-for="m in sharePreview" :key="m.name" class="flex justify-between px-3 py-2">
                    <span>{{ m.name }} <span class="text-fg-subtle">{{ m.percent }}%</span><span v-if="m.retained" class="ml-1 text-xs text-fg-subtle">(tetap di kas)</span></span>
                    <span class="tabular-nums">{{ money(m.amount) }}</span>
                </li>
            </ul>
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="showCreate = false">Batal</button>
            <button type="submit" form="profit-form" class="admin-btn admin-btn-ghost" :disabled="form.processing || !form.amount">Simpan draf</button>
            <button type="button" class="admin-btn admin-btn-primary" :disabled="form.processing || !form.amount" @click="submit(true)">Simpan & setujui</button>
        </template>
    </AppModal>

    <!-- Skema -->
    <AppModal :show="editingScheme !== null" :title="editingScheme?.id ? 'Edit skema' : 'Skema bagi hasil baru'" description="Mengubah skema tidak mengubah pembagian yang sudah dibuat." width="max-w-xl" @close="editingScheme = null">
        <form id="scheme-form" class="space-y-4" @submit.prevent="saveScheme">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <FormField v-model="schemeForm.name" label="Nama skema" placeholder="mis. Standar founder 2026" :error="schemeForm.errors.name" required />
                <FormField v-model="schemeForm.basis" type="select" label="Dipakai untuk" :options="[{ value: 'any', label: 'Project & bulanan' }, { value: 'project', label: 'Per project' }, { value: 'monthly', label: 'Per bulan' }]" />
            </div>
            <div class="space-y-2">
                <div v-for="(m, i) in schemeForm.members" :key="i" class="grid grid-cols-12 items-center gap-2">
                    <FormField v-model="m.user_id" type="select" :options="userOptions" class="col-span-6" />
                    <FormField v-if="m.user_id === null" v-model="m.label" placeholder="Nama porsi" class="col-span-3" />
                    <FormField v-model.number="m.percent" type="number" min="0" max="100" :class="m.user_id === null ? 'col-span-2' : 'col-span-5'" />
                    <button type="button" class="admin-icon-btn col-span-1 size-8 text-danger" aria-label="Hapus" :disabled="schemeForm.members.length === 1" @click="schemeForm.members.splice(i, 1)"><AppIcon name="x" class="size-4" /></button>
                </div>
            </div>
            <div class="flex items-center justify-between text-sm">
                <button type="button" class="font-medium text-accent" @click="schemeForm.members.push({ user_id: null, label: 'Dana cadangan', percent: Math.max(100 - schemeTotal, 0) })">+ Tambah penerima</button>
                <span class="tabular-nums" :class="schemeTotal === 100 ? 'text-success' : 'text-warning'">Total {{ schemeTotal }}%</span>
            </div>
            <p class="text-xs text-fg-muted">"Kas perusahaan" = porsi yang tidak dicairkan (dana cadangan / modal kerja).</p>
            <FormField v-model="schemeForm.notes" type="textarea" :rows="2" label="Catatan (opsional)" />
            <label class="flex items-center gap-2 text-sm"><input v-model="schemeForm.is_default" type="checkbox" class="size-4 accent-[var(--color-accent)]" /> Jadikan skema default</label>
            <label v-if="editingScheme?.id" class="flex items-center gap-2 text-sm"><input v-model="schemeForm.is_active" type="checkbox" class="size-4 accent-[var(--color-accent)]" /> Aktif</label>
        </form>
        <template #footer>
            <button v-if="editingScheme?.id" type="button" class="admin-btn admin-btn-ghost mr-auto text-danger" @click="deleteScheme">Hapus</button>
            <button type="button" class="admin-btn admin-btn-ghost" @click="editingScheme = null">Batal</button>
            <button type="submit" form="scheme-form" class="admin-btn admin-btn-primary" :disabled="schemeForm.processing || schemeTotal !== 100">Simpan skema</button>
        </template>
    </AppModal>
</template>
