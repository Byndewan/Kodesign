<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { confirmDialog } from '../../../lib/confirm';
import AppIcon from '../../../components/AppIcon.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';
import { dateTime } from '../../../lib/format';
import { listen, reloadSoon } from '../../../lib/realtime';

const props = defineProps({ reviews: Object, status: String, stats: Object });

const badges = {
    requested: { label: 'Menunggu klien', tone: 'neutral' },
    submitted: { label: 'Masuk', tone: 'info' },
    published: { label: 'Tampil di website', tone: 'success' },
    hidden: { label: 'Disembunyikan', tone: 'warning' },
};
const filter = ref(props.status);
watch(filter, (status) => router.get(route('app.reviews.index'), { status }, { preserveState: true, replace: true }));
const visit = { preserveScroll: true };
const publish = async (r) => {
    const ok = await confirmDialog({ title: 'Tampilkan ulasan ini di website?', message: 'Ulasan langsung tampil sebagai testimoni di situs publik. Bisa disembunyikan lagi kapan saja.', icon: 'globe', confirmText: 'Tampilkan' });
    if (ok) router.post(route('app.reviews.publish', r.id), {}, visit);
};
const hide = (r) => router.post(route('app.reviews.hide', r.id), {}, visit);

let stop = () => {};
onMounted(() => (stop = listen('admin', '.project.changed', (e) => e.what === 'review' && reloadSoon(['reviews', 'stats']))));
onBeforeUnmount(() => stop());
</script>

<template>
    <Head title="Ulasan klien" />

    <h1 class="text-2xl font-semibold tracking-tight">Ulasan klien</h1>
    <p class="mt-1 text-sm text-fg-muted">Diminta otomatis saat project selesai. Ulasan yang diizinkan klien bisa langsung tampil di website sebagai testimoni.</p>

    <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="admin-card p-4"><p class="text-xs text-fg-muted">Rata-rata</p><p class="mt-1 text-xl font-semibold"><span class="text-warning">★</span> {{ stats.average || '—' }}</p><p class="text-xs text-fg-subtle">{{ stats.count }} ulasan</p></div>
        <div class="admin-card p-4"><p class="text-xs text-fg-muted">Menunggu klien</p><p class="mt-1 text-xl font-semibold tabular-nums">{{ stats.waiting }}</p></div>
        <div class="admin-card p-4"><p class="text-xs text-fg-muted">Tampil di website</p><p class="mt-1 text-xl font-semibold tabular-nums">{{ stats.published }}</p></div>
    </div>

    <div class="mt-6 flex gap-1 overflow-x-auto rounded-lg bg-surface p-1 sm:w-fit">
        <button v-for="f in [{ v: 'all', l: 'Semua' }, { v: 'submitted', l: 'Masuk' }, { v: 'requested', l: 'Menunggu' }, { v: 'published', l: 'Tampil' }, { v: 'hidden', l: 'Disembunyikan' }]" :key="f.v" type="button"
                class="shrink-0 rounded-md px-3 py-1.5 text-sm font-medium transition" :class="filter === f.v ? 'bg-card text-fg shadow-sm' : 'text-fg-muted hover:text-fg'" @click="filter = f.v">{{ f.l }}</button>
    </div>

    <div class="mt-4 space-y-3">
        <article v-for="r in reviews.data" :key="r.id" class="admin-card p-5">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span v-if="r.rating" class="text-lg leading-none text-warning" :aria-label="`${r.rating} dari 5`">{{ '★'.repeat(r.rating) }}<span class="text-fg-subtle/40">{{ '★'.repeat(5 - r.rating) }}</span></span>
                        <StatusBadge :status="badges[r.status]" />
                        <span v-if="r.rating && !r.allow_publish" class="text-[11px] text-fg-subtle">tidak untuk dipublikasikan</span>
                    </div>
                    <Link :href="route('app.projects.show', r.project.code)" class="mt-1 block text-sm text-fg-muted hover:underline">{{ r.project.code }} — {{ r.project.title }} · {{ r.client }}</Link>
                </div>
                <div class="flex shrink-0 gap-2">
                    <button v-if="r.allow_publish && ['submitted', 'hidden'].includes(r.status)" type="button" class="admin-btn admin-btn-accent h-8 text-xs" @click="publish(r)"><AppIcon name="globe" class="size-4" /> Tampilkan di website</button>
                    <button v-if="r.status === 'published'" type="button" class="admin-btn admin-btn-ghost h-8 text-xs" @click="hide(r)">Sembunyikan</button>
                </div>
            </div>
            <blockquote v-if="r.body" class="mt-3 border-l-2 border-border pl-3 text-sm whitespace-pre-line">{{ r.body }}</blockquote>
            <p v-if="r.body" class="mt-2 text-xs text-fg-muted">— {{ [r.display_name, r.display_role, r.display_company].filter(Boolean).join(', ') }}</p>
            <p class="mt-2 text-[11px] text-fg-subtle">
                <template v-if="r.submitted_at">Dikirim {{ dateTime(r.submitted_at) }}</template>
                <template v-else>Diminta {{ dateTime(r.requested_at) }}<template v-if="r.reminded_at"> · diingatkan {{ dateTime(r.reminded_at) }}</template></template>
            </p>
        </article>
        <div v-if="!reviews.data.length" class="admin-card"><EmptyState icon="star" title="Belum ada ulasan" text="Ubah status project menjadi “Selesai” — klien otomatis diminta memberi ulasan." /></div>
    </div>
    <Pagination :paginator="reviews" />
</template>
