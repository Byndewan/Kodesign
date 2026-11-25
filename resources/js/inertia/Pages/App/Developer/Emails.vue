<script setup>
import { computed, reactive } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import DeveloperNav from '../../../components/DeveloperNav.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import { dateTime } from '../../../lib/format';
import { confirmDialog } from '../../../lib/confirm';

const props = defineProps({ mails: Object, filters: Object, statuses: Object, counts: Object, period: Object });

const form = reactive({ search: props.filters.search ?? '' });
const apply = (status = props.filters.status) => router.get(route('app.developer.emails.index'), { status: status || undefined, search: form.search || undefined }, { preserveState: true, replace: true });

const tone = { queued: 'info', sent: 'success', failed: 'danger' };
const tabs = computed(() => [
    { value: null, label: 'Semua', count: Object.values(props.counts).reduce((a, b) => a + b, 0) },
    ...Object.entries(props.statuses).map(([value, label]) => ({ value, label, count: props.counts[value] ?? 0 })),
]);

const resend = async (mail) => {
    const ok = await confirmDialog({
        title: 'Kirim ulang email ini?',
        message: 'Email yang sama dikirim lagi ke penerima. Pastikan penyebab gagalnya sudah diperbaiki, atau penerima memang meminta dikirim ulang.',
        icon: 'send',
        details: [
            { label: 'Kepada', value: mail.recipients },
            { label: 'Subjek', value: mail.subject || '—' },
            { label: 'Status', value: mail.status_label },
        ],
        confirmText: 'Kirim ulang',
    });
    if (ok) router.post(route('app.developer.emails.resend', mail.id), {}, { preserveScroll: true });
};
</script>

<template>
    <Head title="Email · Mode Developer" />
    <DeveloperNav title="Riwayat email" description="Setiap email yang dikirim aplikasi: antre, terkirim, atau gagal. Email berisi link rahasia (reset password, aktivasi, lanjutkan chat) tidak bisa dikirim ulang dari sini." :period="period" />

    <div class="mt-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div class="flex flex-wrap gap-1.5">
            <button v-for="tab in tabs" :key="tab.label" type="button" :class="['admin-btn h-8 px-3 text-xs', (filters.status ?? null) === tab.value ? 'admin-btn-primary' : 'admin-btn-secondary']" @click="apply(tab.value)">
                {{ tab.label }}<span class="tabular-nums opacity-70">{{ tab.count }}</span>
            </button>
        </div>
        <form class="flex gap-2" @submit.prevent="apply()">
            <input v-model="form.search" type="search" class="admin-input h-9 w-full sm:w-64" placeholder="Cari penerima, subjek, jenis…" aria-label="Cari email" />
            <button type="submit" class="admin-btn admin-btn-secondary h-9 shrink-0"><AppIcon name="search" class="size-4" /> Cari</button>
        </form>
    </div>

    <div v-if="mails.data.length" class="admin-card mt-4 divide-y divide-border">
        <div v-for="mail in mails.data" :key="mail.id" class="flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <StatusBadge :status="{ label: mail.status_label, tone: tone[mail.status] }" />
                    <span class="rounded bg-surface-2 px-1.5 py-0.5 font-mono text-[11px] text-fg-muted">{{ mail.mailable }}<template v-if="mail.type"> · {{ mail.type }}</template></span>
                    <span v-if="mail.resent" class="text-[11px] text-fg-subtle">kiriman ulang<template v-if="mail.resent.by"> oleh {{ mail.resent.by }}</template></span>
                </div>
                <p class="mt-1 text-sm font-medium break-words">{{ mail.subject || '(tanpa subjek)' }}</p>
                <p class="mt-0.5 text-xs break-all text-fg-muted">ke {{ mail.recipients }}</p>
                <p v-if="mail.error" class="mt-1.5 rounded-md bg-danger/5 px-2.5 py-1.5 font-mono text-xs break-words text-danger">{{ mail.error }}</p>
            </div>
            <div class="flex shrink-0 flex-row items-center justify-between gap-3 text-xs text-fg-muted sm:flex-col sm:items-end">
                <div class="sm:text-right">
                    <p>{{ dateTime(mail.created_at) }}</p>
                    <p v-if="mail.sent_at && mail.status === 'sent'" class="text-fg-subtle">terkirim {{ dateTime(mail.sent_at) }}</p>
                    <p v-if="mail.attempts > 1" class="text-fg-subtle tabular-nums">{{ mail.attempts }}× percobaan</p>
                </div>
                <button v-if="mail.can_resend" type="button" class="admin-btn admin-btn-secondary h-8 px-3 text-xs" @click="resend(mail)"><AppIcon name="send" class="size-3.5" /> Kirim ulang</button>
            </div>
        </div>
    </div>
    <div v-else class="admin-card mt-4"><EmptyState icon="mail" title="Belum ada email" text="Tidak ada email yang cocok dengan filter dan periode ini." /></div>

    <Pagination :paginator="mails" class="mt-4" />
</template>
