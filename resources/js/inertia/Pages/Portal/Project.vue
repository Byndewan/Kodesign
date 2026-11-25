<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppIcon from '../../components/AppIcon.vue';
import AppModal from '../../components/AppModal.vue';
import FormField from '../../components/FormField.vue';
import StatusBadge from '../../components/StatusBadge.vue';
import ProgressBar from '../../components/ProgressBar.vue';
import EmptyState from '../../components/EmptyState.vue';
import RequestThread from '../../components/RequestThread.vue';
import FileList from '../../components/FileList.vue';
import ActivityTimeline from '../../components/ActivityTimeline.vue';
import { date, dateTime, relative } from '../../lib/format';
import { t } from '../../lib/i18n';
import { listen, reloadSoon } from '../../lib/realtime';
import { confirmDialog } from '../../lib/confirm';
import { acceptFrom, checkFiles } from '../../lib/files';

const props = defineProps({
    project: Object,
    milestones: Array,
    requests: Array,
    files: Array,
    updates: Array,
    activities: Array,
    options: Object,
    tab: String,
    openRequest: Number,
    review: Object,
    openReview: Boolean,
});

// ---------------------------------------------------------------- ulasan (setelah project selesai)
const reviewForm = useForm({
    rating: props.review?.rating ?? 0,
    body: props.review?.body ?? '',
    display_name: props.review?.display_name ?? '',
    display_role: props.review?.display_role ?? '',
    display_company: props.review?.display_company ?? '',
    // Ulasan pertama: izin tampil dicentang (klien bisa menghapus centangnya).
    allow_publish: props.review?.status === 'requested' ? true : (props.review?.allow_publish ?? true),
});
const hoverStar = ref(0);
const editingReview = ref(props.review?.status === 'requested');
const submitReview = () => reviewForm.post(route('portal.review.store', props.project.code), {
    preserveScroll: true,
    onSuccess: () => (editingReview.value = false),
});

const page = usePage();
const tabs = ['overview', 'milestones', 'requests', 'files', 'activity'];
const active = ref(tabs.includes(props.tab) ? props.tab : 'overview');

// Project dibatalkan: riwayat tetap terlihat, tapi tidak bisa mengirim permintaan/komentar/file/persetujuan.
const locked = computed(() => props.project.status?.value === 'cancelled');

// Tab di HP bisa digeser: beri bayangan di tepi kanan selama masih ada tab tersembunyi,
// dan geser tab aktif agar selalu terlihat.
const tabNav = ref(null);
const tabsMore = ref(false);
const measureTabs = () => {
    const nav = tabNav.value;
    tabsMore.value = !!nav && nav.scrollLeft + nav.clientWidth < nav.scrollWidth - 4;
};
watch(active, () => nextTick(() => {
    tabNav.value?.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest', inline: 'nearest', behavior: 'smooth' });
}));

watch(active, (value) => {
    const url = new URL(window.location.href);
    url.searchParams.set('tab', value);
    url.searchParams.delete('request');
    window.history.replaceState(window.history.state, '', url);
});

const awaiting = computed(() => props.milestones.filter((m) => m.status.value === 'review'));
const threadLabels = computed(() => ({
    comments: t('request.comments'),
    placeholder: t('request.comment_placeholder'),
    send: t('request.comment_send'),
    you: t('request.by_you'),
    team: t('request.by_team', { site: page.props.site.name }),
}));

// ---------------------------------------------------------------- aksi
const approving = ref(null);
const approve = async (milestone) => {
    const ok = await confirmDialog({
        title: t('project.approve_title'),
        message: t('project.approve_confirm', { title: milestone.title }),
        notes: [t('project.approve_note')],
        icon: 'check-circle',
        confirmText: t('project.approve_button'),
    });
    if (!ok) return;
    approving.value = milestone.id;
    router.post(route('portal.milestones.approve', milestone.id), {}, { preserveScroll: true, onFinish: () => (approving.value = null) });
};

const showRequestForm = ref(false);
const requestForm = useForm({ title: '', description: '', type: 'revision', priority: 'normal', files: [] });
const submitRequest = () => requestForm.post(route('portal.requests.store', props.project.code), {
    forceFormData: true,
    preserveScroll: true,
    onSuccess: () => {
        requestForm.reset();
        showRequestForm.value = false;
        active.value = 'requests';
    },
});

// ---------------------------------------------------------------- file: dicek di browser dulu
const uploadRules = computed(() => ({ maxMb: props.options.upload.max_mb, extensions: props.options.upload.extensions, maxCount: props.options.upload.max_count }));
const fileProblem = (problem) => (problem ? t(`files.${{ count: 'too_many', size: 'too_large', type: 'wrong_type' }[problem.code]}`, problem) : '');
const firstFileError = (errors) => errors.files || Object.entries(errors).find(([key]) => key.startsWith('files.'))?.[1] || '';

const requestFileError = ref('');
const pickRequestFiles = (event) => {
    const files = Array.from(event.target.files || []);
    const problem = checkFiles(files, uploadRules.value);
    requestFileError.value = fileProblem(problem);
    requestForm.files = problem ? [] : files;
    if (problem) event.target.value = '';
};

const uploadForm = useForm({ files: [] });
const fileInput = ref(null);
const uploadError = ref('');
const upload = (event) => {
    const files = Array.from(event.target.files || []);
    uploadError.value = fileProblem(checkFiles(files, uploadRules.value));
    if (uploadError.value) {
        event.target.value = '';
        return;
    }
    uploadForm.files = files;
    if (!uploadForm.files.length) return;
    uploadForm.post(route('portal.files.store', props.project.code), {
        forceFormData: true,
        preserveScroll: true,
        onFinish: () => {
            uploadForm.reset();
            if (fileInput.value) fileInput.value.value = '';
        },
    });
};

// ---------------------------------------------------------------- realtime
let stop = () => {};
onMounted(() => {
    if (props.openReview) requestAnimationFrame(() => document.getElementById('review')?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
    stop = listen(`client-project.${props.project.id}`, '.project.changed', () =>
        reloadSoon(['project', 'milestones', 'requests', 'files', 'updates', 'activities']),
    );
    if (props.openRequest) requestAnimationFrame(() => document.getElementById(`request-${props.openRequest}`)?.scrollIntoView({ block: 'center' }));
    measureTabs();
    window.addEventListener('resize', measureTabs);
});
onBeforeUnmount(() => {
    stop();
    window.removeEventListener('resize', measureTabs);
});
</script>

<template>
    <Head :title="project.title" />

    <Link :href="route('portal.dashboard')" class="inline-flex items-center gap-1.5 text-sm text-fg-muted hover:text-fg">
        <AppIcon name="arrow-left" class="size-4" /> {{ t('nav.dashboard') }}
    </Link>

    <!-- Header project -->
    <section class="admin-card mt-4 p-5 sm:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <p class="text-xs font-medium text-fg-subtle">{{ project.code }}<template v-if="project.service"> · {{ project.service }}</template></p>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight sm:text-3xl">{{ project.title }}</h1>
            </div>
            <StatusBadge :status="project.status" />
        </div>
        <ProgressBar :value="project.progress" size="h-2" class="mt-5" />

        <dl class="mt-5 grid grid-cols-2 gap-4 text-sm sm:grid-cols-4">
            <div><dt class="text-xs text-fg-subtle">{{ t('project.start') }}</dt><dd class="mt-0.5 font-medium">{{ date(project.start_date) }}</dd></div>
            <div><dt class="text-xs text-fg-subtle">{{ t('project.due') }}</dt><dd class="mt-0.5 font-medium">{{ date(project.due_date) }}</dd></div>
            <div v-if="project.finished_at"><dt class="text-xs text-fg-subtle">{{ t('project.finished') }}</dt><dd class="mt-0.5 font-medium">{{ date(project.finished_at) }}</dd></div>
        </dl>

        <div class="mt-5 flex flex-wrap gap-2">
            <a v-if="project.trello_url" :href="project.trello_url" target="_blank" rel="noopener" class="admin-btn admin-btn-secondary"><AppIcon name="kanban" class="size-4" /> {{ t('project.trello') }}</a>
            <a v-if="project.spreadsheet_url" :href="project.spreadsheet_url" target="_blank" rel="noopener" class="admin-btn admin-btn-secondary"><AppIcon name="table" class="size-4" /> {{ t('project.sheet') }}</a>
            <button v-if="!locked" type="button" class="admin-btn admin-btn-accent" @click="showRequestForm = true"><AppIcon name="plus" class="size-4" /> {{ t('request.new') }}</button>
        </div>
        <p v-if="locked" class="mt-5 flex items-start gap-2 rounded-lg border border-warning/40 bg-warning/10 p-3 text-sm"><AppIcon name="lock" class="mt-0.5 size-4 shrink-0 text-warning" /> {{ t('project.cancelled_locked') }}</p>
    </section>

    <!-- Ulasan -->
    <section v-if="review" id="review" class="mt-4 rounded-xl border p-5" :class="review.status === 'requested' ? 'border-accent/40 bg-accent-soft/40' : 'border-border bg-card'">
        <template v-if="editingReview">
            <h2 class="text-lg font-semibold">{{ t('review.title') }}</h2>
            <p class="mt-1 text-sm text-fg-muted">{{ t('review.intro') }}</p>
            <form class="mt-4 space-y-4" @submit.prevent="submitReview">
                <div>
                    <span class="admin-label">{{ t('review.rating') }}</span>
                    <div class="flex gap-1" role="radiogroup" :aria-label="t('review.rating')" @mouseleave="hoverStar = 0">
                        <button v-for="n in 5" :key="n" type="button" role="radio" :aria-checked="reviewForm.rating === n" :aria-label="t('review.stars', { count: n })"
                                class="text-3xl leading-none transition" :class="n <= (hoverStar || reviewForm.rating) ? 'text-warning' : 'text-fg-subtle/40'"
                                @mouseenter="hoverStar = n" @click="reviewForm.rating = n">★</button>
                    </div>
                    <p v-if="reviewForm.errors.rating" class="mt-1.5 text-[13px] text-danger">{{ reviewForm.errors.rating }}</p>
                </div>
                <FormField v-model="reviewForm.body" type="textarea" :rows="4" :label="t('review.body')" :placeholder="t('review.body_placeholder')" :error="reviewForm.errors.body" maxlength="2000" required />
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <FormField v-model="reviewForm.display_name" :label="t('review.display_name')" :error="reviewForm.errors.display_name" required />
                    <FormField v-model="reviewForm.display_role" :label="t('review.display_role')" />
                    <FormField v-model="reviewForm.display_company" :label="t('review.display_company')" />
                </div>
                <label class="flex items-center gap-2 text-sm"><input v-model="reviewForm.allow_publish" type="checkbox" class="size-4 accent-[var(--color-accent)]" /> {{ t('review.allow_publish') }}</label>
                <button type="submit" class="admin-btn admin-btn-accent" :disabled="reviewForm.processing || !reviewForm.rating">{{ review.status === 'requested' ? t('review.submit') : t('review.update') }}</button>
            </form>
        </template>
        <div v-else class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-xl leading-none text-warning" :aria-label="t('review.stars', { count: review.rating })">{{ '★'.repeat(review.rating || 0) }}<span class="text-fg-subtle/40">{{ '★'.repeat(5 - (review.rating || 0)) }}</span></p>
                <p class="mt-2 text-sm text-fg-muted">{{ review.status === 'published' ? t('review.published_note') : t('review.submitted_note') }}</p>
            </div>
            <button v-if="review.status !== 'published'" type="button" class="admin-btn admin-btn-ghost" @click="editingReview = true">{{ t('review.update') }}</button>
        </div>
    </section>

    <!-- Persetujuan -->
    <section v-if="awaiting.length && !locked" class="mt-4 space-y-2">
        <div v-for="m in awaiting" :key="m.id" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-info/30 bg-info/8 p-4">
            <p class="text-sm"><AppIcon name="flag" class="mr-1 inline size-4 text-info" /> <strong>{{ m.title }}</strong> — {{ t('milestone_status.review') }}</p>
            <button type="button" class="admin-btn admin-btn-accent" :disabled="approving === m.id" @click="approve(m)"><AppIcon name="check" class="size-4" /> {{ t('project.approve') }}</button>
        </div>
    </section>

    <!-- Tab -->
    <div class="relative mt-6">
        <nav ref="tabNav" class="scrollbar-none flex gap-1 overflow-x-auto border-b border-border" role="tablist" @scroll.passive="measureTabs">
            <button v-for="key in tabs" :key="key" type="button" role="tab" :aria-selected="active === key" @click="active = key"
                    class="-mb-px shrink-0 border-b-2 px-3 py-2.5 text-sm font-medium transition"
                    :class="active === key ? 'border-accent text-fg' : 'border-transparent text-fg-muted hover:text-fg'">
                {{ t(`project.tabs.${key}`) }}
                <span v-if="key === 'requests' && requests.length" class="ml-1 rounded-full bg-surface-2 px-1.5 text-[11px] tabular-nums">{{ requests.length }}</span>
            </button>
        </nav>
        <!-- Masih ada tab di kanan (layar sempit) → bayangan + panah sebagai petunjuk bisa digeser. -->
        <div v-if="tabsMore" class="pointer-events-none absolute inset-y-0 right-0 flex w-12 items-center justify-end bg-gradient-to-l from-bg via-bg/80 to-transparent" aria-hidden="true">
            <AppIcon name="chevron-right" class="size-4 text-fg-subtle" />
        </div>
    </div>

    <div class="mt-6">
        <!-- Ringkasan -->
        <div v-if="active === 'overview'" class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <section class="lg:col-span-2">
                <h2 class="mb-3 font-semibold">{{ t('project.updates') }}</h2>
                <div v-if="updates.length" class="space-y-3">
                    <article v-for="u in updates" :key="u.id" class="admin-card p-5">
                        <div class="flex items-center justify-between gap-3">
                            <h3 class="font-semibold">{{ u.title }}</h3>
                            <span class="shrink-0 text-xs text-fg-subtle" :title="dateTime(u.created_at)">{{ relative(u.created_at) }}</span>
                        </div>
                        <p v-if="u.body" class="mt-2 text-sm leading-relaxed whitespace-pre-wrap text-fg-muted">{{ u.body }}</p>
                        <p class="mt-3 text-xs text-fg-subtle">{{ u.author }} · {{ t('project.progress') }} {{ u.progress }}%</p>
                    </article>
                </div>
                <div v-else class="admin-card"><EmptyState icon="message" :title="t('dashboard.no_updates')" /></div>
            </section>
            <aside>
                <h2 class="mb-3 font-semibold">{{ t('project.milestones') }}</h2>
                <ol class="admin-card divide-y divide-border">
                    <li v-for="m in milestones" :key="m.id" class="flex items-center gap-3 px-4 py-3">
                        <span class="inline-flex size-6 shrink-0 items-center justify-center rounded-full" :class="m.status.value === 'approved' ? 'bg-success text-white' : 'bg-surface-2 text-fg-subtle'">
                            <AppIcon :name="m.status.value === 'approved' ? 'check' : 'clock'" class="size-3.5" />
                        </span>
                        <span class="min-w-0 flex-1 truncate text-sm">{{ m.title }}</span>
                        <StatusBadge :status="m.status" :dot="false" />
                    </li>
                    <li v-if="!milestones.length" class="p-5 text-center text-sm text-fg-muted">{{ t('project.no_milestones') }}</li>
                </ol>
                <p v-if="project.description" class="mt-4 text-sm leading-relaxed whitespace-pre-wrap text-fg-muted">{{ project.description }}</p>
            </aside>
        </div>

        <!-- Tahapan -->
        <div v-else-if="active === 'milestones'" class="space-y-3">
            <article v-for="(m, index) in milestones" :key="m.id" class="admin-card p-5">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-xs text-fg-subtle">{{ index + 1 }} / {{ milestones.length }}<template v-if="m.due_date"> · {{ t('project.due') }} {{ date(m.due_date) }}</template></p>
                        <h3 class="mt-0.5 font-semibold">{{ m.title }}</h3>
                        <p v-if="m.description" class="mt-1 text-sm text-fg-muted">{{ m.description }}</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <StatusBadge :status="m.status" />
                        <button v-if="m.status.value === 'review' && !locked" type="button" class="admin-btn admin-btn-accent h-8" :disabled="approving === m.id" @click="approve(m)">
                            <AppIcon name="check" class="size-4" /> {{ t('project.approve') }}
                        </button>
                    </div>
                </div>
                <ul v-if="m.tasks.length" class="mt-4 space-y-1.5 border-t border-border pt-4">
                    <li v-for="task in m.tasks" :key="task.id" class="flex items-center gap-2.5 text-sm">
                        <span class="inline-flex size-4 shrink-0 items-center justify-center rounded border" :class="task.status.value === 'done' ? 'border-success bg-success text-white' : 'border-border-strong'">
                            <AppIcon v-if="task.status.value === 'done'" name="check" class="size-3" stroke="3" />
                        </span>
                        <span :class="{ 'text-fg-muted line-through': task.status.value === 'done' }">{{ task.title }}</span>
                        <StatusBadge v-if="task.status.value !== 'done' && task.status.value !== 'todo'" :status="task.status" :dot="false" class="ml-auto" />
                    </li>
                </ul>
            </article>
            <div v-if="!milestones.length" class="admin-card"><EmptyState icon="flag" :title="t('project.no_milestones')" /></div>
        </div>

        <!-- Permintaan -->
        <div v-else-if="active === 'requests'" class="space-y-3">
            <div v-if="!locked" class="flex justify-end">
                <button type="button" class="admin-btn admin-btn-accent" @click="showRequestForm = true"><AppIcon name="plus" class="size-4" /> {{ t('request.new') }}</button>
            </div>
            <RequestThread v-for="r in requests" :key="r.id" :request="r" viewer="client" :open="openRequest === r.id"
                           :comment-url="locked ? null : route('portal.requests.comment', r.id)" :labels="threadLabels" />
            <div v-if="!requests.length" class="admin-card"><EmptyState icon="message" :title="t('request.title')" :text="t('request.empty')" /></div>
        </div>

        <!-- File -->
        <div v-else-if="active === 'files'" class="admin-card p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="font-semibold">{{ t('project.tabs.files') }}</h2>
                <label v-if="!locked" class="admin-btn admin-btn-secondary cursor-pointer" :class="{ 'pointer-events-none opacity-50': uploadForm.processing }">
                    <AppIcon name="upload" class="size-4" /> {{ uploadForm.processing ? '…' : t('project.upload') }}
                    <input ref="fileInput" type="file" multiple class="sr-only" :accept="acceptFrom(options.upload.extensions)" @change="upload" />
                </label>
            </div>
            <p v-if="!locked" class="mt-1 text-xs text-fg-subtle">{{ t('files.hint', { max: options.upload.max_mb }) }}</p>
            <p v-if="uploadError || firstFileError(uploadForm.errors)" class="mt-2 text-sm text-danger">{{ uploadError || firstFileError(uploadForm.errors) }}</p>
            <FileList v-if="files.length" :files="files" class="mt-3" />
            <EmptyState v-else icon="file" :title="t('project.no_files')" />
        </div>

        <!-- Riwayat -->
        <div v-else class="admin-card p-5 pl-7">
            <ActivityTimeline :activities="activities" :empty-text="t('project.no_activity')" />
        </div>
    </div>

    <!-- Form permintaan baru -->
    <AppModal :show="showRequestForm" :title="t('request.new')" width="max-w-xl" @close="showRequestForm = false">
        <form id="request-form" class="space-y-4" @submit.prevent="submitRequest">
            <FormField v-model="requestForm.title" :label="t('request.subject')" :placeholder="t('request.subject_placeholder')" :error="requestForm.errors.title" maxlength="200" required />
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <FormField v-model="requestForm.type" type="select" :label="t('request.type')" :options="options.types" />
                <FormField v-model="requestForm.priority" type="select" :label="t('request.priority')" :options="options.priorities" />
            </div>
            <FormField v-model="requestForm.description" type="textarea" :rows="5" :label="t('request.description')" :placeholder="t('request.description_placeholder')" :error="requestForm.errors.description" />
            <div>
                <span class="admin-label">{{ t('request.attachments') }}</span>
                <input type="file" multiple :accept="acceptFrom(options.upload.extensions)" class="block w-full text-sm text-fg-muted file:mr-3 file:rounded-lg file:border-0 file:bg-surface-2 file:px-3 file:py-2 file:text-sm file:font-medium" @change="pickRequestFiles" />
                <p class="mt-1 text-xs text-fg-subtle">{{ t('files.hint', { max: options.upload.max_mb }) }}</p>
                <p v-if="requestFileError || firstFileError(requestForm.errors)" class="mt-1 text-sm text-danger">{{ requestFileError || firstFileError(requestForm.errors) }}</p>
            </div>
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="showRequestForm = false">{{ t('dialog.cancel') }}</button>
            <button type="submit" form="request-form" class="admin-btn admin-btn-accent" :disabled="requestForm.processing"><AppIcon name="send" class="size-4" /> {{ t('request.submit') }}</button>
        </template>
    </AppModal>
</template>
