<script setup>
import { reactive } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import DeveloperNav from '../../../components/DeveloperNav.vue';
import EmptyState from '../../../components/EmptyState.vue';
import { bytes } from '../../../lib/format';

const props = defineProps({ log: Object, filters: Object, period: Object });

const form = reactive({ level: props.filters.level, search: props.filters.search });
const apply = () => router.get(route('app.developer.logs'), { level: form.level, search: form.search || undefined }, { preserveState: true, replace: true });

const levels = [
    { value: 'error', label: 'Error ke atas' },
    { value: 'warning', label: 'Warning ke atas' },
    { value: 'info', label: 'Info ke atas' },
    { value: 'debug', label: 'Semua' },
];
const levelTone = (level) => (['emergency', 'alert', 'critical', 'error'].includes(level) ? 'bg-danger/12 text-danger' : level === 'warning' ? 'bg-warning/15 text-warning' : 'bg-surface-2 text-fg-muted');
</script>

<template>
    <Head title="Log · Mode Developer" />
    <DeveloperNav title="Log aplikasi" :description="log.file ? `${log.files > 1 ? log.files + ' file harian' : log.file} · ${bytes(log.size)} · disimpan 30 hari, entri terbaru di atas` : 'Tidak ada file log di periode ini.'" :period="period" />

    <form class="mt-5 flex flex-wrap gap-2" @submit.prevent="apply">
        <select v-model="form.level" class="admin-input h-9 w-auto py-0 text-sm" @change="apply">
            <option v-for="l in levels" :key="l.value" :value="l.value">{{ l.label }}</option>
        </select>
        <input v-model="form.search" type="search" class="admin-input h-9 w-64" placeholder="Cari teks atau kode ERR-…" />
        <button type="submit" class="admin-btn admin-btn-secondary h-9"><AppIcon name="search" class="size-4" /> Cari</button>
    </form>

    <div v-if="log.entries.length" class="admin-card mt-4 divide-y divide-border">
        <details v-for="(entry, i) in log.entries" :key="i" class="group">
            <summary class="flex cursor-pointer items-start gap-3 px-5 py-3 hover:bg-surface/60">
                <span :class="['mt-0.5 shrink-0 rounded px-1.5 py-0.5 text-[10px] font-semibold uppercase', levelTone(entry.level)]">{{ entry.level }}</span>
                <div class="min-w-0 flex-1">
                    <p class="text-sm break-words">{{ entry.message }}</p>
                    <p class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-fg-subtle">
                        <span class="font-mono">{{ entry.time }}</span>
                        <Link v-if="entry.error_code" :href="route('app.developer.lookup', { code: entry.error_code })" class="font-mono font-semibold text-accent hover:underline" @click.stop>{{ entry.error_code }}</Link>
                    </p>
                </div>
            </summary>
            <pre v-if="entry.details" class="max-h-96 overflow-auto border-t border-border bg-surface/60 px-5 py-3 font-mono text-[11px] whitespace-pre">{{ entry.details }}</pre>
        </details>
    </div>
    <div v-else class="admin-card mt-4"><EmptyState icon="check-circle" title="Tidak ada entri" text="Tidak ada log yang cocok dengan filter dan periode ini." /></div>
</template>
