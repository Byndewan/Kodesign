<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import AppModal from '../../../components/AppModal.vue';
import FormField from '../../../components/FormField.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import DocumentItems from '../../../components/DocumentItems.vue';
import { date, money } from '../../../lib/format';
import { listen, reloadSoon } from '../../../lib/realtime';
import { t } from '../../../lib/i18n';
import { confirmDialog } from '../../../lib/confirm';
import { acceptFrom, checkFiles } from '../../../lib/files';

const props = defineProps({ invoice: Object, payments: Array, hasPending: Boolean, pendingAmount: Number, payableAmount: Number, accounts: Array, methods: Array, proof: Object });

// Bukti transfer dicek begitu dipilih (ukuran & format), bukan setelah upload gagal.
const proofError = ref('');
const pickProof = (event) => {
    const file = event.target.files?.[0] ?? null;
    const problem = file ? checkFiles([file], { maxMb: props.proof.max_mb, extensions: props.proof.extensions }) : null;
    proofError.value = problem ? t(`files.${problem.code === 'size' ? 'too_large' : 'wrong_type'}`, problem) : '';
    form.proof = problem ? null : file;
    if (problem) event.target.value = '';
};

const page = usePage();
// Bukti yang sedang diverifikasi sudah menutup sebagian/seluruh sisa → hanya sisanya yang bisa dikirim.
const payable = computed(() => ['sent', 'partial'].includes(props.invoice.state) && props.payableAmount > 0);
const labels = computed(() => ({
    description: t('billing.items'), qty: t('billing.qty'), price: t('billing.price'), amount: t('billing.amount'),
    subtotal: t('billing.subtotal'), discount: t('billing.discount'), ppn: t('billing.ppn'), total: t('billing.total'),
    paid: t('billing.paid'), balance: t('billing.balance'),
}));
const transferAccounts = computed(() => props.accounts.filter((a) => a.type.value !== 'qris'));
const qris = computed(() => props.accounts.filter((a) => a.type.value === 'qris' && a.qris_url));

const copiedId = ref(null);
const copy = async (account) => {
    await navigator.clipboard.writeText(String(account.account_number).replace(/\s/g, ''));
    copiedId.value = account.id;
    setTimeout(() => (copiedId.value = null), 2000);
};

// ---------------------------------------------------------------- konfirmasi pembayaran
const showPay = ref(false);
const form = useForm({ amount: null, method: 'bank', payment_account_id: null, paid_at: '', reference: '', notes: '', proof: null });
const accountOptions = computed(() => props.accounts.filter((a) => a.type.value === form.method).map((a) => ({ value: a.id, label: `${a.provider}${a.account_number ? ' · ' + a.account_number : ''}` })));
const openPay = () => {
    form.reset();
    form.clearErrors();
    proofError.value = '';
    form.amount = props.payableAmount;
    form.paid_at = new Date().toLocaleDateString('sv-SE'); // YYYY-MM-DD lokal
    form.method = props.accounts[0]?.type.value ?? 'bank';
    form.payment_account_id = accountOptions.value[0]?.value ?? null;
    showPay.value = true;
};
const onMethod = () => (form.payment_account_id = accountOptions.value[0]?.value ?? null);

// Cek nominal langsung saat diketik: salah ketik (mis. kelebihan satu nol) harus terlihat sebelum dikirim.
const enteredAmount = computed(() => Number(form.amount) || 0);
const amountOver = computed(() => enteredAmount.value > props.payableAmount);
const amountState = computed(() => {
    if (!enteredAmount.value) return null;
    if (amountOver.value) return 'over';
    return enteredAmount.value === props.payableAmount ? 'exact' : 'partial';
});
const amountError = computed(() => form.errors.amount || (amountOver.value ? t('billing.amount_over', { max: money(props.payableAmount) }) : ''));

const submit = async () => {
    if (!enteredAmount.value || amountOver.value) return;
    const account = accountOptions.value.find((a) => a.value === form.payment_account_id);
    const ok = await confirmDialog({
        title: t('billing.pay_confirm_title'),
        message: t('billing.pay_confirm_message'),
        icon: 'wallet',
        details: [
            { label: t('billing.to_pay'), value: money(props.payableAmount) },
            { label: t('billing.amount_paid'), value: money(form.amount || 0), strong: true },
            { label: t('billing.paid_at'), value: date(form.paid_at) },
            { label: t('billing.method'), value: props.methods.find((m) => m.value === form.method)?.label ?? form.method },
            account && { label: t('billing.to_account'), value: account.label },
            { label: t('billing.proof'), value: form.proof?.name ?? '—' },
        ],
        acknowledge: t('billing.pay_confirm_ack'),
        confirmText: t('billing.pay_confirm_button'),
    });
    if (!ok) return;
    form.post(route('portal.invoices.pay', props.invoice.id), { preserveScroll: true, forceFormData: true, onSuccess: () => (showPay.value = false) });
};

let stop = () => {};
onMounted(() => (stop = listen(`client.${page.props.auth.client.id}`, '.billing.changed', () => reloadSoon(['invoice', 'payments', 'hasPending', 'pendingAmount', 'payableAmount', 'accounts']))));
onBeforeUnmount(() => stop());
</script>

<template>
    <Head :title="invoice.number" />

    <Link :href="route('portal.billing')" class="inline-flex items-center gap-1.5 text-sm text-fg-muted hover:text-fg"><AppIcon name="arrow-left" class="size-4" /> {{ t('billing.title') }}</Link>

    <div class="mt-3 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-2xl font-semibold tracking-tight tabular-nums">{{ invoice.number }}</h1>
                <StatusBadge :status="invoice.status" />
            </div>
            <p class="mt-1 text-fg-muted">{{ invoice.title }}</p>
            <p v-if="invoice.project" class="text-sm text-fg-subtle">{{ t('billing.project') }}: {{ invoice.project.code }}</p>
        </div>
        <div class="flex gap-2">
            <a :href="invoice.pdf_url" target="_blank" class="admin-btn admin-btn-ghost"><AppIcon name="download" class="size-4" /> {{ t('billing.download') }}</a>
            <button v-if="payable" type="button" class="admin-btn admin-btn-accent" @click="openPay"><AppIcon name="check" class="size-4" /> {{ t('billing.confirm') }}</button>
        </div>
    </div>

    <div v-if="hasPending" class="mt-5 flex items-center gap-2 rounded-xl border border-warning/50 bg-warning/5 p-4 text-sm">
        <AppIcon name="clock" class="size-4 shrink-0 text-warning" />
        <span>{{ payable ? t('billing.pending_note', { amount: money(pendingAmount), remaining: money(payableAmount) }) : t('billing.pending_full_note') }}</span>
    </div>
    <div v-else-if="invoice.state === 'paid'" class="mt-5 flex items-center gap-2 rounded-xl border border-success/40 bg-success/5 p-4 text-sm"><AppIcon name="check-circle" class="size-4 text-success" /> {{ t('billing.paid_note') }}</div>
    <div v-else-if="invoice.state === 'void'" class="mt-5 rounded-xl border border-danger/40 bg-danger/5 p-4 text-sm">{{ t('billing.void_note') }}</div>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-5">
        <section class="admin-card p-5 lg:col-span-3">
            <dl class="mb-5 grid grid-cols-2 gap-4 text-sm sm:grid-cols-3">
                <div><dt class="text-xs text-fg-subtle">{{ t('billing.issued') }}</dt><dd class="font-medium">{{ date(invoice.issue_date) }}</dd></div>
                <div><dt class="text-xs text-fg-subtle">{{ t('billing.due') }}</dt><dd class="font-medium" :class="{ 'text-danger': invoice.overdue }">{{ date(invoice.due_date) }}</dd></div>
                <div><dt class="text-xs text-fg-subtle">{{ t('billing.balance') }}</dt><dd class="font-semibold tabular-nums">{{ money(invoice.balance) }}</dd></div>
            </dl>
            <DocumentItems :doc="invoice" :labels="labels" show-balance />
            <div v-if="invoice.notes" class="mt-5 rounded-lg bg-surface p-3 text-sm whitespace-pre-line">{{ invoice.notes }}</div>
            <p v-if="invoice.terms" class="mt-4 text-xs whitespace-pre-line text-fg-muted">{{ invoice.terms }}</p>
        </section>

        <aside class="space-y-6 lg:col-span-2">
            <section v-if="payable && accounts.length" class="admin-card p-5">
                <h2 class="font-semibold">{{ t('billing.how_to_pay') }}</h2>
                <p class="mt-1 text-sm text-fg-muted">{{ t('billing.how_to_pay_text') }}</p>
                <ul class="mt-4 space-y-3">
                    <li v-for="a in transferAccounts" :key="a.id" class="rounded-lg border border-border p-3">
                        <p class="text-xs text-fg-subtle">{{ a.type.label }}</p>
                        <div class="flex items-center justify-between gap-2">
                            <p class="font-medium">{{ a.provider }} <span class="tabular-nums">{{ a.account_number }}</span></p>
                            <button type="button" class="admin-btn admin-btn-ghost h-7 px-2 text-xs" @click="copy(a)"><AppIcon :name="copiedId === a.id ? 'check' : 'copy'" class="size-3.5" /> {{ copiedId === a.id ? t('billing.copied') : t('billing.copy') }}</button>
                        </div>
                        <p v-if="a.account_name" class="text-xs text-fg-muted">{{ t('billing.account_name', { name: a.account_name }) }}</p>
                        <p v-if="a.instructions" class="mt-1 text-xs whitespace-pre-line text-fg-muted">{{ a.instructions }}</p>
                    </li>
                    <li v-for="a in qris" :key="a.id" class="rounded-lg border border-border p-3 text-center">
                        <img :src="a.qris_url" :alt="a.provider" class="mx-auto w-full max-w-56 rounded-lg bg-white p-2" loading="lazy" />
                        <p class="mt-2 text-xs text-fg-muted">{{ t('billing.scan_qris') }}</p>
                    </li>
                </ul>
                <button type="button" class="admin-btn admin-btn-accent mt-4 w-full" @click="openPay"><AppIcon name="check" class="size-4" /> {{ t('billing.confirm') }}</button>
            </section>

            <section v-if="payments.length" class="admin-card p-5">
                <h2 class="font-semibold">{{ t('billing.payments') }}</h2>
                <ul class="mt-3 space-y-3">
                    <li v-for="p in payments" :key="p.id" class="rounded-lg border border-border p-3 text-sm">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="font-semibold tabular-nums">{{ money(p.settled) }}</p>
                                <p class="text-xs text-fg-muted">{{ p.method.label }} · {{ date(p.paid_at) }}</p>
                                <p v-if="p.withholding_amount" class="text-xs text-fg-muted">{{ t('billing.withholding') }}: {{ money(p.withholding_amount) }}</p>
                            </div>
                            <StatusBadge :status="p.status" />
                        </div>
                        <p v-if="p.status.value === 'rejected' && p.rejection_reason" class="mt-1 text-xs text-danger">{{ t('billing.reason', { reason: p.rejection_reason }) }}</p>
                        <a v-if="p.receipt_url" :href="p.receipt_url" target="_blank" class="mt-2 inline-flex items-center gap-1 text-xs font-medium text-accent hover:underline"><AppIcon name="download" class="size-3.5" /> {{ t('billing.receipt') }} {{ p.number }}</a>
                    </li>
                </ul>
            </section>
        </aside>
    </div>

    <AppModal :show="showPay" :title="t('billing.confirm_title')" @close="showPay = false">
        <form id="pay-form" class="grid grid-cols-1 gap-4 sm:grid-cols-2" @submit.prevent="submit">
            <div :class="['rounded-xl border p-4 sm:col-span-2', amountState === 'over' ? 'border-danger/50 bg-danger/5' : 'border-border bg-surface/50']">
                <div class="flex items-baseline justify-between gap-3">
                    <span class="text-sm text-fg-muted">{{ t('billing.to_pay') }}</span>
                    <span class="text-xl font-semibold tabular-nums">{{ money(payableAmount) }}</span>
                </div>
                <FormField v-model="form.amount" type="money" :label="t('billing.amount_paid')" :error="amountError" class="mt-3" required />
                <p v-if="amountState === 'exact'" class="mt-1.5 flex items-center gap-1.5 text-[13px] text-success"><AppIcon name="check-circle" class="size-4" /> {{ t('billing.amount_exact') }}</p>
                <p v-else-if="amountState === 'partial'" class="mt-1.5 flex items-center gap-1.5 text-[13px] text-warning"><AppIcon name="alert" class="size-4" /> {{ t('billing.amount_partial', { remaining: money(payableAmount - enteredAmount) }) }}</p>
                <button v-if="amountState !== 'exact'" type="button" class="mt-2 text-xs font-medium text-accent hover:underline" @click="form.amount = payableAmount">{{ t('billing.use_full', { amount: money(payableAmount) }) }}</button>
            </div>
            <FormField v-model="form.paid_at" type="date" :label="t('billing.paid_at')" :error="form.errors.paid_at" required />
            <FormField v-model="form.method" type="select" :label="t('billing.method')" :options="methods" @update:model-value="onMethod" />
            <FormField v-if="accountOptions.length" v-model="form.payment_account_id" type="select" :label="t('billing.to_account')" :options="accountOptions" :error="form.errors.payment_account_id" />
            <FormField v-model="form.reference" :label="t('billing.reference')" class="sm:col-span-2" :error="form.errors.reference" />
            <label class="sm:col-span-2">
                <span class="admin-label">{{ t('billing.proof') }}<span class="text-danger">*</span></span>
                <input type="file" :accept="acceptFrom(proof.extensions)" class="admin-input py-1.5" required @change="pickProof" />
                <p class="mt-1 text-xs text-fg-subtle">{{ t('billing.proof_hint') }}</p>
                <p v-if="proofError || form.errors.proof" class="mt-1.5 text-[13px] text-danger">{{ proofError || form.errors.proof }}</p>
            </label>
            <FormField v-model="form.notes" type="textarea" :rows="2" :label="t('billing.notes')" class="sm:col-span-2" />
            <p class="text-xs text-fg-muted sm:col-span-2">{{ t('billing.withholding_hint') }}</p>
            <div v-if="form.progress" class="h-1.5 overflow-hidden rounded-full bg-surface sm:col-span-2"><div class="h-full bg-accent transition-all" :style="{ width: form.progress.percentage + '%' }" /></div>
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="showPay = false">{{ t('dialog.cancel') }}</button>
            <button type="submit" form="pay-form" class="admin-btn admin-btn-accent" :disabled="form.processing || !enteredAmount || amountOver">{{ t('billing.submit') }}</button>
        </template>
    </AppModal>
</template>
