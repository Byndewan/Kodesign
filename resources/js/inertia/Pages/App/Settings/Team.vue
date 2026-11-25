<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import AppModal from '../../../components/AppModal.vue';
import FormField from '../../../components/FormField.vue';
import { initials } from '../../../lib/format';
import { confirmDialog } from '../../../lib/confirm';

const props = defineProps({ members: Array, roles: Array });

const showCreate = ref(false);
const form = useForm({ name: '', email: '', phone: '', role: 'founder', password: '' });
const create = () => form.post(route('app.team.store'), { onSuccess: () => { form.reset(); showCreate.value = false; } });

const update = (member, data) => router.put(route('app.team.update', member.id), {
    name: member.name, phone: member.phone, role: member.role, is_active: member.is_active, is_developer: member.is_developer, ...data,
}, { preserveScroll: true });

// Mode Developer berisi data teknis & data pengguna (log error) → hanya untuk penanggung jawab aplikasi.
const toggleDeveloper = async (member) => {
    const grant = !member.is_developer;
    const ok = await confirmDialog({
        title: grant ? `Beri akses developer ke ${member.name}?` : `Cabut akses developer ${member.name}?`,
        message: grant
            ? 'Mode Developer menampilkan detail error, data yang dikirim pengguna, job gagal, dan log server. Berikan hanya ke penanggung jawab aplikasi (Head Fullstack & Fullstack).'
            : 'Menu Mode Developer tidak akan terlihat lagi oleh anggota ini.',
        tone: grant ? 'warning' : 'danger',
        icon: 'code',
        confirmText: grant ? 'Beri akses' : 'Cabut akses',
    });
    if (ok) update(member, { is_developer: grant });
};

const roleAccess = {
    founder: 'Akses penuh, termasuk bagi hasil dan pengelolaan tim.',
    admin: 'Semua menu kecuali bagi hasil dan pengelolaan tim.',
    staff: 'Tanpa data keuangan (tagihan, pembukuan, nilai kontrak).',
};
const changeRole = async (member, event) => {
    const role = event.target.value;
    const label = props.roles.find((r) => r.value === role)?.label ?? role;
    const ok = await confirmDialog({
        title: `Ubah peran ${member.name} menjadi ${label}?`,
        message: roleAccess[role],
        tone: 'warning',
        icon: 'shield',
        confirmText: 'Ubah peran',
    });
    if (ok) update(member, { role });
    else event.target.value = member.role; // batal → pilihan dikembalikan
};
const toggleActive = async (member) => {
    if (member.is_active) {
        const ok = await confirmDialog({ title: `Nonaktifkan ${member.name}?`, message: 'Akun ini langsung tidak bisa masuk ke panel. Data dan riwayatnya tetap tersimpan, dan bisa diaktifkan lagi kapan saja.', tone: 'danger', icon: 'ban', confirmText: 'Nonaktifkan' });
        if (!ok) return;
    }
    update(member, { is_active: !member.is_active });
};

const generatePassword = () => {
    const chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    form.password = Array.from(crypto.getRandomValues(new Uint32Array(14)), (n) => chars[n % chars.length]).join('');
};
</script>

<template>
    <Head title="Tim" />
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Tim</h1>
            <p class="mt-1 text-sm text-fg-muted">Akun founder untuk masuk ke CMS website & back-office bisnis.</p>
        </div>
        <button type="button" class="admin-btn admin-btn-primary" @click="showCreate = true"><AppIcon name="plus" class="size-4" /> Anggota</button>
    </div>

    <div class="admin-card mt-6 divide-y divide-border">
        <div v-for="member in members" :key="member.id" class="flex flex-wrap items-center gap-3 p-4" :class="{ 'opacity-60': !member.is_active }">
            <span class="inline-flex size-10 items-center justify-center rounded-full bg-surface-2 text-sm font-semibold">{{ initials(member.name) }}</span>
            <div class="min-w-0 flex-1">
                <p class="truncate font-medium">
                    {{ member.name }} <span v-if="member.is_me" class="text-xs text-fg-subtle">(kamu)</span>
                    <span v-if="member.is_developer" class="ml-1 inline-flex items-center gap-1 rounded-full bg-accent/10 px-2 py-0.5 align-middle text-[11px] font-semibold text-accent"><AppIcon name="code" class="size-3" /> Developer</span>
                </p>
                <p class="truncate text-sm text-fg-muted">{{ member.email }}<template v-if="member.phone"> · {{ member.phone }}</template></p>
            </div>
            <select :value="member.role" class="admin-input h-8 w-auto py-0 text-sm" @change="changeRole(member, $event)">
                <option v-for="r in roles" :key="r.value" :value="r.value">{{ r.label }}</option>
            </select>
            <button type="button" class="admin-btn admin-btn-ghost h-8 text-xs" :title="member.is_developer ? 'Cabut akses Mode Developer' : 'Beri akses Mode Developer'" @click="toggleDeveloper(member)">
                <AppIcon name="code" class="size-4" /> {{ member.is_developer ? 'Cabut developer' : 'Akses developer' }}
            </button>
            <button v-if="!member.is_me" type="button" class="admin-btn h-8 text-xs" :class="member.is_active ? 'admin-btn-secondary' : 'admin-btn-accent'" @click="toggleActive(member)">
                {{ member.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
            </button>
        </div>
    </div>

    <AppModal :show="showCreate" title="Tambah anggota tim" @close="showCreate = false">
        <form id="member-form" class="space-y-4" @submit.prevent="create">
            <FormField v-model="form.name" label="Nama" :error="form.errors.name" required />
            <FormField v-model="form.email" type="email" label="Email login" :error="form.errors.email" required />
            <FormField v-model="form.phone" label="Telepon" :error="form.errors.phone" />
            <FormField v-model="form.role" type="select" label="Peran" :options="roles" />
            <div>
                <FormField v-model="form.password" label="Password awal" :error="form.errors.password" hint="Minimal 8 karakter. Bagikan secara pribadi; bisa diganti di Akun Saya." required />
                <button type="button" class="mt-1 text-xs font-medium text-accent" @click="generatePassword">Buat password acak</button>
            </div>
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="showCreate = false">Batal</button>
            <button type="submit" form="member-form" class="admin-btn admin-btn-primary" :disabled="form.processing">Tambah</button>
        </template>
    </AppModal>
</template>
