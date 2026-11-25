<script setup>
import { Head, router } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import DeveloperNav from '../../../components/DeveloperNav.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';
import { dateTime } from '../../../lib/format';
import { confirmDialog } from '../../../lib/confirm';

const props = defineProps({ jobs: Object, period: Object, totalAll: Number });
const visit = { preserveScroll: true };

const retry = (job) => router.post(route('app.developer.jobs.retry', job.uuid), {}, visit);
const retryAll = async () => {
    const ok = await confirmDialog({ title: 'Kirim ulang semua job gagal?', message: `Seluruh ${props.totalAll} job gagal (semua periode) dikirim lagi ke antrean (mis. email yang gagal terkirim). Pastikan penyebab gagalnya sudah diperbaiki.`, icon: 'refresh', confirmText: 'Kirim ulang semua' });
    if (ok) router.post(route('app.developer.jobs.retry-all'), {}, visit);
};
const destroy = async (job) => {
    const ok = await confirmDialog({ title: `Hapus job ${job.name}?`, message: 'Job tidak akan dijalankan lagi.', tone: 'danger', confirmText: 'Hapus' });
    if (ok) router.delete(route('app.developer.jobs.destroy', job.uuid), visit);
};
</script>

<template>
    <Head title="Job gagal · Mode Developer" />
    <DeveloperNav title="Job gagal" description="Proses latar belakang yang gagal (email, sinkron Google Sheets, dll.). Disimpan 90 hari." :period="period" />

    <p v-if="totalAll > jobs.total" class="mt-4 rounded-xl border border-border bg-surface px-4 py-3 text-sm text-fg-muted">
        Ada <strong class="text-fg tabular-nums">{{ totalAll - jobs.total }}</strong> job gagal lain di luar periode ini.
    </p>

    <div v-if="totalAll" class="mt-5 flex justify-end">
        <button type="button" class="admin-btn admin-btn-secondary" @click="retryAll"><AppIcon name="refresh" class="size-4" /> Kirim ulang semua</button>
    </div>

    <div v-if="jobs.data.length" class="admin-card mt-4 divide-y divide-border">
        <div v-for="job in jobs.data" :key="job.uuid" class="px-5 py-4">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                <div class="min-w-0">
                    <p class="font-mono text-sm font-semibold">{{ job.name }}</p>
                    <p class="mt-0.5 text-xs text-fg-muted">antrean {{ job.queue }} · gagal {{ dateTime(job.failed_at) }}<template v-if="job.attempts"> · {{ job.attempts }}× percobaan</template></p>
                    <p class="mt-1.5 text-sm break-words text-danger">{{ job.exception }}</p>
                </div>
                <div class="flex shrink-0 gap-2">
                    <button type="button" class="admin-btn admin-btn-secondary h-8 text-xs" @click="retry(job)"><AppIcon name="refresh" class="size-3.5" /> Kirim ulang</button>
                    <button type="button" class="admin-btn admin-btn-ghost h-8 text-xs text-danger" @click="destroy(job)"><AppIcon name="trash" class="size-3.5" /></button>
                </div>
            </div>
            <details class="mt-3 rounded-lg border border-border">
                <summary class="cursor-pointer px-3 py-2 text-xs font-medium">Detail</summary>
                <pre class="max-h-80 overflow-auto border-t border-border bg-surface/60 p-3 font-mono text-[11px] whitespace-pre">{{ job.trace }}</pre>
            </details>
        </div>
    </div>
    <div v-else class="admin-card mt-5"><EmptyState icon="check-circle" title="Tidak ada job gagal" :text="totalAll ? 'Tidak ada yang gagal di periode ini.' : 'Semua proses latar belakang berjalan normal.'" /></div>

    <Pagination :paginator="jobs" class="mt-4" />
</template>
