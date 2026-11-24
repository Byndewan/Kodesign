<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import AppModal from '../../../components/AppModal.vue';
import FormField from '../../../components/FormField.vue';
import { date, money } from '../../../lib/format';
import { confirmDialog } from '../../../lib/confirm';

const props = defineProps({ accounts: Array, types: Array, settings: Object });

const groups = computed(() => props.types.map((t) => ({ ...t, accounts: props.accounts.filter((a) => a.type.value === t.value) })));

const editing = ref(null);
const form = useForm({ type: 'expense', code: '', name: '', is_cash: false, taxable_turnover: false, is_active: true, description: '' });
const open = (account = null) => {
    form.reset();
    form.clearErrors();
    if (account) Object.assign(form, { type: account.type.value, code: account.code, name: account.name, is_cash: account.is_cash, taxable_turnover: account.taxable_turnover, is_active: account.is_active, description: account.description ?? '' });
    editing.value = account ?? {};
};
const save = () => editing.value.id
    ? form.put(route('app.accounting.accounts.update', editing.value.id), { preserveScroll: true, onSuccess: () => (editing.value = null) })
    : form.transform((d) => ({ ...d, code: d.code || null })).post(route('app.accounting.accounts.store'), { preserveScroll: true, onSuccess: () => (editing.value = null) });
const destroy = async () => {
    const ok = await confirmDialog({ title: `Hapus akun "${editing.value.name}"?`, message: 'Akun sistem atau yang sudah dipakai di jurnal tidak bisa dihapus; nonaktifkan saja.', tone: 'danger', confirmText: 'Hapus akun' });
    if (ok) removeAccount();
};
const removeAccount = () => router.delete(route('app.accounting.accounts.destroy', editing.value.id), { preserveScroll: true, onSuccess: () => (editing.value = null) });

const lock = useForm({ lock_date: props.settings.lock_date ?? '' });
const saveLock = () => lock.transform((d) => ({ lock_date: d.lock_date || null })).put(route('app.accounting.lock'), { preserveScroll: true });
</script>

<template>
    <Head title="Bagan akun" />

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Bagan akun</h1>
            <p class="mt-1 text-sm text-fg-muted">Akun bertanda <AppIcon name="lock" class="inline size-3.5" /> dipakai jurnal otomatis. Saldo = semua jurnal sampai hari ini.</p>
        </div>
        <button type="button" class="admin-btn admin-btn-primary" @click="open()"><AppIcon name="plus" class="size-4" /> Akun baru</button>
    </div>

    <section class="admin-card mt-6 flex flex-col gap-3 p-4 sm:flex-row sm:items-end">
        <div class="flex-1">
            <p class="font-medium">Kunci periode</p>
            <p class="text-sm text-fg-muted">Setelah laporan bulanan final, kunci agar jurnal sampai tanggal itu tidak bisa diubah. Jurnal otomatis yang terlambat akan masuk ke tanggal setelahnya.</p>
        </div>
        <FormField v-model="lock.lock_date" type="date" label="Kunci sampai" class="sm:w-44" :error="lock.errors.lock_date" />
        <button type="button" class="admin-btn admin-btn-ghost" :disabled="lock.processing" @click="saveLock"><AppIcon name="lock" class="size-4" /> Simpan</button>
    </section>
    <p v-if="settings.lock_date" class="mt-2 text-xs text-fg-muted">Terkunci sampai {{ date(settings.lock_date) }}.</p>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
        <section v-for="g in groups" :key="g.value" class="admin-card overflow-hidden">
            <h2 class="border-b border-border px-4 py-3 font-semibold">{{ g.label }}</h2>
            <ul class="divide-y divide-border text-sm">
                <li v-for="a in g.accounts" :key="a.id" class="flex items-center gap-3 px-4 py-2.5" :class="{ 'opacity-50': !a.is_active }">
                    <span class="w-16 shrink-0 text-xs text-fg-subtle tabular-nums">{{ a.code }}</span>
                    <span class="min-w-0 flex-1 truncate">
                        {{ a.name }}
                        <AppIcon v-if="a.system_key" name="lock" class="ml-1 inline size-3 text-fg-subtle" />
                        <span v-if="a.is_cash" class="ml-1 rounded bg-surface-2 px-1 text-[10px] text-fg-muted">kas</span>
                        <span v-if="a.taxable_turnover" class="ml-1 rounded bg-surface-2 px-1 text-[10px] text-fg-muted">omzet</span>
                    </span>
                    <Link :href="route('app.accounting.ledger', { account: a.id })" class="tabular-nums hover:underline" :class="a.balance < 0 ? 'text-danger' : 'text-fg'">{{ money(a.balance) }}</Link>
                    <button type="button" class="admin-icon-btn size-7" aria-label="Edit akun" @click="open(a)"><AppIcon name="pencil" class="size-3.5" /></button>
                </li>
            </ul>
        </section>
    </div>

    <AppModal :show="editing !== null" :title="editing?.id ? `Edit ${editing.code}` : 'Akun baru'" @close="editing = null">
        <form id="account-form" class="grid grid-cols-1 gap-4 sm:grid-cols-2" @submit.prevent="save">
            <FormField v-model="form.type" type="select" label="Tipe" :options="types" :class="{ 'pointer-events-none opacity-60': editing?.id }" />
            <FormField v-model="form.code" label="Kode" :placeholder="editing?.id ? '' : 'Otomatis'" :error="form.errors.code" :class="{ 'pointer-events-none opacity-60': editing?.id }" />
            <FormField v-model="form.name" label="Nama akun" class="sm:col-span-2" :error="form.errors.name" required />
            <FormField v-model="form.description" label="Keterangan (opsional)" class="sm:col-span-2" />
            <label v-if="form.type === 'asset' && !editing?.id" class="flex items-center gap-2 text-sm sm:col-span-2"><input v-model="form.is_cash" type="checkbox" class="size-4 accent-[var(--color-accent)]" /> Akun kas / bank / e-wallet</label>
            <label v-if="form.type === 'revenue'" class="flex items-center gap-2 text-sm sm:col-span-2"><input v-model="form.taxable_turnover" type="checkbox" class="size-4 accent-[var(--color-accent)]" /> Dihitung sebagai omzet PPh Final</label>
            <label v-if="editing?.id && !editing.system_key" class="flex items-center gap-2 text-sm sm:col-span-2"><input v-model="form.is_active" type="checkbox" class="size-4 accent-[var(--color-accent)]" /> Aktif</label>
        </form>
        <template #footer>
            <button v-if="editing?.id && !editing.system_key && !editing.used" type="button" class="admin-btn admin-btn-ghost mr-auto text-danger" @click="destroy">Hapus</button>
            <button type="button" class="admin-btn admin-btn-ghost" @click="editing = null">Batal</button>
            <button type="submit" form="account-form" class="admin-btn admin-btn-primary" :disabled="form.processing">Simpan</button>
        </template>
    </AppModal>
</template>
