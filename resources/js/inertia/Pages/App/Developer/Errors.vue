<script setup>
import { computed, reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import DeveloperNav from '../../../components/DeveloperNav.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import OutsidePeriodNotice from '../../../components/OutsidePeriodNotice.vue';
import { dateTime, relative } from '../../../lib/format';

const props = defineProps({ groups: Object, filters: Object, period: Object, statuses: Object, areas: Object, counts: Object, outsideOpen: Number });

const form = reactive({ area: props.filters.area ?? '', search: props.filters.search ?? '' });
const apply = (status = props.filters.status) => router.get(route('app.developer.errors.index'), { status, area: form.area || undefined, search: form.search || undefined }, { preserveState: true, replace: true });

const statusTone = { new: 'danger', investigating: 'warning', resolved: 'success', ignored: 'neutral' };
const tabs = computed(() => [
    { value: 'open', label: 'Terbuka', count: (props.counts.new ?? 0) + (props.counts.investigating ?? 0) },
    ...Object.entries(props.statuses).map(([value, label]) => ({ value, label, count: props.counts[value] ?? 0 })),
    { value: 'all', label: 'Semua' },
]);
</script>

<template>
    <Head title="Error · Mode Developer" />
    <DeveloperNav title="Error dari pengguna" description="Error yang sama dikelompokkan. Klik untuk melihat setiap kejadian beserta kode yang dilihat pengguna." :period="period" />

    <OutsidePeriodNotice v-if="['open', 'new', 'investigating'].includes(filters.status)" :count="outsideOpen" class="mt-4" />

    <div class="mt-5 flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <div class="flex flex-wrap gap-1.5">
            <button v-for="tab in tabs" :key="tab.value" type="button" :class="['admin-btn h-8 px-3 text-xs', filters.status === tab.value ? 'admin-btn-primary' : 'admin-btn-secondary']" @click="apply(tab.value)">
                {{ tab.label }}<span v-if="tab.count !== undefined" class="tabular-nums opacity-70">{{ tab.count }}</span>
            </button>
        </div>
        <form class="flex flex-wrap gap-2" @submit.prevent="apply()">
            <select v-model="form.area" class="admin-input h-9 w-auto py-0 text-sm" @change="apply()">
                <option value="">Semua area</option>
                <option v-for="(label, value) in areas" :key="value" :value="value">{{ label }}</option>
            </select>
            <input v-model="form.search" type="search" class="admin-input h-9 w-56" placeholder="Cari pesan, kelas, file…" />
        </form>
    </div>

    <div v-if="groups.data.length" class="admin-card mt-4 divide-y divide-border">
        <Link v-for="g in groups.data" :key="g.id" :href="route('app.developer.errors.show', g.id)" class="flex flex-col gap-2 px-5 py-4 hover:bg-surface/60 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="font-mono text-sm font-semibold">{{ g.short }}</p>
                    <StatusBadge :status="{ label: g.status_label, tone: statusTone[g.status] }" />
                    <span class="rounded bg-surface-2 px-1.5 py-0.5 text-[11px] text-fg-muted">{{ g.area_label }}</span>
                </div>
                <p class="mt-1 line-clamp-2 text-sm text-fg-muted">{{ g.message }}</p>
                <p v-if="g.location" class="mt-1 truncate font-mono text-[11px] text-fg-subtle">{{ g.location }}</p>
            </div>
            <div class="shrink-0 text-left text-xs text-fg-muted sm:text-right">
                <p class="font-semibold text-fg tabular-nums">{{ g.period_count ?? g.occurrences }}× <span class="font-normal text-fg-muted">di periode ini</span></p>
                <p v-if="g.period_count !== null && g.period_count !== g.occurrences" class="tabular-nums">{{ g.occurrences }}× total</p>
                <p :title="dateTime(g.last_seen_at)">terakhir {{ relative(g.last_seen_at) }}</p>
            </div>
        </Link>
    </div>
    <div v-else class="admin-card mt-4"><EmptyState icon="check-circle" title="Tidak ada error" text="Belum ada error yang cocok dengan filter dan periode ini." /></div>

    <Pagination :paginator="groups" class="mt-4" />
</template>
