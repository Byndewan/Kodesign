<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import AppModal from '../../../components/AppModal.vue';
import FormField from '../../../components/FormField.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import EmptyState from '../../../components/EmptyState.vue';
import { confirmDialog } from '../../../lib/confirm';

const props = defineProps({ settings: Object, accounts: Array, methods: Array });

const form = useForm({ ...props.settings });
const save = () => form.put(route('app.billing.update'), { preserveScroll: true });
const example = (prefix) => `${(prefix || 'INV').toUpperCase()}-${new Date().toISOString().slice(2, 4)}${new Date().toISOString().slice(5, 7)}-001`;

// ---------------------------------------------------------------- rekening
const editing = ref(null); // null = tertutup, {} = baru, {id…} = edit
const account = useForm({ type: 'bank', provider: '', account_name: '', account_number: '', instructions: '', is_active: true, qris: null });
const qrisPreview = ref(null);
const openAccount = (a = null) => {
    account.reset();
    account.clearErrors();
    qrisPreview.value = a?.qris_url ?? null;
    if (a) Object.assign(account, { type: a.type.value, provider: a.provider, account_name: a.account_name ?? '', account_number: a.account_number ?? '', instructions: a.instructions ?? '', is_active: a.is_active });
    editing.value = a ?? {};
};
const pickQris = (event) => {
    account.qris = event.target.files[0] ?? null;
    qrisPreview.value = account.qris ? URL.createObjectURL(account.qris) : null;
};
const saveAccount = () => {
    const url = editing.value.id ? route('app.billing.accounts.update', editing.value.id) : route('app.billing.accounts.store');
    account.post(url, { preserveScroll: true, forceFormData: true, onSuccess: () => (editing.value = null) });
};
const removeAccount = async (a) => {
    const ok = await confirmDialog({ title: `Hapus rekening ${a.provider}?`, message: 'Rekening ini tidak lagi ditampilkan ke klien sebagai tujuan pembayaran.', tone: 'danger', confirmText: 'Hapus rekening' });
    if (ok) router.delete(route('app.billing.accounts.destroy', a.id), { preserveScroll: true });
};
const toggle = async (a) => {
    // Menonaktifkan rekening mengubah cara bayar yang dilihat klien → konfirmasi dulu.
    if (a.is_active && !(await confirmDialog({ title: `Nonaktifkan ${a.provider}?`, message: 'Klien tidak akan melihat rekening ini lagi di halaman tagihan. Bisa diaktifkan kembali kapan saja.', tone: 'warning', confirmText: 'Nonaktifkan' }))) return;
    sendToggle(a);
};
const sendToggle = (a) => router.post(route('app.billing.accounts.update', a.id), {
    type: a.type.value, provider: a.provider, account_name: a.account_name, account_number: a.account_number, instructions: a.instructions, is_active: !a.is_active,
}, { preserveScroll: true });
</script>

<template>
    <Head title="Tagihan & pajak" />

    <h1 class="text-2xl font-semibold tracking-tight">Tagihan & pajak</h1>
    <p class="mt-1 text-sm text-fg-muted">Identitas di dokumen, penomoran, pajak, dan rekening tujuan pembayaran.</p>

    <!-- Rekening -->
    <section class="admin-card mt-6 p-5">
        <div class="flex items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold">Rekening & QRIS</h2>
                <p class="text-sm text-fg-muted">Tampil di invoice (PDF & portal) sebagai tujuan transfer.</p>
            </div>
            <button type="button" class="admin-btn admin-btn-primary" @click="openAccount()"><AppIcon name="plus" class="size-4" /> Tambah</button>
        </div>
        <ul v-if="accounts.length" class="mt-4 grid grid-cols-1 gap-3 md:grid-cols-2">
            <li v-for="a in accounts" :key="a.id" class="flex items-start gap-3 rounded-xl border border-border p-4" :class="{ 'opacity-60': !a.is_active }">
                <img v-if="a.qris_url" :src="a.qris_url" alt="QRIS" class="size-16 rounded-lg border border-border object-contain" />
                <span v-else class="inline-flex size-10 shrink-0 items-center justify-center rounded-lg bg-surface"><AppIcon :name="a.type.value === 'bank' ? 'building' : 'wallet'" class="size-5" /></span>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2"><p class="font-medium">{{ a.provider }}</p><StatusBadge :status="a.type" /></div>
                    <p v-if="a.account_number" class="text-sm tabular-nums">{{ a.account_number }}</p>
                    <p v-if="a.account_name" class="text-xs text-fg-muted">a.n. {{ a.account_name }}</p>
                    <div class="mt-2 flex gap-3 text-xs">
                        <button type="button" class="font-medium text-accent" @click="openAccount(a)">Edit</button>
                        <button type="button" class="text-fg-muted hover:text-fg" @click="toggle(a)">{{ a.is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                        <button type="button" class="text-fg-muted hover:text-danger" @click="removeAccount(a)">Hapus</button>
                    </div>
                </div>
            </li>
        </ul>
        <EmptyState v-else icon="wallet" title="Belum ada rekening" text="Tambahkan rekening bank, e-wallet, atau QRIS agar klien tahu ke mana harus membayar." />
    </section>

    <form class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2" @submit.prevent="save">
        <section class="admin-card space-y-4 p-5">
            <h2 class="font-semibold">Identitas di dokumen</h2>
            <FormField v-model="form.company_name" label="Nama usaha" :error="form.errors.company_name" required />
            <FormField v-model="form.company_address" type="textarea" :rows="2" label="Alamat" :error="form.errors.company_address" />
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <FormField v-model="form.company_phone" label="Telepon" :error="form.errors.company_phone" />
                <FormField v-model="form.company_email" type="email" label="Email" :error="form.errors.company_email" />
                <FormField v-model="form.company_npwp" label="NPWP (opsional)" :error="form.errors.company_npwp" />
                <div />
                <FormField v-model="form.signer_name" label="Penanda tangan" placeholder="mis. Raka Pratama" :error="form.errors.signer_name" />
                <FormField v-model="form.signer_title" label="Jabatan" :error="form.errors.signer_title" />
            </div>
        </section>

        <section class="admin-card space-y-4 p-5">
            <h2 class="font-semibold">Penomoran & jatuh tempo</h2>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <FormField v-model="form.invoice_prefix" label="Prefix invoice" :hint="example(form.invoice_prefix)" :error="form.errors.invoice_prefix" />
                <FormField v-model="form.quote_prefix" label="Prefix penawaran" :hint="example(form.quote_prefix)" :error="form.errors.quote_prefix" />
                <FormField v-model="form.receipt_prefix" label="Prefix kwitansi" :hint="example(form.receipt_prefix)" :error="form.errors.receipt_prefix" />
                <FormField v-model.number="form.due_days" type="number" min="0" label="Jatuh tempo (hari)" :error="form.errors.due_days" />
                <FormField v-model.number="form.quote_valid_days" type="number" min="1" label="Penawaran berlaku (hari)" :error="form.errors.quote_valid_days" />
            </div>
            <label class="flex items-start gap-3 rounded-lg border border-border p-3 text-sm">
                <input v-model="form.reminders_enabled" type="checkbox" class="mt-0.5 size-4 accent-[var(--color-accent)]" />
                <span><span class="font-medium">Pengingat otomatis</span><span class="block text-xs text-fg-muted">Email ke klien 3 hari sebelum jatuh tempo, lalu setiap 7 hari setelah lewat jatuh tempo.</span></span>
            </label>
        </section>

        <section class="admin-card space-y-4 p-5">
            <h2 class="font-semibold">Pajak</h2>
            <div class="rounded-lg bg-surface p-3 text-sm text-fg-muted">
                <p><strong class="text-fg">PPh Final UMKM</strong> dicatat di pembukuan dari omzet (tidak ditagihkan ke klien).</p>
                <p class="mt-1"><strong class="text-fg">PPh 23</strong> dipotong klien badan saat membayar; pilih per pembayaran saat verifikasi.</p>
                <p class="mt-1"><strong class="text-fg">PPN</strong> hanya bila usaha sudah PKP.</p>
            </div>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <FormField v-model="form.pph_final_rate" type="number" min="0" label="PPh Final (%)" :error="form.errors.pph_final_rate" />
                <FormField v-model="form.pph23_rate" type="number" min="0" label="PPh 23 (%)" :error="form.errors.pph23_rate" />
                <FormField v-model="form.ppn_rate" type="number" min="0" label="PPN (%)" :error="form.errors.ppn_rate" />
            </div>
            <label class="flex items-start gap-3 rounded-lg border border-border p-3 text-sm">
                <input v-model="form.ppn_enabled" type="checkbox" class="mt-0.5 size-4 accent-[var(--color-accent)]" />
                <span><span class="font-medium">Aktifkan PPN di penawaran & invoice</span><span class="block text-xs text-fg-muted">Biarkan mati selama belum menjadi Pengusaha Kena Pajak (PKP).</span></span>
            </label>
        </section>

        <section class="admin-card space-y-4 p-5">
            <h2 class="font-semibold">Syarat & ketentuan default</h2>
            <FormField v-model="form.terms_id" type="textarea" :rows="3" label="Invoice — Bahasa Indonesia" :error="form.errors.terms_id" />
            <FormField v-model="form.terms_en" type="textarea" :rows="3" label="Invoice — English" :error="form.errors.terms_en" />
            <FormField v-model="form.quote_terms_id" type="textarea" :rows="3" label="Penawaran — Bahasa Indonesia" :error="form.errors.quote_terms_id" />
            <FormField v-model="form.quote_terms_en" type="textarea" :rows="3" label="Penawaran — English" :error="form.errors.quote_terms_en" />
        </section>

        <div class="flex justify-end lg:col-span-2">
            <button type="submit" class="admin-btn admin-btn-primary" :disabled="form.processing || !form.isDirty">Simpan pengaturan</button>
        </div>
    </form>

    <AppModal :show="editing !== null" :title="editing?.id ? 'Edit rekening' : 'Tambah rekening'" @close="editing = null">
        <form id="account-form" class="grid grid-cols-1 gap-4 sm:grid-cols-2" @submit.prevent="saveAccount">
            <FormField v-model="account.type" type="select" label="Jenis" :options="methods" />
            <FormField v-model="account.provider" :label="account.type === 'qris' ? 'Nama' : account.type === 'bank' ? 'Bank' : 'E-wallet'" :placeholder="account.type === 'bank' ? 'BCA, Mandiri…' : account.type === 'ewallet' ? 'GoPay, OVO, DANA…' : 'QRIS codevas'" :error="account.errors.provider" required />
            <template v-if="account.type !== 'qris'">
                <FormField v-model="account.account_number" :label="account.type === 'bank' ? 'Nomor rekening' : 'Nomor HP / akun'" :error="account.errors.account_number" required />
                <FormField v-model="account.account_name" label="Atas nama" :error="account.errors.account_name" required />
            </template>
            <label v-else class="sm:col-span-2">
                <span class="admin-label">Gambar QRIS (PNG/JPG)</span>
                <div class="flex items-center gap-4">
                    <img v-if="qrisPreview" :src="qrisPreview" alt="" class="size-24 rounded-lg border border-border object-contain" />
                    <input type="file" accept="image/png,image/jpeg" class="admin-input py-1.5" @change="pickQris" />
                </div>
                <p v-if="account.errors.qris" class="mt-1.5 text-[13px] text-danger">{{ account.errors.qris }}</p>
            </label>
            <FormField v-model="account.instructions" type="textarea" :rows="2" label="Petunjuk tambahan (opsional)" class="sm:col-span-2" />
            <label class="flex items-center gap-2 text-sm sm:col-span-2"><input v-model="account.is_active" type="checkbox" class="size-4 accent-[var(--color-accent)]" /> Aktif (tampil di invoice)</label>
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="editing = null">Batal</button>
            <button type="submit" form="account-form" class="admin-btn admin-btn-primary" :disabled="account.processing">Simpan</button>
        </template>
    </AppModal>
</template>
