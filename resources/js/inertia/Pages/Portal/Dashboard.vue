<script setup>
import { onBeforeUnmount, onMounted } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppIcon from '../../components/AppIcon.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import ProgressBar from '../../components/ProgressBar.vue';
import EmptyState from '../../components/EmptyState.vue';
import { date, money, relative } from '../../lib/format';
import { t } from '../../lib/i18n';
import { listen, reloadSoon } from '../../lib/realtime';

const props = defineProps({ projects: Array, awaiting: Array, updates: Array, stats: Object, billing: Object });
const page = usePage();

let stops = [];
onMounted(() => {
    stops = props.projects.map((p) => listen(`client-project.${p.id}`, '.project.changed', () => reloadSoon(['projects', 'awaiting', 'updates', 'stats'])));
    stops.push(listen(`client.${page.props.auth.client.id}`, '.billing.changed', () => reloadSoon(['billing'])));
});
onBeforeUnmount(() => stops.forEach((stop) => stop()));
</script>

<template>
    <Head :title="t('nav.dashboard')" />

    <div>
        <h1 class="text-2xl font-semibold tracking-tight sm:text-3xl">{{ t('dashboard.hello', { name: page.props.auth.client.name.split(' ')[0] }) }}</h1>
        <p class="mt-1 text-fg-muted">{{ t('dashboard.subtitle', { site: page.props.site.name }) }}</p>
    </div>

    <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div v-for="item in [
            { key: 'active', icon: 'folder' },
            { key: 'done', icon: 'check-circle' },
            { key: 'open_requests', icon: 'message' },
            { key: 'awaiting', icon: 'flag' },
        ]" :key="item.key" class="admin-card p-4">
            <p class="flex items-center gap-2 text-sm text-fg-muted"><AppIcon :name="item.icon" class="size-4" /> {{ t(`dashboard.${item.key}`) }}</p>
            <p class="mt-2 text-2xl font-semibold tabular-nums">{{ stats[item.key] }}</p>
        </div>
    </div>

    <!-- Tagihan terbuka -->
    <Link v-if="billing?.open_count" :href="route('portal.billing')" class="mt-6 flex items-center gap-4 rounded-xl border p-4 transition hover:bg-surface"
          :class="billing.overdue_count ? 'border-danger/40 bg-danger/5' : 'border-border bg-card'">
        <span class="inline-flex size-10 shrink-0 items-center justify-center rounded-lg bg-surface"><AppIcon name="receipt" class="size-5" :class="billing.overdue_count ? 'text-danger' : 'text-fg-muted'" /></span>
        <span class="min-w-0 flex-1">
            <span class="block text-sm text-fg-muted">{{ t('billing.outstanding') }}<template v-if="billing.overdue_count"> · <span class="font-medium text-danger">{{ t('billing.overdue') }}</span></template></span>
            <span class="block text-lg font-semibold tabular-nums">{{ money(billing.outstanding) }}</span>
        </span>
        <AppIcon name="arrow-right" class="size-4 shrink-0 text-fg-subtle" />
    </Link>

    <!-- Butuh persetujuan -->
    <section v-if="awaiting.length" class="mt-6 rounded-xl border border-info/30 bg-info/8 p-4">
        <h2 class="flex items-center gap-2 text-sm font-semibold"><AppIcon name="flag" class="size-4 text-info" /> {{ t('dashboard.awaiting') }}</h2>
        <ul class="mt-3 space-y-2">
            <li v-for="m in awaiting" :key="m.id">
                <Link :href="route('portal.projects.show', { project: m.project.code, tab: 'milestones' })" class="flex items-center justify-between gap-3 rounded-lg bg-card px-3 py-2.5 text-sm hover:bg-surface">
                    <span class="min-w-0"><span class="font-medium">{{ m.title }}</span> <span class="text-fg-subtle">· {{ m.project.title }}</span></span>
                    <AppIcon name="arrow-right" class="size-4 shrink-0 text-fg-subtle" />
                </Link>
            </li>
        </ul>
    </section>

    <div class="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="lg:col-span-2">
            <h2 class="mb-3 font-semibold">{{ t('nav.projects') }}</h2>
            <div v-if="projects.length" class="space-y-3">
                <Link v-for="project in projects" :key="project.id" :href="route('portal.projects.show', project.code)" prefetch
                      class="admin-card block p-5 transition hover:border-border-strong">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xs font-medium text-fg-subtle">{{ project.code }}<template v-if="project.service"> · {{ project.service }}</template></p>
                            <h3 class="mt-0.5 truncate text-lg font-semibold tracking-tight">{{ project.title }}</h3>
                        </div>
                        <StatusBadge :status="project.status" />
                    </div>
                    <ProgressBar :value="project.progress" class="mt-4" />
                    <div class="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-xs text-fg-muted">
                        <span v-if="project.due_date"><AppIcon name="calendar" class="mr-1 inline size-3.5" />{{ t('project.due') }}: {{ date(project.due_date) }}</span>
                        <span v-if="project.open_requests"><AppIcon name="message" class="mr-1 inline size-3.5" />{{ project.open_requests }} {{ t('dashboard.open_requests').toLowerCase() }}</span>
                    </div>
                </Link>
            </div>
            <div v-else class="admin-card"><EmptyState icon="folder" :title="t('dashboard.no_projects')" /></div>
        </section>

        <section>
            <h2 class="mb-3 font-semibold">{{ t('dashboard.recent') }}</h2>
            <div class="admin-card divide-y divide-border">
                <Link v-for="u in updates" :key="u.id" :href="route('portal.projects.show', u.project.code)" class="block p-4 hover:bg-surface/60">
                    <p class="text-xs text-fg-subtle">{{ u.project.title }} · {{ relative(u.created_at) }}</p>
                    <p class="mt-1 text-sm font-medium">{{ u.title }}</p>
                    <p v-if="u.body" class="mt-1 line-clamp-2 text-sm text-fg-muted">{{ u.body }}</p>
                </Link>
                <p v-if="!updates.length" class="p-6 text-center text-sm text-fg-muted">{{ t('dashboard.no_updates') }}</p>
            </div>
        </section>
    </div>
</template>
