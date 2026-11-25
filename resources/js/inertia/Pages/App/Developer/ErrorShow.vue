<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import DeveloperNav from '../../../components/DeveloperNav.vue';
import FormField from '../../../components/FormField.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import { date, dateTime, relative } from '../../../lib/format';

const props = defineProps({ group: Object, reports: Array, report: Object, statuses: Object, period: Object, periodTotal: Number });

// Kejadian di periode terpilih, dikelompokkan per hari.
const reportDays = computed(() => {
    const days = [];
    for (const r of props.reports) {
        const key = new Date(r.created_at).toLocaleDateString('sv-SE');
        if (days.at(-1)?.key !== key) days.push({ key, items: [] });
        days.at(-1).items.push(r);
    }
    return days;
});
const time = (value) => new Date(value).toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });

const statusTone = { new: 'danger', investigating: 'warning', resolved: 'success', ignored: 'neutral' };
const statusOptions = Object.entries(props.statuses).map(([value, label]) => ({ value, label }));
const form = useForm({ status: props.group.status, note: props.group.note ?? '' });
const save = () => form.put(route('app.developer.errors.update', props.group.id), { preserveScroll: true });

const pretty = (value) => (value ? JSON.stringify(value, null, 2) : '—');

const copied = ref('');
const copy = async (text, key) => {
    await navigator.clipboard?.writeText(text);
    copied.value = key;
    setTimeout(() => (copied.value = ''), 1500);
};
// Ringkasan siap tempel untuk catatan/issue tracker.
const summary = () => [
    `${props.report?.code ?? ''} — ${props.group.exception}`,
    props.group.message,
    props.group.location,
    props.report ? `${props.report.method ?? ''} ${props.report.url ?? ''}` : '',
    props.report ? `Oleh: ${props.report.actor} · ${dateTime(props.report.created_at)}` : '',
].filter(Boolean).join('\n');
</script>

<template>
    <Head :title="`${group.short} · Mode Developer`" />
    <DeveloperNav title="Detail error" :period="period" />

    <Link :href="route('app.developer.errors.index')" class="mt-5 inline-flex items-center gap-1.5 text-sm text-fg-muted hover:text-fg"><AppIcon name="arrow-left" class="size-4" /> Semua error</Link>

    <div class="mt-3 grid grid-cols-1 gap-6 xl:grid-cols-3">
        <div class="min-w-0 space-y-6 xl:col-span-2">
            <section class="admin-card p-5">
                <div class="flex flex-wrap items-center gap-2">
                    <StatusBadge :status="{ label: group.status_label, tone: statusTone[group.status] }" />
                    <span class="rounded bg-surface-2 px-1.5 py-0.5 text-[11px] text-fg-muted">{{ group.area_label }}</span>
                </div>
                <h2 class="mt-2 font-mono text-lg font-semibold break-all">{{ group.exception }}</h2>
                <p class="mt-2 text-sm whitespace-pre-wrap break-words">{{ group.message }}</p>
                <p v-if="group.location" class="mt-2 font-mono text-xs break-all text-fg-muted">{{ group.location }}</p>

                <dl class="mt-5 grid grid-cols-2 gap-4 border-t border-border pt-4 text-sm sm:grid-cols-4">
                    <div><dt class="text-xs text-fg-subtle">Terjadi</dt><dd class="font-semibold tabular-nums">{{ periodTotal }}× <span class="text-xs font-normal text-fg-muted">periode ini</span></dd><dd class="text-xs text-fg-subtle tabular-nums">{{ group.occurrences }}× total</dd></div>
                    <div><dt class="text-xs text-fg-subtle">Klien terdampak</dt><dd :class="['font-semibold tabular-nums', group.affected_clients ? 'text-danger' : '']">{{ group.affected_clients }}</dd></div>
                    <div><dt class="text-xs text-fg-subtle">Pertama</dt><dd class="font-medium" :title="dateTime(group.first_seen_at)">{{ relative(group.first_seen_at) }}</dd></div>
                    <div><dt class="text-xs text-fg-subtle">Terakhir</dt><dd class="font-medium" :title="dateTime(group.last_seen_at)">{{ relative(group.last_seen_at) }}</dd></div>
                </dl>
            </section>

            <section v-if="report" class="admin-card p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-xs text-fg-subtle">Kejadian</p>
                        <p class="font-mono text-lg font-semibold tracking-wider">{{ report.code }}</p>
                    </div>
                    <button type="button" class="admin-btn admin-btn-secondary h-8 text-xs" @click="copy(summary(), 'summary')">
                        <AppIcon :name="copied === 'summary' ? 'check' : 'copy'" class="size-3.5" /> {{ copied === 'summary' ? 'Tersalin' : 'Salin ringkasan' }}
                    </button>
                </div>

                <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs text-fg-subtle">Waktu</dt><dd>{{ dateTime(report.created_at) }}</dd></div>
                    <div><dt class="text-xs text-fg-subtle">Area</dt><dd>{{ report.area }}</dd></div>
                    <div><dt class="text-xs text-fg-subtle">Pengguna</dt><dd>{{ report.actor }}</dd></div>
                    <div><dt class="text-xs text-fg-subtle">IP</dt><dd class="font-mono text-xs">{{ report.ip ?? '—' }}</dd></div>
                    <div class="sm:col-span-2"><dt class="text-xs text-fg-subtle">Request</dt><dd class="font-mono text-xs break-all">{{ report.method }} {{ report.url ?? '—' }}<span v-if="report.route" class="text-fg-subtle"> ({{ report.route }})</span></dd></div>
                    <div class="sm:col-span-2"><dt class="text-xs text-fg-subtle">Browser</dt><dd class="text-xs break-words text-fg-muted">{{ report.user_agent ?? '—' }}</dd></div>
                </dl>

                <details class="mt-5 rounded-lg border border-border" open>
                    <summary class="cursor-pointer px-4 py-2.5 text-sm font-medium">Jejak (stack trace)</summary>
                    <pre class="max-h-[28rem] overflow-auto border-t border-border bg-surface/60 p-4 font-mono text-[11px] leading-relaxed whitespace-pre">{{ report.trace ?? 'Tidak disimpan (kejadian beruntun dalam waktu singkat).' }}</pre>
                </details>
                <details class="mt-3 rounded-lg border border-border">
                    <summary class="cursor-pointer px-4 py-2.5 text-sm font-medium">Data yang dikirim (password & token disensor)</summary>
                    <pre class="max-h-80 overflow-auto border-t border-border bg-surface/60 p-4 font-mono text-[11px] whitespace-pre-wrap">{{ pretty(report.input) }}</pre>
                </details>
                <details class="mt-3 rounded-lg border border-border">
                    <summary class="cursor-pointer px-4 py-2.5 text-sm font-medium">Konteks</summary>
                    <pre class="max-h-80 overflow-auto border-t border-border bg-surface/60 p-4 font-mono text-[11px] whitespace-pre-wrap">{{ pretty(report.context) }}</pre>
                </details>
            </section>
        </div>

        <aside class="space-y-6">
            <section class="admin-card p-5">
                <h2 class="font-semibold">Penanganan</h2>
                <form class="mt-4 space-y-3" @submit.prevent="save">
                    <FormField v-model="form.status" type="select" label="Status" :options="statusOptions" />
                    <FormField v-model="form.note" type="textarea" :rows="4" label="Catatan" placeholder="Penyebab, perbaikan, commit…" :error="form.errors.note" />
                    <button type="submit" class="admin-btn admin-btn-primary w-full" :disabled="form.processing">Simpan</button>
                    <p v-if="group.resolver" class="text-xs text-fg-muted">Ditandai selesai oleh {{ group.resolver }} · {{ dateTime(group.resolved_at) }}</p>
                    <p class="text-xs text-fg-subtle">Error yang ditandai Selesai lalu muncul lagi otomatis kembali ke status Baru.</p>
                </form>
            </section>

            <section class="admin-card">
                <div class="border-b border-border px-5 py-4">
                    <h2 class="font-semibold">Kejadian</h2>
                    <p class="text-xs text-fg-subtle">{{ period.label }} · {{ periodTotal }}×<template v-if="periodTotal > reports.length"> (200 terbaru ditampilkan)</template></p>
                </div>
                <div v-if="reportDays.length" class="max-h-[32rem] overflow-y-auto">
                    <div v-for="day in reportDays" :key="day.key">
                        <p class="sticky top-0 z-[1] flex justify-between border-b border-border bg-surface px-5 py-1.5 text-xs font-medium text-fg-muted">
                            <span>{{ date(day.key, { weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' }) }}</span>
                            <span class="tabular-nums">{{ day.items.length }}×</span>
                        </p>
                        <ul class="divide-y divide-border">
                            <li v-for="r in day.items" :key="r.id">
                                <Link :href="route('app.developer.errors.show', { group: group.id, report: r.id })" preserve-scroll :class="['block px-5 py-2.5 hover:bg-surface/60', report?.id === r.id ? 'bg-accent/10' : '']">
                                    <div class="flex items-baseline justify-between gap-2">
                                        <p class="font-mono text-sm font-semibold">{{ r.code }}</p>
                                        <p class="text-xs text-fg-muted tabular-nums">{{ time(r.created_at) }}</p>
                                    </div>
                                    <p v-if="r.actor" class="truncate text-xs text-fg-subtle">{{ r.actor }}</p>
                                </Link>
                            </li>
                        </ul>
                    </div>
                </div>
                <p v-else class="px-5 py-6 text-sm text-fg-muted">Tidak ada kejadian di periode ini.</p>
            </section>
        </aside>
    </div>
</template>
