<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import AppModal from '../../../components/AppModal.vue';
import FormField from '../../../components/FormField.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import ProgressBar from '../../../components/ProgressBar.vue';
import EmptyState from '../../../components/EmptyState.vue';
import RequestThread from '../../../components/RequestThread.vue';
import FileList from '../../../components/FileList.vue';
import ActivityTimeline from '../../../components/ActivityTimeline.vue';
import { date, dateTime, money, moneyShort, relative } from '../../../lib/format';
import { listen, reloadSoon } from '../../../lib/realtime';
import { confirmDialog } from '../../../lib/confirm';

const props = defineProps({
    project: Object,
    milestones: Array,
    looseTasks: Array,
    requests: Array,
    files: Array,
    updates: Array,
    activities: Array,
    users: Array,
    options: Object,
    google: Object,
    tab: String,
    openRequest: Number,
    invoices: Array,
    quotes: Array,
    billing: Object,
});

const tabs = [
    { key: 'overview', label: 'Ringkasan', icon: 'dashboard' },
    { key: 'milestones', label: 'Tahapan & pekerjaan', icon: 'flag' },
    { key: 'requests', label: 'Permintaan', icon: 'message' },
    { key: 'files', label: 'File', icon: 'file' },
    { key: 'updates', label: 'Kabar ke klien', icon: 'send' },
    { key: 'activity', label: 'Riwayat', icon: 'clock' },
];
if (usePage().props.can?.finance) tabs.splice(tabs.length - 1, 0, { key: 'finance', label: 'Keuangan', icon: 'receipt' });
const active = ref(tabs.some((t) => t.key === props.tab) ? props.tab : 'overview');
watch(active, (value) => {
    const url = new URL(window.location.href);
    url.searchParams.set('tab', value);
    url.searchParams.delete('request');
    window.history.replaceState(window.history.state, '', url);
});

const opts = (list) => list.map((o) => ({ value: o.value, label: o.label }));
const userOptions = computed(() => props.users.map((u) => ({ value: u.id, label: u.name })));
const openRequestsCount = computed(() => props.requests.filter((r) => !['done', 'rejected'].includes(r.status.value)).length);
const visit = { preserveScroll: true, preserveState: true };

// ================================================================ ringkasan / edit
const editFields = (p) => ({
    title: p.title, service: p.service ?? '', description: p.description ?? '', status: p.status.value,
    contract_value: p.contract_value || null, start_date: p.start_date ?? '', due_date: p.due_date ?? '',
    trello_url: p.trello_url ?? '', manager_id: p.manager_id, progress_mode: p.progress_mode, manual_progress: p.progress, // "progress" bentrok dengan properti useForm
});
const edit = useForm(editFields(props.project));
watch(() => props.project, (p) => { if (!edit.isDirty) edit.defaults(editFields(p)).reset(); });
const saveProject = () => edit.transform(({ manual_progress, ...data }) => ({ ...data, progress: manual_progress })).put(route('app.projects.update', props.project.code), { ...visit, onSuccess: () => edit.defaults() });

const copied = ref(false);
const copyPortal = async () => {
    await navigator.clipboard.writeText(props.project.portal_url);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
};
const syncSheet = () => router.post(route('app.projects.sync-sheet', props.project.code), {}, visit);
const publish = () => router.post(route('app.projects.publish', props.project.code));
const destroyProject = async () => {
    const answer = await confirmDialog({
        title: `Hapus project ${props.project.code}?`,
        message: 'Semua tahapan, pekerjaan, permintaan, dan file project ini ikut terhapus permanen.',
        tone: 'danger',
        input: { label: `Ketik ${props.project.code} untuk konfirmasi`, match: props.project.code, placeholder: props.project.code },
        confirmText: 'Hapus project',
    });
    if (answer === props.project.code) router.delete(route('app.projects.destroy', props.project.code));
};
const requestReview = async () => {
    const ok = await confirmDialog({ title: 'Minta ulasan dari klien?', message: 'Klien menerima email berisi permintaan ulasan dan bisa mengisinya di portal.', icon: 'star', confirmText: 'Kirim permintaan' });
    if (ok) router.post(route('app.reviews.request', props.project.code), {}, visit);
};

// ================================================================ tahapan & pekerjaan
const milestoneForm = useForm({ title: '', weight: 1, due_date: '' });
const addMilestone = () => milestoneForm.post(route('app.milestones.store', props.project.code), { ...visit, onSuccess: () => milestoneForm.reset() });
const updateMilestone = (milestone, data) => router.put(route('app.milestones.update', milestone.id), data, visit);
const deleteMilestone = async (milestone) => {
    const ok = await confirmDialog({ title: `Hapus tahapan "${milestone.title}"?`, message: 'Pekerjaan di dalamnya tidak ikut terhapus, tapi dipindah ke "Tanpa tahapan".', tone: 'danger', confirmText: 'Hapus tahapan' });
    if (ok) router.delete(route('app.milestones.destroy', milestone.id), visit);
};
const moveMilestone = (index, direction) => {
    const ids = props.milestones.map((m) => m.id);
    const target = index + direction;
    if (target < 0 || target >= ids.length) return;
    [ids[index], ids[target]] = [ids[target], ids[index]];
    router.post(route('app.milestones.reorder', props.project.code), { ids }, visit);
};

const taskDrafts = ref({});
const addTask = (milestoneId) => {
    const key = milestoneId ?? 'none';
    const title = (taskDrafts.value[key] || '').trim();
    if (!title) return;
    router.post(route('app.tasks.store', props.project.code), { title, milestone_id: milestoneId }, { ...visit, onSuccess: () => (taskDrafts.value[key] = '') });
};
const updateTask = (task, data) => router.put(route('app.tasks.update', task.id), data, visit);
const toggleTask = (task) => updateTask(task, { status: task.status.value === 'done' ? 'todo' : 'done' });
const deleteTask = async (task) => {
    const ok = await confirmDialog({ title: `Hapus pekerjaan "${task.title}"?`, tone: 'danger', confirmText: 'Hapus' });
    if (ok) router.delete(route('app.tasks.destroy', task.id), visit);
};

// ================================================================ permintaan
const threadLabels = { comments: 'Diskusi dengan klien', placeholder: 'Balas ke klien… (Ctrl+Enter kirim)', send: 'Kirim', you: 'Tim', team: 'Tim' };
const setRequestStatus = (request, status) => router.put(route('app.requests.status', request.id), { status }, visit);
const showRequestForm = ref(false);
const requestForm = useForm({ title: '', description: '', type: 'revision', priority: 'normal', files: [] });
const createRequest = () => requestForm.post(route('app.requests.store', props.project.code), {
    ...visit, forceFormData: true, onSuccess: () => { requestForm.reset(); showRequestForm.value = false; },
});

// ================================================================ file
const uploadForm = useForm({ files: [], category: 'deliverable', visible_to_client: true });
const fileInput = ref(null);
const uploadFiles = () => uploadForm.post(route('app.files.store', props.project.code), {
    ...visit, forceFormData: true, onSuccess: () => { uploadForm.reset('files'); if (fileInput.value) fileInput.value.value = ''; },
});
const toggleFile = (file) => router.patch(route('app.files.update', file.id), { visible_to_client: !file.visible_to_client }, visit);
const deleteFile = async (file) => {
    const ok = await confirmDialog({ title: `Hapus file "${file.name}"?`, message: file.visible_to_client ? 'File ini juga hilang dari portal klien.' : 'File dihapus permanen.', tone: 'danger', confirmText: 'Hapus file' });
    if (ok) router.delete(route('app.files.destroy', file.id), visit);
};

// ================================================================ kabar
const updateForm = useForm({ title: '', body: '', visible_to_client: true, notify: true });
const postUpdate = () => updateForm.post(route('app.projects.updates.store', props.project.code), { ...visit, onSuccess: () => updateForm.reset() });

// ================================================================ keuangan: termin pembayaran
const billedTotal = computed(() => props.invoices.filter((i) => i.state !== 'void').reduce((sum, i) => sum + i.total, 0));
const paidTotal = computed(() => props.invoices.reduce((sum, i) => sum + i.amount_paid, 0));
const addDays = (days) => {
    const d = new Date();
    d.setDate(d.getDate() + days);
    return d.toLocaleDateString('sv-SE');
};
const showInstallments = ref(false);
const installments = useForm({ base: null, ppn: false, rows: [] });
const openInstallments = () => {
    installments.clearErrors();
    installments.base = props.project.contract_value || null;
    installments.ppn = false;
    installments.rows = [
        { label: 'Termin 1 — DP', percent: 50, due_date: addDays(props.billing.dueDays) },
        { label: 'Pelunasan', percent: 50, due_date: props.project.due_date || addDays(60) },
    ];
    showInstallments.value = true;
};
const addInstallment = () => installments.rows.push({
    label: `Termin ${installments.rows.length + 1}`,
    percent: Math.max(100 - percentTotal.value, 0),
    due_date: addDays(30 * installments.rows.length),
});
const percentTotal = computed(() => installments.rows.reduce((sum, r) => sum + (Number(r.percent) || 0), 0));
const rowAmount = (row) => Math.round(((Number(installments.base) || 0) * (Number(row.percent) || 0)) / 100);
const rowError = (i, field) => installments.errors[`rows.${i}.${field}`];
const submitInstallments = () => installments.post(route('app.projects.installments', props.project.code), { ...visit, onSuccess: () => (showInstallments.value = false) });

// ================================================================ realtime
let stop = () => {};
let stopBilling = () => {};
onMounted(() => {
    stop = listen(`client-project.${props.project.id}`, '.project.changed', () =>
        reloadSoon(['project', 'milestones', 'looseTasks', 'requests', 'files', 'updates', 'activities']),
    );
    stopBilling = listen(`client.${props.project.client.id}`, '.billing.changed', () => reloadSoon(['invoices', 'quotes', 'activities']));
    if (props.openRequest) requestAnimationFrame(() => document.getElementById(`request-${props.openRequest}`)?.scrollIntoView({ block: 'center' }));
});
onBeforeUnmount(() => {
    stop();
    stopBilling();
});
</script>

<template>
    <Head :title="`${project.code} · ${project.title}`" />

    <Link :href="route('app.projects.index')" class="inline-flex items-center gap-1.5 text-sm text-fg-muted hover:text-fg"><AppIcon name="arrow-left" class="size-4" /> Project</Link>

    <!-- Header -->
    <div class="mt-4 flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
        <div class="min-w-0">
            <p class="text-xs font-medium text-fg-subtle">{{ project.code }}<template v-if="project.service"> · {{ project.service }}</template></p>
            <div class="mt-1 flex flex-wrap items-center gap-2">
                <h1 class="text-2xl font-semibold tracking-tight">{{ project.title }}</h1>
                <StatusBadge :status="project.status" />
            </div>
            <p class="mt-1 text-sm text-fg-muted">
                <Link :href="route('app.clients.show', project.client.id)" class="hover:text-fg">{{ project.client.name }}<template v-if="project.client.company"> — {{ project.client.company }}</template></Link>
                <template v-if="project.manager"> · PM: {{ project.manager.name }}</template>
            </p>
        </div>
        <div class="w-full lg:w-72">
            <ProgressBar :value="project.progress" size="h-2" />
            <p class="mt-1 text-xs text-fg-subtle">{{ project.progress_mode === 'auto' ? 'Progress otomatis dari tahapan & pekerjaan' : 'Progress diatur manual' }}</p>
        </div>
    </div>

    <!-- Tab -->
    <nav class="scrollbar-none mt-6 flex gap-1 overflow-x-auto border-b border-border" role="tablist">
        <button v-for="tab in tabs" :key="tab.key" type="button" role="tab" :aria-selected="active === tab.key" @click="active = tab.key"
                class="-mb-px inline-flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2.5 text-sm font-medium transition"
                :class="active === tab.key ? 'border-accent text-fg' : 'border-transparent text-fg-muted hover:text-fg'">
            <AppIcon :name="tab.icon" class="size-4" /> {{ tab.label }}
            <span v-if="tab.key === 'requests' && openRequestsCount" class="rounded-full bg-accent px-1.5 text-[11px] text-accent-fg tabular-nums">{{ openRequestsCount }}</span>
        </button>
    </nav>

    <div class="mt-6">
        <!-- ============================ RINGKASAN ============================ -->
        <div v-if="active === 'overview'" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <form class="admin-card space-y-4 p-5 lg:col-span-2" @submit.prevent="saveProject">
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <FormField v-model="edit.title" label="Judul" class="sm:col-span-2" :error="edit.errors.title" required />
                    <FormField v-model="edit.status" type="select" label="Status" :options="opts(options.statuses)" :error="edit.errors.status" hint="Klien menerima email setiap status berubah." />
                    <FormField v-model="edit.service" label="Layanan" :error="edit.errors.service" />
                    <FormField v-model="edit.start_date" type="date" label="Mulai" :error="edit.errors.start_date" />
                    <FormField v-model="edit.due_date" type="date" label="Target selesai" :error="edit.errors.due_date" />
                    <FormField v-model="edit.contract_value" type="money" label="Nilai kontrak (internal)" :error="edit.errors.contract_value" hint=" " />
                    <FormField v-model="edit.manager_id" type="select" label="PM" :options="userOptions" empty-option="— Belum ditentukan —" />
                    <FormField v-model="edit.trello_url" label="Link Trello" placeholder="https://trello.com/b/…" class="sm:col-span-2" :error="edit.errors.trello_url" />
                    <FormField v-model="edit.progress_mode" type="select" label="Cara hitung progress" :options="[{ value: 'auto', label: 'Otomatis (dari tahapan)' }, { value: 'manual', label: 'Manual' }]" />
                    <FormField v-if="edit.progress_mode === 'manual'" v-model.number="edit.manual_progress" type="number" min="0" max="100" label="Progress (%)" :error="edit.errors.progress" />
                    <FormField v-model="edit.description" type="textarea" :rows="4" label="Deskripsi / scope (terlihat klien)" class="sm:col-span-2" :error="edit.errors.description" />
                </div>
                <div class="flex items-center justify-between gap-3 border-t border-border pt-4">
                    <button type="button" class="admin-btn admin-btn-danger" @click="destroyProject"><AppIcon name="trash" class="size-4" /> Hapus</button>
                    <div class="flex items-center gap-3">
                        <span v-if="edit.isDirty" class="text-xs text-warning">Belum disimpan</span>
                        <button type="submit" class="admin-btn admin-btn-primary" :disabled="edit.processing || !edit.isDirty">Simpan</button>
                    </div>
                </div>
            </form>

            <aside class="space-y-4">
                <section class="admin-card p-5">
                    <h2 class="text-sm font-semibold">Portal klien</h2>
                    <p class="mt-1 text-xs text-fg-muted">{{ project.client.activated ? 'Klien sudah aktif di portal.' : 'Klien belum mengaktifkan akun.' }}</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button type="button" class="admin-btn admin-btn-secondary h-8 text-xs" @click="copyPortal"><AppIcon name="copy" class="size-4" /> {{ copied ? 'Tersalin!' : 'Salin link project' }}</button>
                        <Link v-if="!project.client.activated" :href="route('app.clients.show', project.client.id)" class="admin-btn admin-btn-ghost h-8 text-xs">Kirim ulang undangan</Link>
                    </div>
                </section>

                <section class="admin-card p-5">
                    <h2 class="flex items-center gap-2 text-sm font-semibold"><AppIcon name="table" class="size-4" /> Google Sheets</h2>
                    <template v-if="!google.connected">
                        <p class="mt-1 text-xs text-fg-muted">Akun Google belum terhubung. Spreadsheet otomatis dibuat setelah terhubung.</p>
                        <Link :href="route('app.integrations.edit')" class="admin-btn admin-btn-secondary mt-3 h-8 text-xs">Hubungkan</Link>
                    </template>
                    <template v-else>
                        <p v-if="project.sheet_sync_error" class="mt-1 text-xs text-danger">Gagal: {{ project.sheet_sync_error }}</p>
                        <p v-else-if="project.sheet_synced_at" class="mt-1 text-xs text-fg-muted">Tersinkron {{ relative(project.sheet_synced_at) }}</p>
                        <p v-else class="mt-1 text-xs text-fg-muted">Sedang disiapkan…</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <a v-if="project.spreadsheet_url" :href="project.spreadsheet_url" target="_blank" rel="noopener" class="admin-btn admin-btn-secondary h-8 text-xs"><AppIcon name="external" class="size-4" /> Buka</a>
                            <button type="button" class="admin-btn admin-btn-ghost h-8 text-xs" @click="syncSheet"><AppIcon name="refresh" class="size-4" /> Sinkronkan</button>
                        </div>
                    </template>
                </section>

                <section v-if="project.trello_url" class="admin-card p-5">
                    <h2 class="flex items-center gap-2 text-sm font-semibold"><AppIcon name="kanban" class="size-4" /> Trello</h2>
                    <a :href="project.trello_url" target="_blank" rel="noopener" class="mt-2 block truncate text-xs text-accent hover:underline">{{ project.trello_url }}</a>
                </section>

                <section class="admin-card p-5">
                    <h2 class="text-sm font-semibold">Portfolio website</h2>
                    <p class="mt-1 text-xs text-fg-muted">{{ project.portfolio_project_id ? 'Sudah punya draft/halaman portfolio.' : 'Tampilkan project ini di halaman Projects publik.' }}</p>
                    <button type="button" class="admin-btn admin-btn-secondary mt-3 h-8 text-xs" @click="publish"><AppIcon name="layout" class="size-4" /> {{ project.portfolio_project_id ? 'Buka di CMS' : 'Buat draft portfolio' }}</button>
                </section>

                <section class="admin-card p-5">
                    <h2 class="text-sm font-semibold">Ulasan klien</h2>
                    <p class="mt-1 text-xs text-fg-muted">Diminta otomatis saat status menjadi "Selesai". Ulasan yang diizinkan klien bisa langsung jadi testimoni website.</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button type="button" class="admin-btn admin-btn-secondary h-8 text-xs" @click="requestReview"><AppIcon name="star" class="size-4" /> Minta ulasan</button>
                        <Link :href="route('app.reviews.index')" class="admin-btn admin-btn-ghost h-8 text-xs">Lihat ulasan</Link>
                    </div>
                </section>
            </aside>
        </div>

        <!-- ============================ TAHAPAN ============================ -->
        <div v-else-if="active === 'milestones'" class="space-y-3">
            <p class="text-sm text-fg-muted">Ubah status tahapan ke <strong>"Menunggu persetujuan klien"</strong> untuk meminta klien menyetujui (klien dapat email). Pekerjaan yang dicentang menambah progress otomatis.</p>

            <article v-for="(m, index) in milestones" :key="m.id" class="admin-card p-4">
                <div class="flex flex-wrap items-start gap-3">
                    <div class="flex flex-col">
                        <button type="button" class="admin-icon-btn size-6" :disabled="index === 0" title="Naik" @click="moveMilestone(index, -1)"><AppIcon name="chevron-up" class="size-3.5" /></button>
                        <button type="button" class="admin-icon-btn size-6" :disabled="index === milestones.length - 1" title="Turun" @click="moveMilestone(index, 1)"><AppIcon name="chevron-down" class="size-3.5" /></button>
                    </div>
                    <div class="min-w-0 flex-1">
                        <input :value="m.title" class="w-full bg-transparent font-semibold outline-none focus:underline" @change="updateMilestone(m, { title: $event.target.value })" />
                        <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                            <select :value="m.status.value" class="admin-input h-7 w-auto py-0 text-xs" @change="updateMilestone(m, { status: $event.target.value })">
                                <option v-for="s in options.milestoneStatuses" :key="s.value" :value="s.value">{{ s.label }}</option>
                            </select>
                            <label class="flex items-center gap-1 text-fg-muted">Bobot
                                <input :value="m.weight" type="number" min="1" max="100" class="admin-input h-7 w-16 py-0 text-xs" @change="updateMilestone(m, { weight: Number($event.target.value) || 1 })" />
                            </label>
                            <label class="flex items-center gap-1 text-fg-muted">Target
                                <input :value="m.due_date" type="date" class="admin-input h-7 w-auto py-0 text-xs" @change="updateMilestone(m, { due_date: $event.target.value || null })" />
                            </label>
                            <span v-if="m.approved_at" class="text-success">✓ Disetujui {{ date(m.approved_at) }}</span>
                        </div>
                    </div>
                    <button type="button" class="admin-icon-btn hover:!text-danger" title="Hapus tahapan" @click="deleteMilestone(m)"><AppIcon name="trash" class="size-4" /></button>
                </div>

                <ul class="mt-3 space-y-1 border-t border-border pt-3">
                    <li v-for="task in m.tasks" :key="task.id" class="group flex items-center gap-2.5 rounded-md px-1 py-1 hover:bg-surface/60">
                        <button type="button" class="inline-flex size-[18px] shrink-0 items-center justify-center rounded border transition"
                                :class="task.status.value === 'done' ? 'border-success bg-success text-white' : 'border-border-strong hover:border-accent'"
                                :aria-label="task.status.value === 'done' ? 'Tandai belum selesai' : 'Tandai selesai'" @click="toggleTask(task)">
                            <AppIcon v-if="task.status.value === 'done'" name="check" class="size-3" stroke="3" />
                        </button>
                        <span class="min-w-0 flex-1 truncate text-sm" :class="{ 'text-fg-muted line-through': task.status.value === 'done' }">{{ task.title }}</span>
                        <select :value="task.assignee_id ?? ''" class="admin-input hidden h-7 w-32 py-0 text-xs sm:block" @change="updateTask(task, { assignee_id: $event.target.value ? Number($event.target.value) : null })">
                            <option value="">— PIC —</option>
                            <option v-for="u in users" :key="u.id" :value="u.id">{{ u.name }}</option>
                        </select>
                        <button type="button" class="admin-icon-btn size-7" :title="task.visible_to_client ? 'Terlihat klien' : 'Internal (tidak terlihat klien)'" @click="updateTask(task, { visible_to_client: !task.visible_to_client })">
                            <AppIcon :name="task.visible_to_client ? 'eye' : 'eye-off'" class="size-3.5" />
                        </button>
                        <button type="button" class="admin-icon-btn size-7 opacity-0 group-hover:opacity-100 hover:!text-danger" title="Hapus" @click="deleteTask(task)"><AppIcon name="x" class="size-3.5" /></button>
                    </li>
                </ul>
                <form class="mt-2 flex gap-2" @submit.prevent="addTask(m.id)">
                    <input v-model="taskDrafts[m.id]" placeholder="+ Tambah pekerjaan (Enter)" maxlength="200" class="admin-input h-8 flex-1 text-sm" />
                </form>
            </article>

            <article v-if="looseTasks.length" class="admin-card p-4">
                <h3 class="text-sm font-semibold text-fg-muted">Tanpa tahapan</h3>
                <ul class="mt-2 space-y-1">
                    <li v-for="task in looseTasks" :key="task.id" class="flex items-center gap-2.5 py-1">
                        <button type="button" class="inline-flex size-[18px] items-center justify-center rounded border" :class="task.status.value === 'done' ? 'border-success bg-success text-white' : 'border-border-strong'" @click="toggleTask(task)">
                            <AppIcon v-if="task.status.value === 'done'" name="check" class="size-3" stroke="3" />
                        </button>
                        <span class="flex-1 text-sm" :class="{ 'text-fg-muted line-through': task.status.value === 'done' }">{{ task.title }}</span>
                        <button type="button" class="admin-icon-btn size-7 hover:!text-danger" @click="deleteTask(task)"><AppIcon name="x" class="size-3.5" /></button>
                    </li>
                </ul>
            </article>

            <form class="admin-card flex flex-col gap-3 p-4 sm:flex-row sm:items-end" @submit.prevent="addMilestone">
                <FormField v-model="milestoneForm.title" label="Tahapan baru" placeholder="mis. Desain halaman produk" class="flex-1" :error="milestoneForm.errors.title" />
                <FormField v-model.number="milestoneForm.weight" type="number" min="1" max="100" label="Bobot" class="sm:w-24" />
                <FormField v-model="milestoneForm.due_date" type="date" label="Target" class="sm:w-44" />
                <button type="submit" class="admin-btn admin-btn-primary h-9" :disabled="milestoneForm.processing"><AppIcon name="plus" class="size-4" /> Tambah</button>
            </form>
        </div>

        <!-- ============================ PERMINTAAN ============================ -->
        <div v-else-if="active === 'requests'" class="space-y-3">
            <div class="flex justify-end">
                <button type="button" class="admin-btn admin-btn-primary" @click="showRequestForm = true"><AppIcon name="plus" class="size-4" /> Catat permintaan</button>
            </div>
            <RequestThread v-for="r in requests" :key="r.id" :request="r" viewer="team" :open="openRequest === r.id"
                           :comment-url="route('app.requests.comment', r.id)" :labels="threadLabels">
                <template #actions>
                    <div class="mb-4 flex flex-wrap items-center gap-2 rounded-lg bg-card p-2">
                        <span class="px-1 text-xs text-fg-muted">Status:</span>
                        <button v-for="s in options.requestStatuses" :key="s.value" type="button" class="rounded-md px-2.5 py-1 text-xs font-medium transition"
                                :class="r.status.value === s.value ? 'bg-fg text-bg' : 'text-fg-muted hover:bg-surface'" @click="setRequestStatus(r, s.value)">{{ s.label }}</button>
                        <span class="ml-auto text-[11px] text-fg-subtle">Klien diberi tahu via email</span>
                    </div>
                </template>
            </RequestThread>
            <div v-if="!requests.length" class="admin-card"><EmptyState icon="message" title="Belum ada permintaan" text="Permintaan & revisi dari klien (via portal) muncul di sini secara realtime." /></div>
        </div>

        <!-- ============================ FILE ============================ -->
        <div v-else-if="active === 'files'" class="space-y-4">
            <form class="admin-card flex flex-col gap-3 p-4 sm:flex-row sm:items-end" @submit.prevent="uploadFiles">
                <div class="flex-1">
                    <span class="admin-label">Unggah file (maks 50 MB per file)</span>
                    <input ref="fileInput" type="file" multiple class="block w-full text-sm text-fg-muted file:mr-3 file:rounded-lg file:border-0 file:bg-surface-2 file:px-3 file:py-2 file:text-sm file:font-medium" @change="uploadForm.files = Array.from($event.target.files || [])" />
                </div>
                <FormField v-model="uploadForm.category" type="select" label="Kategori" :options="opts(options.fileCategories)" class="sm:w-44" />
                <label class="flex h-9 items-center gap-2 text-sm"><input v-model="uploadForm.visible_to_client" type="checkbox" class="size-4 accent-[var(--color-accent)]" /> Terlihat klien</label>
                <button type="submit" class="admin-btn admin-btn-primary h-9" :disabled="uploadForm.processing || !uploadForm.files.length"><AppIcon name="upload" class="size-4" /> Unggah</button>
            </form>
            <p v-if="Object.keys(uploadForm.errors).length" class="text-sm text-danger">{{ Object.values(uploadForm.errors)[0] }}</p>
            <div class="admin-card px-4">
                <FileList v-if="files.length" :files="files" show-category>
                    <template #actions="{ file }">
                        <button type="button" class="admin-icon-btn" :title="file.visible_to_client ? 'Terlihat klien — klik untuk sembunyikan' : 'Internal — klik untuk tampilkan ke klien'" @click="toggleFile(file)">
                            <AppIcon :name="file.visible_to_client ? 'eye' : 'eye-off'" class="size-4" />
                        </button>
                        <button type="button" class="admin-icon-btn hover:!text-danger" title="Hapus" @click="deleteFile(file)"><AppIcon name="trash" class="size-4" /></button>
                    </template>
                </FileList>
                <EmptyState v-else icon="file" title="Belum ada file" />
            </div>
        </div>

        <!-- ============================ KABAR ============================ -->
        <div v-else-if="active === 'updates'" class="grid grid-cols-1 gap-6 lg:grid-cols-5">
            <form class="admin-card h-fit space-y-4 p-5 lg:col-span-2" @submit.prevent="postUpdate">
                <h2 class="font-semibold">Posting kabar perkembangan</h2>
                <FormField v-model="updateForm.title" label="Judul" placeholder="mis. Desain halaman utama selesai" :error="updateForm.errors.title" required />
                <FormField v-model="updateForm.body" type="textarea" :rows="6" label="Isi" placeholder="Apa yang sudah dikerjakan, apa selanjutnya…" :error="updateForm.errors.body" />
                <label class="flex items-center gap-2 text-sm"><input v-model="updateForm.visible_to_client" type="checkbox" class="size-4 accent-[var(--color-accent)]" /> Tampilkan di portal klien</label>
                <label class="flex items-center gap-2 text-sm" :class="{ 'opacity-50': !updateForm.visible_to_client }"><input v-model="updateForm.notify" type="checkbox" :disabled="!updateForm.visible_to_client" class="size-4 accent-[var(--color-accent)]" /> Kirim ke email klien</label>
                <button type="submit" class="admin-btn admin-btn-primary w-full" :disabled="updateForm.processing"><AppIcon name="send" class="size-4" /> Posting (progress {{ project.progress }}%)</button>
            </form>
            <div class="space-y-3 lg:col-span-3">
                <article v-for="u in updates" :key="u.id" class="admin-card p-5">
                    <div class="flex items-start justify-between gap-3">
                        <h3 class="font-semibold">{{ u.title }}</h3>
                        <span class="shrink-0 text-xs text-fg-subtle" :title="dateTime(u.created_at)">{{ relative(u.created_at) }}</span>
                    </div>
                    <p v-if="u.body" class="mt-2 text-sm whitespace-pre-wrap text-fg-muted">{{ u.body }}</p>
                    <p class="mt-3 flex flex-wrap gap-2 text-xs text-fg-subtle">
                        <span>{{ u.author }} · progress {{ u.progress }}%</span>
                        <span v-if="!u.visible_to_client" class="rounded bg-surface-2 px-1">internal</span>
                        <span v-if="u.emailed" class="text-success">✉ terkirim ke klien</span>
                    </p>
                </article>
                <div v-if="!updates.length" class="admin-card"><EmptyState icon="send" title="Belum ada kabar" text="Kabar yang diposting tampil di portal & bisa dikirim ke email klien." /></div>
            </div>
        </div>

        <!-- ============================ KEUANGAN ============================ -->
        <div v-else-if="active === 'finance'" class="space-y-6">
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="admin-card p-4"><p class="text-xs text-fg-muted">Nilai kontrak</p><p class="mt-1 font-semibold tabular-nums">{{ money(project.contract_value || 0) }}</p></div>
                <div class="admin-card p-4"><p class="text-xs text-fg-muted">Sudah ditagih</p><p class="mt-1 font-semibold tabular-nums">{{ money(billedTotal) }}</p></div>
                <div class="admin-card p-4"><p class="text-xs text-fg-muted">Sudah dibayar</p><p class="mt-1 font-semibold text-success tabular-nums">{{ money(paidTotal) }}</p></div>
                <div class="admin-card p-4"><p class="text-xs text-fg-muted">Belum ditagih</p><p class="mt-1 font-semibold tabular-nums">{{ money(Math.max((project.contract_value || 0) - billedTotal, 0)) }}</p></div>
            </div>

            <section class="admin-card overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border p-4">
                    <h2 class="font-semibold">Invoice & termin</h2>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="admin-btn admin-btn-ghost" @click="openInstallments"><AppIcon name="list" class="size-4" /> Buat termin</button>
                        <Link :href="route('app.recurring.index', { project: project.id })" class="admin-btn admin-btn-ghost"><AppIcon name="refresh" class="size-4" /> Berulang</Link>
                        <Link :href="route('app.invoices.create', { project: project.code })" class="admin-btn admin-btn-primary"><AppIcon name="plus" class="size-4" /> Invoice</Link>
                    </div>
                </div>
                <div v-if="invoices.length" class="divide-y divide-border">
                    <Link v-for="inv in invoices" :key="inv.id" :href="route('app.invoices.show', inv.id)" class="flex items-center gap-4 px-4 py-3 transition hover:bg-surface/60">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2"><span class="text-sm font-semibold tabular-nums">{{ inv.number }}</span><StatusBadge :status="inv.status" /></div>
                            <p class="truncate text-sm text-fg-muted">{{ inv.title }}</p>
                        </div>
                        <div class="text-right text-sm">
                            <p class="font-semibold tabular-nums">{{ money(inv.total) }}</p>
                            <p class="text-xs" :class="inv.overdue ? 'text-danger' : 'text-fg-muted'">{{ date(inv.due_date) }}</p>
                        </div>
                    </Link>
                </div>
                <p v-else class="p-6 text-center text-sm text-fg-muted">Belum ada invoice. Klik <strong>Buat termin</strong> untuk membagi nilai kontrak (mis. DP 50% + pelunasan 50%).</p>
            </section>

            <section class="admin-card overflow-hidden">
                <div class="flex items-center justify-between gap-3 border-b border-border p-4">
                    <h2 class="font-semibold">Penawaran</h2>
                    <Link :href="route('app.quotes.create', { project: project.code })" class="admin-btn admin-btn-ghost"><AppIcon name="plus" class="size-4" /> Penawaran</Link>
                </div>
                <div v-if="quotes.length" class="divide-y divide-border">
                    <Link v-for="q in quotes" :key="q.id" :href="route('app.quotes.show', q.id)" class="flex items-center gap-4 px-4 py-3 transition hover:bg-surface/60">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2"><span class="text-sm font-semibold tabular-nums">{{ q.number }}</span><StatusBadge :status="q.status" /></div>
                            <p class="truncate text-sm text-fg-muted">{{ q.title }}</p>
                        </div>
                        <p class="text-sm font-semibold tabular-nums">{{ money(q.total) }}</p>
                    </Link>
                </div>
                <p v-else class="p-6 text-center text-sm text-fg-muted">Belum ada penawaran untuk project ini.</p>
            </section>
        </div>

        <!-- ============================ RIWAYAT ============================ -->
        <div v-else class="admin-card p-5 pl-7">
            <ActivityTimeline :activities="activities" show-visibility />
        </div>
    </div>

    <AppModal :show="showInstallments" title="Buat termin pembayaran" description="Membuat beberapa invoice draf sekaligus. Terbitkan masing-masing saat waktunya menagih." width="max-w-2xl" @close="showInstallments = false">
        <form id="installments-form" class="space-y-4" @submit.prevent="submitInstallments">
            <FormField v-model="installments.base" type="money" label="Nilai dasar (sebelum PPN)" hint="Default: nilai kontrak project." :error="installments.errors.base" required />
            <div class="space-y-2">
                <div v-for="(row, i) in installments.rows" :key="i" class="grid grid-cols-12 items-end gap-2">
                    <FormField v-model="row.label" :label="i === 0 ? 'Nama termin' : ''" class="col-span-12 sm:col-span-5" :error="rowError(i, 'label')" />
                    <FormField v-model.number="row.percent" type="number" min="1" max="100" :label="i === 0 ? '%' : ''" class="col-span-3 sm:col-span-2" :error="rowError(i, 'percent')" />
                    <FormField v-model="row.due_date" type="date" :label="i === 0 ? 'Jatuh tempo' : ''" class="col-span-6 sm:col-span-3" :error="rowError(i, 'due_date')" />
                    <div class="col-span-3 flex h-9 items-center justify-end gap-1 sm:col-span-2">
                        <span class="truncate text-xs text-fg-muted tabular-nums">{{ moneyShort(rowAmount(row)) }}</span>
                        <button type="button" class="admin-icon-btn size-7 text-danger" :disabled="installments.rows.length === 1" aria-label="Hapus termin" @click="installments.rows.splice(i, 1)"><AppIcon name="x" class="size-4" /></button>
                    </div>
                </div>
            </div>
            <div class="flex items-center justify-between text-sm">
                <button type="button" class="font-medium text-accent" @click="addInstallment">+ Tambah termin</button>
                <span :class="percentTotal === 100 ? 'text-success' : 'text-warning'">Total {{ percentTotal }}%</span>
            </div>
            <label v-if="billing.ppnEnabled" class="flex items-center gap-2 text-sm"><input v-model="installments.ppn" type="checkbox" class="size-4 accent-[var(--color-accent)]" /> Kenakan PPN</label>
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="showInstallments = false">Batal</button>
            <button type="submit" form="installments-form" class="admin-btn admin-btn-primary" :disabled="installments.processing || percentTotal > 100">Buat {{ installments.rows.length }} invoice draf</button>
        </template>
    </AppModal>

    <AppModal :show="showRequestForm" title="Catat permintaan klien" description="Mis. permintaan yang disampaikan lewat WhatsApp/rapat." width="max-w-xl" @close="showRequestForm = false">
        <form id="team-request-form" class="space-y-4" @submit.prevent="createRequest">
            <FormField v-model="requestForm.title" label="Judul" :error="requestForm.errors.title" required />
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <FormField v-model="requestForm.type" type="select" label="Jenis" :options="opts(options.requestTypes)" />
                <FormField v-model="requestForm.priority" type="select" label="Prioritas" :options="opts(options.priorities)" />
            </div>
            <FormField v-model="requestForm.description" type="textarea" :rows="5" label="Detail" :error="requestForm.errors.description" />
            <input type="file" multiple class="block w-full text-sm text-fg-muted file:mr-3 file:rounded-lg file:border-0 file:bg-surface-2 file:px-3 file:py-2 file:text-sm" @change="requestForm.files = Array.from($event.target.files || [])" />
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="showRequestForm = false">Batal</button>
            <button type="submit" form="team-request-form" class="admin-btn admin-btn-primary" :disabled="requestForm.processing">Simpan</button>
        </template>
    </AppModal>
</template>
