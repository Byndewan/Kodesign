<script setup>
import { onBeforeUnmount, onMounted } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import EmptyState from '../../../components/EmptyState.vue';
import { date, daysUntil, money } from '../../../lib/format';
import { listen, reloadSoon } from '../../../lib/realtime';
import { t } from '../../../lib/i18n';

defineProps({ invoices: Array, quotes: Array, stats: Object });

const page = usePage();
const dueLabel = (inv) => {
    if (!['sent', 'partial'].includes(inv.state)) return date(inv.due_date);
    if (inv.overdue) return t('billing.overdue_days', { days: inv.days_overdue });
    const days = daysUntil(inv.due_date);
    return days === 0 ? t('billing.due_today') : t('billing.due_in', { days });
};

let stop = () => {};
onMounted(() => (stop = listen(`client.${page.props.auth.client.id}`, '.billing.changed', () => reloadSoon(['invoices', 'quotes', 'stats']))));
onBeforeUnmount(() => stop());
</script>

<template>
    <Head :title="t('billing.title')" />

    <h1 class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ t('billing.title') }}</h1>
    <p class="mt-1 text-fg-muted">{{ t('billing.subtitle') }}</p>

    <div class="mt-6 grid grid-cols-2 gap-3 sm:max-w-lg">
        <div class="admin-card p-4">
            <p class="text-xs text-fg-muted">{{ t('billing.outstanding') }}</p>
            <p class="mt-1 text-xl font-semibold tabular-nums">{{ money(stats.outstanding) }}</p>
        </div>
        <div class="admin-card p-4" :class="{ 'border-danger/40': stats.overdue }">
            <p class="text-xs text-fg-muted">{{ t('billing.overdue') }}</p>
            <p class="mt-1 text-xl font-semibold tabular-nums" :class="{ 'text-danger': stats.overdue }">{{ money(stats.overdue) }}</p>
        </div>
    </div>

    <h2 class="mt-8 mb-3 font-semibold">{{ t('billing.invoices') }}</h2>
    <div class="admin-card overflow-hidden">
        <div v-if="invoices.length" class="divide-y divide-border">
            <Link v-for="inv in invoices" :key="inv.id" :href="route('portal.invoices.show', inv.id)" prefetch
                  class="flex items-center gap-4 px-4 py-4 transition hover:bg-surface/60">
                <span class="hidden size-10 shrink-0 items-center justify-center rounded-lg bg-surface sm:inline-flex"><AppIcon name="receipt" class="size-5 text-fg-muted" /></span>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-sm font-semibold tabular-nums">{{ inv.number }}</span>
                        <StatusBadge :status="inv.status" />
                    </div>
                    <p class="mt-0.5 truncate text-sm">{{ inv.title }}</p>
                    <p class="text-xs" :class="inv.overdue ? 'font-medium text-danger' : 'text-fg-muted'">{{ dueLabel(inv) }}</p>
                </div>
                <div class="text-right">
                    <p class="font-semibold tabular-nums">{{ money(inv.balance > 0 && inv.state !== 'void' ? inv.balance : inv.total) }}</p>
                    <p v-if="inv.balance > 0 && inv.amount_paid > 0" class="text-xs text-fg-muted tabular-nums">/ {{ money(inv.total) }}</p>
                </div>
                <AppIcon name="chevron-right" class="size-4 shrink-0 text-fg-subtle" />
            </Link>
        </div>
        <EmptyState v-else icon="receipt" :title="t('billing.no_invoices')" />
    </div>

    <template v-if="quotes.length">
        <h2 class="mt-8 mb-3 font-semibold">{{ t('billing.quotes') }}</h2>
        <div class="admin-card divide-y divide-border overflow-hidden">
            <a v-for="q in quotes" :key="q.id" :href="q.url" class="flex items-center gap-4 px-4 py-4 transition hover:bg-surface/60">
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-sm font-semibold tabular-nums">{{ q.number }}</span>
                        <StatusBadge :status="q.status" />
                    </div>
                    <p class="mt-0.5 truncate text-sm">{{ q.title }}</p>
                </div>
                <p class="font-semibold tabular-nums">{{ money(q.total) }}</p>
                <AppIcon name="chevron-right" class="size-4 shrink-0 text-fg-subtle" />
            </a>
        </div>
    </template>
</template>
