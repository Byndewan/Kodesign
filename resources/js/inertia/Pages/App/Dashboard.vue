<script setup>
import { onBeforeUnmount, onMounted } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppIcon from '../../components/AppIcon.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import ProgressBar from '../../components/ProgressBar.vue';
import { date, daysUntil, money, moneyShort, relative } from '../../lib/format';
import { listen, reloadSoon } from '../../lib/realtime';

defineProps({ stats: Object, pipeline: Array, deadlines: Array, followUps: Array, activities: Array });

const page = usePage();
const reload = () => reloadSoon(['stats', 'pipeline', 'deadlines', 'followUps', 'activities']);

let stops = [];
onMounted(() => {
    stops = ['.leads.changed', '.project.changed', '.admin.changed'].map((event) => listen('admin', event, reload));
});
onBeforeUnmount(() => stops.forEach((stop) => stop()));

const dueLabel = (value) => {
    const days = daysUntil(value);
    if (days === null) return '';
    if (days < 0) return `Telat ${Math.abs(days)} hari`;
    if (days === 0) return 'Hari ini';
    return `${days} hari lagi`;
};
</script>

<template>
    <Head title="Dashboard" />

    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Halo, {{ page.props.auth.user.name.split(' ')[0] }} 👋</h1>
            <p class="mt-1 text-sm text-fg-muted">Ringkasan bisnis {{ page.props.site.name }} hari ini.</p>
        </div>
        <div class="flex gap-2">
            <Link :href="route('app.leads.index')" class="admin-btn admin-btn-secondary"><AppIcon name="kanban" class="size-4" /> Pipeline</Link>
            <Link :href="route('app.projects.index')" class="admin-btn admin-btn-primary"><AppIcon name="folder" class="size-4" /> Project</Link>
        </div>
    </div>

    <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-3 xl:grid-cols-6">
        <div v-for="card in [
            { label: 'Project aktif', value: stats.active_projects, icon: 'folder' },
            { label: 'Selesai bulan ini', value: stats.done_this_month, icon: 'check-circle' },
            { label: 'Permintaan terbuka', value: stats.open_requests, icon: 'message' },
            { label: 'Lead aktif', value: stats.open_leads, icon: 'users' },
            { label: 'Nilai pipeline', value: moneyShort(stats.pipeline_value), icon: 'trending-up', title: money(stats.pipeline_value) },
            { label: 'Deal bulan ini', value: stats.won_this_month, icon: 'award' },
        ]" :key="card.label" class="admin-card p-4" :title="card.title">
            <p class="flex items-center gap-1.5 text-xs text-fg-muted"><AppIcon :name="card.icon" class="size-3.5" /> {{ card.label }}</p>
            <p class="mt-2 text-2xl font-semibold tracking-tight tabular-nums">{{ card.value }}</p>
        </div>
    </div>

    <!-- Pipeline -->
    <section class="admin-card mt-4 p-5">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold">Pipeline penjualan</h2>
            <Link :href="route('app.leads.index')" class="text-sm text-fg-muted hover:text-fg">Buka pipeline →</Link>
        </div>
        <div class="mt-4 grid grid-cols-2 gap-3 md:grid-cols-4">
            <Link v-for="stage in pipeline" :key="stage.value" :href="route('app.leads.index')" class="rounded-lg border border-border p-3 transition hover:border-border-strong">
                <StatusBadge :status="stage" />
                <p class="mt-2 text-xl font-semibold tabular-nums">{{ stage.count }}</p>
                <p class="text-xs text-fg-subtle">{{ money(stage.value) }}</p>
            </Link>
        </div>
    </section>

    <div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-2">
        <section class="admin-card">
            <h2 class="border-b border-border px-5 py-4 font-semibold">Deadline 14 hari ke depan</h2>
            <Link v-for="project in deadlines" :key="project.id" :href="route('app.projects.show', project.code)" prefetch class="block border-b border-border px-5 py-3 last:border-0 hover:bg-surface/60">
                <div class="flex items-center justify-between gap-3">
                    <p class="min-w-0 truncate text-sm font-medium">{{ project.title }} <span class="font-normal text-fg-subtle">· {{ project.client?.name }}</span></p>
                    <span class="shrink-0 text-xs font-medium" :class="daysUntil(project.due_date) < 0 ? 'text-danger' : daysUntil(project.due_date) <= 3 ? 'text-warning' : 'text-fg-muted'">{{ dueLabel(project.due_date) }}</span>
                </div>
                <ProgressBar :value="project.progress" class="mt-2" />
            </Link>
            <p v-if="!deadlines.length" class="px-5 py-10 text-center text-sm text-fg-muted">Tidak ada deadline dekat. 🎉</p>
        </section>

        <section class="admin-card">
            <h2 class="border-b border-border px-5 py-4 font-semibold">Follow-up lead</h2>
            <Link v-for="lead in followUps" :key="lead.id" :href="route('app.leads.show', lead.id)" prefetch class="flex items-center justify-between gap-3 border-b border-border px-5 py-3 last:border-0 hover:bg-surface/60">
                <div class="min-w-0">
                    <p class="truncate text-sm font-medium">{{ lead.name }}</p>
                    <p class="truncate text-xs text-fg-subtle">{{ lead.company || lead.email }}</p>
                </div>
                <div class="flex shrink-0 items-center gap-2">
                    <StatusBadge :status="lead.stage" />
                    <span class="text-xs" :class="daysUntil(lead.next_follow_up_at) < 0 ? 'text-danger' : 'text-fg-muted'">{{ date(lead.next_follow_up_at) }}</span>
                </div>
            </Link>
            <p v-if="!followUps.length" class="px-5 py-10 text-center text-sm text-fg-muted">Tidak ada follow-up yang jatuh tempo.</p>
        </section>
    </div>

    <section class="admin-card mt-4">
        <h2 class="border-b border-border px-5 py-4 font-semibold">Aktivitas terbaru</h2>
        <ul class="divide-y divide-border">
            <li v-for="item in activities" :key="item.id" class="flex items-start gap-3 px-5 py-3">
                <span class="mt-1.5 size-2 shrink-0 rounded-full" :class="item.causer_type === 'client' ? 'bg-accent' : 'bg-border-strong'" />
                <div class="min-w-0 flex-1">
                    <p class="text-sm">{{ item.description }}</p>
                    <p class="mt-0.5 text-xs text-fg-subtle">
                        {{ item.causer }} · {{ relative(item.created_at) }}
                        <template v-if="item.project"> · <Link :href="route('app.projects.show', item.project.code)" class="hover:text-fg">{{ item.project.code }}</Link></template>
                        <template v-else-if="item.lead"> · <Link :href="route('app.leads.show', item.lead.id)" class="hover:text-fg">Lead: {{ item.lead.name }}</Link></template>
                    </p>
                </div>
            </li>
            <li v-if="!activities.length" class="px-5 py-10 text-center text-sm text-fg-muted">Belum ada aktivitas.</li>
        </ul>
    </section>
</template>
