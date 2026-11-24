<script setup>
import { onMounted, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import AppModal from '../../../components/AppModal.vue';
import FormField from '../../../components/FormField.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';
import { date, money } from '../../../lib/format';
import { confirmDialog } from '../../../lib/confirm';

const props = defineProps({
    expenses: Object, total: Number, byAccount: Array, filters: Object,
    expenseAccounts: Array, cashAccounts: Array, projects: Array, lockDate: String,
});

const filter = ref({ ...props.filters });
const apply = () => router.get(route('app.accounting.expenses.index'), Object.fromEntries(Object.entries(filter.value).filter(([, v]) => v)), { preserveState: true, replace: true });

const editing = ref(null); // null | {} | expense
const form = useForm({ date: '', account_id: null, paid_from_account_id: null, amount: null, vendor: '', description: '', client_project_id: null, attachment: null });
const open = (expense = null) => {
    form.reset();
    form.clearErrors();
    if (expense) {
        Object.assign(form, {
            date: expense.date, account_id: expense.account_id, paid_from_account_id: expense.paid_from_account_id, amount: expense.amount,
            vendor: expense.vendor ?? '', description: expense.description, client_project_id: expense.client_project_id, attachment: null,
        });
    } else {
        form.date = new Date().toLocaleDateString('sv-SE');
        form.paid_from_account_id = props.cashAccounts.find((a) => a.label === 'Bank')?.value ?? props.cashAccounts[0]?.value ?? null;
    }
    editing.value = expense ?? {};
};
const save = () => {
    const url = editing.value.id ? route('app.accounting.expenses.update', editing.value.id) : route('app.accounting.expenses.store');
    form.post(url, { preserveScroll: true, forceFormData: true, onSuccess: () => (editing.value = null) });
};
const destroy = async (e) => {
    const ok = await confirmDialog({ title: `Hapus biaya ${e.number}?`, message: `${e.description} · ${money(e.amount)}. Jurnalnya dibalik otomatis.`, tone: 'danger', confirmText: 'Hapus biaya' });
    if (ok) router.delete(route('app.accounting.expenses.destroy', e.id), { preserveScroll: true });
};
const locked = (d) => props.lockDate && d <= props.lockDate;

onMounted(() => {
    if (new URLSearchParams(window.location.search).get('new')) open();
});
</script>

<template>
    <Head title="Pengeluaran" />

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Pengeluaran</h1>
            <p class="mt-1 text-sm text-fg-muted">Setiap pengeluaran otomatis dijurnal: beban bertambah, kas/bank berkurang. Tandai project agar laba per project akurat.</p>
        </div>
        <button type="button" class="admin-btn admin-btn-primary" @click="open()"><AppIcon name="plus" class="size-4" /> Catat pengeluaran</button>
    </div>

    <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end">
        <FormField v-model="filter.from" type="date" label="Dari" class="sm:w-40" />
        <FormField v-model="filter.to" type="date" label="Sampai" class="sm:w-40" />
        <FormField v-model="filter.account" type="select" label="Kategori" :options="expenseAccounts" empty-option="Semua kategori" class="sm:w-60" />
        <FormField v-model="filter.q" label="Cari" placeholder="Nomor, keterangan, vendor" class="sm:w-60" />
        <button type="button" class="admin-btn admin-btn-ghost" @click="apply">Terapkan</button>
    </div>

    <div class="mt-4 grid grid-cols-1 gap-6 lg:grid-cols-4">
        <section class="admin-card overflow-hidden lg:col-span-3">
            <div v-if="expenses.data.length" class="divide-y divide-border">
                <div v-for="e in expenses.data" :key="e.id" class="flex flex-col gap-2 px-4 py-3 sm:flex-row sm:items-center sm:gap-4">
                    <div class="w-24 shrink-0 text-xs text-fg-muted">{{ date(e.date) }}<span class="block text-fg-subtle">{{ e.number }}</span></div>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-sm font-medium">{{ e.description }}</p>
                        <p class="truncate text-xs text-fg-muted">{{ e.account }}<template v-if="e.vendor"> · {{ e.vendor }}</template> · dari {{ e.paid_from }}<template v-if="e.project"> · {{ e.project }}</template></p>
                    </div>
                    <div class="flex items-center gap-3">
                        <a v-if="e.attachment_url" :href="e.attachment_url" target="_blank" class="text-fg-muted hover:text-fg" title="Nota"><AppIcon name="paperclip" class="size-4" /></a>
                        <span class="font-semibold tabular-nums">{{ money(e.amount) }}</span>
                        <template v-if="!locked(e.date)">
                            <button type="button" class="admin-icon-btn size-8" aria-label="Edit" @click="open(e)"><AppIcon name="pencil" class="size-4" /></button>
                            <button type="button" class="admin-icon-btn size-8 text-danger" aria-label="Hapus" @click="destroy(e)"><AppIcon name="trash" class="size-4" /></button>
                        </template>
                        <AppIcon v-else name="lock" class="size-4 text-fg-subtle" title="Periode terkunci" />
                    </div>
                </div>
            </div>
            <EmptyState v-else icon="wallet" title="Belum ada pengeluaran di periode ini" text="Catat langganan software, honor freelancer, iklan, dan biaya lain di sini." />
        </section>

        <aside class="admin-card h-fit p-5">
            <p class="text-xs text-fg-muted">Total periode ini</p>
            <p class="mt-1 text-xl font-semibold tabular-nums">{{ money(total) }}</p>
            <ul class="mt-4 space-y-3 text-sm">
                <li v-for="a in byAccount" :key="a.name">
                    <div class="flex justify-between gap-2"><span class="truncate text-fg-muted">{{ a.name }}</span><span class="tabular-nums">{{ money(a.total) }}</span></div>
                    <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-surface"><div class="h-full rounded-full bg-fg-subtle" :style="{ width: `${(a.total / byAccount[0].total) * 100}%` }" /></div>
                </li>
            </ul>
        </aside>
    </div>
    <Pagination :paginator="expenses" />

    <AppModal :show="editing !== null" :title="editing?.id ? `Edit ${editing.number}` : 'Catat pengeluaran'" width="max-w-xl" @close="editing = null">
        <form id="expense-form" class="grid grid-cols-1 gap-4 sm:grid-cols-2" @submit.prevent="save">
            <FormField v-model="form.description" label="Keterangan" placeholder="mis. Langganan Figma November" class="sm:col-span-2" :error="form.errors.description" required />
            <FormField v-model="form.amount" type="money" label="Jumlah" :error="form.errors.amount" required />
            <FormField v-model="form.date" type="date" label="Tanggal" :error="form.errors.date" required />
            <FormField v-model="form.account_id" type="select" label="Kategori (akun beban)" :options="expenseAccounts" empty-option="— Pilih —" :error="form.errors.account_id" required />
            <FormField v-model="form.paid_from_account_id" type="select" label="Dibayar dari" :options="cashAccounts" :error="form.errors.paid_from_account_id" required />
            <FormField v-model="form.vendor" label="Vendor / penerima (opsional)" :error="form.errors.vendor" />
            <FormField v-model="form.client_project_id" type="select" label="Untuk project (opsional)" :options="projects" empty-option="— Umum / operasional —" />
            <label class="sm:col-span-2">
                <span class="admin-label">Nota / bukti (opsional)</span>
                <input type="file" accept="image/*,application/pdf" class="admin-input py-1.5" @input="form.attachment = $event.target.files[0]" />
                <p v-if="form.errors.attachment" class="mt-1.5 text-[13px] text-danger">{{ form.errors.attachment }}</p>
            </label>
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="editing = null">Batal</button>
            <button type="submit" form="expense-form" class="admin-btn admin-btn-primary" :disabled="form.processing">Simpan</button>
        </template>
    </AppModal>
</template>
