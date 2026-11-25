<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import AppModal from '../../../components/AppModal.vue';
import FormField from '../../../components/FormField.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import DocumentItems from '../../../components/DocumentItems.vue';
import { date, dateTime, money } from '../../../lib/format';
import { t } from '../../../lib/i18n';

const props = defineProps({ quote: Object, token: String, canRespond: Boolean });
const page = usePage();
const client = computed(() => page.props.auth?.client ?? null);

const labels = computed(() => ({
    description: t('billing.items'), qty: t('billing.qty'), price: t('billing.price'), amount: t('billing.amount'),
    subtotal: t('billing.subtotal'), discount: t('billing.discount'), ppn: t('billing.ppn'), total: t('billing.total'),
    paid: t('billing.paid'), balance: t('billing.balance'),
}));

const mode = ref(null); // 'accept' | 'decline'
const form = useForm({ accept: true, name: '', reason: '' });
const open = (which) => {
    form.reset();
    form.clearErrors();
    form.accept = which === 'accept';
    form.name = which === 'accept' ? props.quote.recipient_name : '';
    mode.value = which;
};
const submit = () => form.post(route('quotes.public.respond', props.token), { preserveScroll: true, onSuccess: () => (mode.value = null) });
const state = computed(() => props.quote.status.value);
</script>

<template>
    <Head :title="`${t('quote.title')} ${quote.number}`" />

    <Link v-if="client" :href="route('portal.billing')" class="mb-3 inline-flex items-center gap-1.5 text-sm text-fg-muted hover:text-fg"><AppIcon name="arrow-left" class="size-4" /> {{ t('billing.title') }}</Link>

    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <p class="text-sm text-fg-subtle">{{ t('quote.title') }} · {{ quote.number }}</p>
            <h1 class="mt-1 text-2xl font-semibold tracking-tight sm:text-3xl">{{ quote.title }}</h1>
            <p class="mt-1 text-fg-muted">{{ t('quote.for') }} {{ quote.recipient_company || quote.recipient_name }}</p>
        </div>
        <StatusBadge :status="quote.status" class="self-start" />
    </div>

    <div class="mt-6 admin-card p-5 sm:p-6">
        <dl class="mb-5 flex flex-wrap gap-x-8 gap-y-2 text-sm">
            <div><dt class="text-xs text-fg-subtle">{{ t('billing.issued') }}</dt><dd class="font-medium">{{ date(quote.issue_date) }}</dd></div>
            <div v-if="quote.valid_until"><dt class="text-xs text-fg-subtle">{{ state === 'expired' ? t('quote.expired_on', { date: '' }).trim() : t('quote.valid_until', { date: '' }).trim() }}</dt><dd class="font-medium">{{ date(quote.valid_until) }}</dd></div>
            <div><dt class="text-xs text-fg-subtle">{{ t('billing.total') }}</dt><dd class="text-lg font-semibold tabular-nums">{{ money(quote.total) }}</dd></div>
        </dl>
        <DocumentItems :doc="quote" :labels="labels" />
        <div v-if="quote.notes" class="mt-5 rounded-lg bg-surface p-4 text-sm whitespace-pre-line">{{ quote.notes }}</div>
        <p v-if="quote.terms" class="mt-4 text-xs whitespace-pre-line text-fg-muted">{{ quote.terms }}</p>
    </div>

    <div class="mt-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <a :href="quote.pdf_url" target="_blank" class="admin-btn admin-btn-ghost"><AppIcon name="download" class="size-4" /> {{ t('billing.download') }}</a>
        <div v-if="canRespond" class="flex gap-2">
            <button type="button" class="admin-btn admin-btn-ghost flex-1 sm:flex-none" @click="open('decline')">{{ t('quote.decline') }}</button>
            <button type="button" class="admin-btn admin-btn-accent flex-1 sm:flex-none" @click="open('accept')"><AppIcon name="check" class="size-4" /> {{ t('quote.accept') }}</button>
        </div>
    </div>

    <div v-if="state === 'accepted'" class="mt-6 rounded-xl border border-success/40 bg-success/5 p-4 text-sm">✓ {{ t('quote.accepted_note', { name: quote.accepted_by_name, date: dateTime(quote.responded_at) }) }}</div>
    <div v-else-if="state === 'declined'" class="mt-6 rounded-xl border border-border p-4 text-sm text-fg-muted">{{ t('quote.declined_note') }}</div>
    <div v-else-if="state === 'expired'" class="mt-6 rounded-xl border border-warning/50 bg-warning/5 p-4 text-sm">{{ t('quote.expired_note') }}</div>
    <p class="mt-6 text-center text-xs text-fg-subtle">{{ t('quote.questions') }}</p>

    <AppModal :show="mode !== null" :title="mode === 'accept' ? t('quote.accept_title') : t('quote.decline_title')" :description="mode === 'accept' ? t('quote.accept_text') : ''" @close="mode = null">
        <form id="quote-respond" @submit.prevent="submit">
            <FormField v-if="mode === 'accept'" v-model="form.name" :label="t('quote.accept_name')" :error="form.errors.name" maxlength="150" required />
            <FormField v-else v-model="form.reason" type="textarea" :rows="3" :label="t('quote.decline_reason')" maxlength="1000" />
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="mode = null">{{ t('dialog.cancel') }}</button>
            <button type="submit" form="quote-respond" class="admin-btn" :class="mode === 'accept' ? 'admin-btn-accent' : 'admin-btn-danger'" :disabled="form.processing">
                {{ mode === 'accept' ? t('quote.accept') : t('quote.decline') }}
            </button>
        </template>
    </AppModal>
</template>
