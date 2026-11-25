<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import DeveloperNav from '../../../components/DeveloperNav.vue';
import EmptyState from '../../../components/EmptyState.vue';
import DailyErrorBars from '../../../components/DailyErrorBars.vue';
import OutsidePeriodNotice from '../../../components/OutsidePeriodNotice.vue';
import { relative } from '../../../lib/format';

defineProps({ period: Object, checks: Array, versions: Object, recent: Array, stats: Object, daily: Array, outsideOpen: Number });

const tone = {
    ok: { dot: 'bg-success', text: 'text-success', label: 'Sehat' },
    warning: { dot: 'bg-warning', text: 'text-warning', label: 'Perlu dicek' },
    error: { dot: 'bg-danger', text: 'text-danger', label: 'Bermasalah' },
};
</script>

<template>
    <Head title="Mode Developer" />
    <DeveloperNav title="Ringkasan sistem" description="Kesehatan server, error dari pengguna, dan proses latar belakang." :period="period" />

    <OutsidePeriodNotice :count="outsideOpen" class="mt-4" />

    <div class="mt-4 grid grid-cols-2 gap-3 lg:grid-cols-5">
        <Link :href="route('app.developer.errors.index', { status: 'new' })" class="admin-card p-4 hover:border-border-strong">
            <p class="text-xs text-fg-muted">Error baru</p>
            <p :class="['mt-1 text-2xl font-semibold tabular-nums', stats.new ? 'text-danger' : '']">{{ stats.new }}</p>
        </Link>
        <Link :href="route('app.developer.errors.index', { status: 'investigating' })" class="admin-card p-4 hover:border-border-strong">
            <p class="text-xs text-fg-muted">Diselidiki</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums">{{ stats.investigating }}</p>
        </Link>
        <div class="admin-card p-4">
            <p class="text-xs text-fg-muted">Kejadian</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums">{{ stats.occurrences }}</p>
        </div>
        <div class="admin-card p-4">
            <p class="text-xs text-fg-muted">Klien terdampak</p>
            <p :class="['mt-1 text-2xl font-semibold tabular-nums', stats.clients ? 'text-danger' : '']">{{ stats.clients }}</p>
        </div>
        <Link :href="route('app.developer.jobs.index')" class="admin-card col-span-2 p-4 hover:border-border-strong lg:col-span-1">
            <p class="text-xs text-fg-muted">Job gagal</p>
            <p :class="['mt-1 text-2xl font-semibold tabular-nums', stats.failed_jobs ? 'text-warning' : '']">{{ stats.failed_jobs }}</p>
        </Link>
    </div>

    <section class="admin-card mt-6 p-5">
        <h2 class="font-semibold">Kejadian error per hari</h2>
        <p class="text-xs text-fg-subtle">{{ period.label }}<template v-if="period.key === 'all'"> · maks. 90 hari terakhir</template></p>
        <DailyErrorBars :days="daily" class="mt-4" />
    </section>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-5">
        <section class="admin-card lg:col-span-3">
            <div class="flex items-baseline justify-between gap-3 border-b border-border px-5 py-4">
                <h2 class="font-semibold">Kesehatan sistem</h2>
                <span class="text-xs text-fg-subtle">kondisi saat ini</span>
            </div>
            <ul class="divide-y divide-border">
                <li v-for="check in checks" :key="check.key" class="flex gap-3 px-5 py-3.5">
                    <span :class="['mt-1.5 size-2.5 shrink-0 rounded-full', tone[check.status].dot]" />
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                            <p class="text-sm font-medium">{{ check.label }}</p>
                            <p :class="['text-xs font-semibold', tone[check.status].text]">{{ tone[check.status].label }}</p>
                        </div>
                        <p class="mt-0.5 text-xs break-words text-fg-muted">{{ check.value }}</p>
                        <p v-if="check.hint" class="mt-1.5 rounded-md bg-surface px-2.5 py-1.5 text-xs text-fg">{{ check.hint }}</p>
                    </div>
                </li>
            </ul>
        </section>

        <div class="space-y-6 lg:col-span-2">
            <section class="admin-card">
                <div class="flex items-center justify-between border-b border-border px-5 py-4">
                    <h2 class="font-semibold">Error terbuka</h2>
                    <Link :href="route('app.developer.errors.index')" class="text-xs font-medium text-accent hover:underline">Semua</Link>
                </div>
                <ul v-if="recent.length" class="divide-y divide-border">
                    <li v-for="g in recent" :key="g.id">
                        <Link :href="route('app.developer.errors.show', g.id)" class="block px-5 py-3 hover:bg-surface/60">
                            <div class="flex items-center justify-between gap-2">
                                <p class="truncate font-mono text-sm font-semibold">{{ g.short }}</p>
                                <span class="shrink-0 text-xs text-fg-subtle tabular-nums" :title="`${g.occurrences}× sejak pertama tercatat`">{{ g.period_count ?? g.occurrences }}×</span>
                            </div>
                            <p class="mt-0.5 line-clamp-2 text-xs text-fg-muted">{{ g.message }}</p>
                            <p class="mt-1 text-[11px] text-fg-subtle">{{ g.area_label }} · {{ relative(g.last_seen_at) }}</p>
                        </Link>
                    </li>
                </ul>
                <EmptyState v-else icon="check-circle" title="Tidak ada error terbuka" class="py-8" />
            </section>

            <section class="admin-card p-5">
                <h2 class="font-semibold">Versi</h2>
                <dl class="mt-3 space-y-1.5 text-sm">
                    <div v-for="(value, label) in versions" :key="label" class="flex justify-between gap-3">
                        <dt class="text-fg-muted">{{ label }}</dt>
                        <dd class="font-mono text-xs tabular-nums">{{ value }}</dd>
                    </div>
                </dl>
            </section>
        </div>
    </div>
</template>
