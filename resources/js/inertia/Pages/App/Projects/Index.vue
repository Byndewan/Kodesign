<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import AppModal from '../../../components/AppModal.vue';
import FormField from '../../../components/FormField.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import ProgressBar from '../../../components/ProgressBar.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';
import { date, daysUntil, moneyShort } from '../../../lib/format';
import { listen, reloadSoon } from '../../../lib/realtime';

const props = defineProps({ projects: Object, filter: String, search: String, statuses: Array, clients: Array, users: Array });

const q = ref(props.search ?? '');
const status = ref(props.filter ?? 'active');
let timer;
const apply = () => router.get(route('app.projects.index'), { status: status.value, ...(q.value ? { q: q.value } : {}) }, { preserveState: true, replace: true });
watch(q, () => { clearTimeout(timer); timer = setTimeout(apply, 300); });
watch(status, apply);

const showCreate = ref(false);
const newClient = ref(false);
const form = useForm({
    client_id: null,
    client: { name: '', email: '', company: '', locale: 'id' },
    title: '', service: '', description: '', contract_value: null, start_date: new Date().toISOString().slice(0, 10), due_date: '', trello_url: '', manager_id: null,
    template: true, invite: true,
});
const create = () => form
    .transform((data) => (newClient.value ? { ...data, client_id: null } : { ...data, client: null }))
    .post(route('app.projects.store'), { onSuccess: () => (showCreate.value = false) });

let stop = () => {};
onMounted(() => (stop = listen('admin', '.project.changed', () => reloadSoon(['projects']))));
onBeforeUnmount(() => stop());
</script>

<template>
    <Head title="Project" />

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Project klien</h1>
            <p class="mt-1 text-sm text-fg-muted">Semua perubahan tercatat, tampil realtime di portal klien, dan tersinkron ke Google Sheets.</p>
        </div>
        <button type="button" class="admin-btn admin-btn-primary" @click="showCreate = true"><AppIcon name="plus" class="size-4" /> Project baru</button>
    </div>

    <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center">
        <select v-model="status" class="admin-input sm:w-56">
            <option value="active">Sedang berjalan</option>
            <option value="all">Semua status</option>
            <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
        </select>
        <div class="relative w-full sm:w-72">
            <AppIcon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-fg-subtle" />
            <input v-model="q" type="search" placeholder="Cari kode, judul, klien…" class="admin-input pl-9" />
        </div>
    </div>

    <div class="mt-4 grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
        <Link v-for="p in projects.data" :key="p.id" :href="route('app.projects.show', p.code)" prefetch class="admin-card flex flex-col p-4 transition hover:border-border-strong">
            <div class="flex items-start justify-between gap-3">
                <p class="text-xs font-medium text-fg-subtle">{{ p.code }}</p>
                <StatusBadge :status="p.status" />
            </div>
            <h2 class="mt-1 line-clamp-2 font-semibold">{{ p.title }}</h2>
            <p class="mt-0.5 truncate text-sm text-fg-muted">{{ p.client?.company || p.client?.name }}</p>
            <ProgressBar :value="p.progress" class="mt-4" />
            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-fg-muted">
                <span v-if="p.due_date" :class="{ 'font-medium text-danger': p.is_overdue }"><AppIcon name="calendar" class="mr-1 inline size-3.5" />{{ date(p.due_date) }}<template v-if="p.is_overdue"> (telat {{ Math.abs(daysUntil(p.due_date)) }} hr)</template></span>
                <span v-if="p.open_requests"><AppIcon name="message" class="mr-1 inline size-3.5" />{{ p.open_requests }}</span>
                <span v-if="p.contract_value" class="tabular-nums">{{ moneyShort(p.contract_value) }}</span>
                <span v-if="p.manager" class="ml-auto">{{ p.manager.name }}</span>
            </div>
        </Link>
    </div>
    <div v-if="!projects.data.length" class="admin-card mt-4"><EmptyState icon="folder" title="Tidak ada project" text="Deal dari pipeline akan otomatis membuat project di sini." /></div>
    <Pagination :paginator="projects" />

    <AppModal :show="showCreate" title="Project baru" width="max-w-2xl" @close="showCreate = false">
        <form id="project-form" class="space-y-5" @submit.prevent="create">
            <fieldset>
                <div class="mb-3 flex items-center justify-between">
                    <legend class="text-xs font-semibold tracking-wide text-fg-subtle uppercase">Klien</legend>
                    <button type="button" class="text-xs font-medium text-accent" @click="newClient = !newClient">{{ newClient ? 'Pilih klien lama' : '+ Klien baru' }}</button>
                </div>
                <FormField v-if="!newClient" v-model="form.client_id" type="select" label="Klien" :options="clients.map((c) => ({ value: c.id, label: `${c.name}${c.company ? ' — ' + c.company : ''}` }))" empty-option="— Pilih klien —" :error="form.errors.client_id || form.errors['client.name']" />
                <div v-else class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <FormField v-model="form.client.name" label="Nama klien" :error="form.errors['client.name']" required />
                    <FormField v-model="form.client.email" type="email" label="Email klien" :error="form.errors['client.email']" required />
                    <FormField v-model="form.client.company" label="Perusahaan" />
                    <FormField v-model="form.client.locale" type="select" label="Bahasa" :options="[{ value: 'id', label: 'Indonesia' }, { value: 'en', label: 'English' }]" />
                </div>
            </fieldset>
            <fieldset class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <FormField v-model="form.title" label="Judul project" class="sm:col-span-2" :error="form.errors.title" required />
                <FormField v-model="form.service" label="Layanan" :error="form.errors.service" />
                <FormField v-model="form.contract_value" type="money" label="Nilai kontrak" :error="form.errors.contract_value" />
                <FormField v-model="form.start_date" type="date" label="Mulai" :error="form.errors.start_date" />
                <FormField v-model="form.due_date" type="date" label="Target selesai" :error="form.errors.due_date" />
                <FormField v-model="form.manager_id" type="select" label="PM" :options="users.map((u) => ({ value: u.id, label: u.name }))" empty-option="— Belum ditentukan —" />
                <FormField v-model="form.trello_url" label="Link Trello" placeholder="https://trello.com/b/…" :error="form.errors.trello_url" />
            </fieldset>
            <div class="space-y-2 text-sm">
                <label class="flex items-center gap-2"><input v-model="form.template" type="checkbox" class="size-4 accent-[var(--color-accent)]" /> Pakai tahapan standar</label>
                <label class="flex items-center gap-2"><input v-model="form.invite" type="checkbox" class="size-4 accent-[var(--color-accent)]" /> Kirim email undangan portal ke klien</label>
            </div>
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="showCreate = false">Batal</button>
            <button type="submit" form="project-form" class="admin-btn admin-btn-primary" :disabled="form.processing">Buat project</button>
        </template>
    </AppModal>
</template>
