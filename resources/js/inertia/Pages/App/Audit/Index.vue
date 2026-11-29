<script setup>
import { reactive, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';
import { dateTime } from '../../../lib/format';

const props = defineProps({ logs: Object, filters: Object, areas: Object, actors: Array, integrity: Object, total: Number });

const form = reactive({ ...props.filters, area: props.filters.area ?? '', actor: props.filters.actor ?? '', search: props.filters.search ?? '' });
const apply = () => router.get(route('app.audit.index'), Object.fromEntries(Object.entries(form).filter(([, v]) => v !== '' && v !== null)), { preserveState: true, replace: true });
const verifyAll = () => router.post(route('app.audit.verify'), {}, { preserveScroll: true });

const open = ref(null);
const toggle = (id) => (open.value = open.value === id ? null : id);

// Nama field yang umum → bahasa sehari-hari (sisanya ditampilkan apa adanya).
const fieldNames = {
    account_number: 'Nomor rekening', account_name: 'Atas nama', provider: 'Bank/penyedia', qris_path: 'Gambar QRIS',
    is_active: 'Aktif', role: 'Peran', is_developer: 'Akses developer', email: 'Email', name: 'Nama', password: 'Password',
    status: 'Status', total: 'Total', subtotal: 'Subtotal', discount: 'Diskon', amount: 'Nominal', amount_paid: 'Sudah dibayar',
    due_date: 'Jatuh tempo', issue_date: 'Tanggal terbit', title: 'Judul', contract_value: 'Nilai kontrak', percent: 'Persen',
    paid_at: 'Dibayar', reference: 'Referensi', description: 'Keterangan', date: 'Tanggal', code: 'Kode', type: 'Jenis',
};
const fieldName = (key) => key.split('.').map((part) => fieldNames[part] ?? part).join(' › ');
const show = (value) => (value === null || value === undefined || value === '' ? '—' : typeof value === 'boolean' ? (value ? 'ya' : 'tidak') : typeof value === 'object' ? JSON.stringify(value) : String(value));
const metaNames = { email: 'Email yang dicoba', account_exists: 'Akun ada', remember: 'Ingat saya', developer: 'Developer', only: 'Bagian', source: 'Sumber' };
</script>

<template>
    <Head title="Audit log" />
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Audit log</h1>
            <p class="mt-1 text-sm text-fg-muted">Catatan keamanan: siapa mengubah apa (sebelum → sesudah), dari IP mana, dan kapan. Tidak bisa diubah atau dihapus.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span v-if="integrity.ok" class="inline-flex items-center gap-1.5 rounded-full bg-success/12 px-2.5 py-1 text-xs font-semibold text-success">
                <AppIcon name="shield" class="size-3.5" /> Rantai utuh · {{ total.toLocaleString('id-ID') }} catatan
            </span>
            <span v-else class="inline-flex items-center gap-1.5 rounded-full bg-danger/12 px-2.5 py-1 text-xs font-semibold text-danger" role="alert">
                <AppIcon name="alert" class="size-3.5" /> Rantai PUTUS di catatan #{{ integrity.broken_at }}
            </span>
            <button type="button" class="admin-btn admin-btn-secondary h-8 text-xs" @click="verifyAll"><AppIcon name="refresh" class="size-3.5" /> Cek ulang semua</button>
        </div>
    </div>

    <div v-if="!integrity.ok" class="mt-4 rounded-xl border border-danger/40 bg-danger/5 p-4 text-sm">
        Ada catatan audit yang diubah atau dihapus <strong>langsung di database</strong> (bukan lewat aplikasi), mulai dari catatan #{{ integrity.broken_at }}. Periksa siapa saja yang punya akses ke server/database.
    </div>

    <form class="admin-card mt-5 grid grid-cols-2 gap-3 p-4 md:grid-cols-6" @submit.prevent="apply">
        <label class="text-xs text-fg-muted">Dari
            <input v-model="form.from" type="date" class="admin-input mt-1" @change="apply" />
        </label>
        <label class="text-xs text-fg-muted">Sampai
            <input v-model="form.to" type="date" class="admin-input mt-1" @change="apply" />
        </label>
        <label class="text-xs text-fg-muted">Area
            <select v-model="form.area" class="admin-input mt-1" @change="apply">
                <option value="">Semua area</option>
                <option v-for="(label, key) in areas" :key="key" :value="key">{{ label }}</option>
            </select>
        </label>
        <label class="text-xs text-fg-muted">Oleh
            <select v-model="form.actor" class="admin-input mt-1" @change="apply">
                <option value="">Semua orang</option>
                <option v-for="a in actors" :key="a.id" :value="String(a.id)">{{ a.name }}</option>
                <option value="system">Sistem / klien / tamu</option>
            </select>
        </label>
        <label class="col-span-2 text-xs text-fg-muted">Cari
            <div class="mt-1 flex gap-2">
                <input v-model="form.search" type="search" class="admin-input" placeholder="Nomor invoice, rekening, IP, email…" />
                <button type="submit" class="admin-btn admin-btn-secondary shrink-0"><AppIcon name="search" class="size-4" /></button>
            </div>
        </label>
    </form>

    <div v-if="logs.data.length" class="admin-card mt-4 divide-y divide-border">
        <div v-for="log in logs.data" :key="log.id" :class="log.danger ? 'bg-warning/5' : ''">
            <button type="button" class="flex w-full flex-col gap-1 px-5 py-3 text-left hover:bg-surface/60 sm:flex-row sm:items-start sm:justify-between" :aria-expanded="open === log.id" @click="toggle(log.id)">
                <div class="min-w-0">
                    <p class="text-sm">
                        <strong>{{ log.label }}</strong>
                        <span v-if="log.subject" class="text-fg-muted"> · {{ log.subject }}</span>
                    </p>
                    <p class="mt-0.5 flex flex-wrap items-center gap-x-2 text-xs text-fg-muted">
                        <span>{{ log.actor }}</span>
                        <span class="rounded bg-surface-2 px-1.5 py-0.5 text-[11px]">{{ log.area_label }}</span>
                        <span v-if="log.changes">{{ Object.keys(log.changes).length }} perubahan</span>
                        <span v-if="log.ip" class="font-mono">{{ log.ip }}</span>
                    </p>
                </div>
                <div class="flex shrink-0 items-center gap-2 text-xs text-fg-muted">
                    <span class="tabular-nums">{{ dateTime(log.at) }}</span>
                    <span class="font-mono text-[11px] text-fg-subtle">#{{ log.id }}</span>
                    <AppIcon name="chevron-down" :class="['size-4 transition', open === log.id ? 'rotate-180' : '']" />
                </div>
            </button>

            <div v-if="open === log.id" class="space-y-3 px-5 pb-4">
                <div v-if="log.changes" class="overflow-x-auto rounded-lg border border-border">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-surface text-fg-muted">
                            <tr><th class="px-3 py-2 font-medium">Field</th><th class="px-3 py-2 font-medium">Sebelum</th><th class="px-3 py-2 font-medium">Sesudah</th></tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            <tr v-for="(change, field) in log.changes" :key="field">
                                <td class="px-3 py-2 align-top font-medium">{{ fieldName(field) }}</td>
                                <td class="px-3 py-2 align-top break-all text-danger/90">{{ show(change.old) }}</td>
                                <td class="px-3 py-2 align-top break-all text-success">{{ show(change.new) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <dl v-if="log.meta" class="grid grid-cols-1 gap-1 text-xs sm:grid-cols-2">
                    <div v-for="(value, key) in log.meta" :key="key"><dt class="inline text-fg-muted">{{ metaNames[key] ?? key }}:</dt> <dd class="inline">{{ show(value) }}</dd></div>
                </dl>
                <p v-if="log.user_agent" class="text-[11px] break-words text-fg-subtle">{{ log.user_agent }}</p>
            </div>
        </div>
    </div>
    <div v-else class="admin-card mt-4"><EmptyState icon="shield" title="Tidak ada catatan" text="Tidak ada catatan audit yang cocok dengan filter ini." /></div>

    <Pagination :paginator="logs" class="mt-4" />
</template>
