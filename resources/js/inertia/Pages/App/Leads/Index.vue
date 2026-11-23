<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import AppModal from '../../../components/AppModal.vue';
import FormField from '../../../components/FormField.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import DealModal from '../../../components/DealModal.vue';
import { date, daysUntil, initials, moneyShort } from '../../../lib/format';
import { listen, reloadSoon } from '../../../lib/realtime';

const props = defineProps({ leads: Array, stages: Array, sources: Array, users: Array, search: String });

// Salinan lokal → perpindahan kartu langsung terlihat (optimistic), server menyusul.
const local = ref([...props.leads]);
watch(() => props.leads, (value) => (local.value = [...value]));

const columns = computed(() => props.stages.map((stage) => {
    const items = local.value.filter((l) => l.stage.value === stage.value);
    return { ...stage, items, total: items.reduce((sum, l) => sum + (l.estimated_value || 0), 0) };
}));

// ---------------------------------------------------------------- drag & drop
const dragging = ref(null);
const overStage = ref(null);

const onDragStart = (lead, event) => {
    dragging.value = lead;
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', String(lead.id));
};

const onDrop = (stage, event) => {
    overStage.value = null;
    const lead = dragging.value;
    dragging.value = null;
    if (!lead) return;

    // Posisi jatuh: sebelum kartu yang berada di bawah kursor.
    const cards = Array.from(event.currentTarget.querySelectorAll('[data-lead]'));
    const before = cards.find((card) => event.clientY < card.getBoundingClientRect().top + card.offsetHeight / 2);
    moveTo(lead, stage.value, before ? Number(before.dataset.lead) : null);
};

function moveTo(lead, stageValue, beforeId = null) {
    if (stageValue === 'won' && !lead.project_code) {
        dealLead.value = lead;
        return;
    }

    const stage = props.stages.find((s) => s.value === stageValue);
    const rest = local.value.filter((l) => l.id !== lead.id);
    const moved = { ...lead, stage };
    const index = beforeId ? rest.findIndex((l) => l.id === beforeId) : -1;
    if (index >= 0) rest.splice(index, 0, moved);
    else rest.push(moved);
    local.value = rest;

    const ids = rest.filter((l) => l.stage.value === stageValue).map((l) => l.id);
    router.post(route('app.leads.move', lead.id), { stage: stageValue, ids }, {
        preserveScroll: true,
        preserveState: true,
        only: ['leads', 'counts', 'flash'],
        onError: () => (local.value = [...props.leads]),
    });
}

// ---------------------------------------------------------------- lead baru & deal
const showCreate = ref(false);
const form = useForm({ name: '', email: '', phone: '', company: '', service: '', estimated_value: null, source: 'manual', owner_id: null, notes: '', next_follow_up_at: '' });
const create = () => form.post(route('app.leads.store'), { onSuccess: () => { form.reset(); showCreate.value = false; } });

const dealLead = ref(null);

// ---------------------------------------------------------------- cari & realtime
const q = ref(props.search ?? '');
let searchTimer;
watch(q, (value) => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => router.get(route('app.leads.index'), value ? { q: value } : {}, { preserveState: true, replace: true, only: ['leads', 'search'] }), 300);
});

let stop = () => {};
onMounted(() => (stop = listen('admin', '.leads.changed', () => reloadSoon(['leads']))));
onBeforeUnmount(() => stop());
</script>

<template>
    <Head title="Pipeline" />

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Pipeline</h1>
            <p class="mt-1 text-sm text-fg-muted">Lead dari chat & form kontak masuk otomatis. Geser kartu untuk memindah tahap.</p>
        </div>
        <div class="flex gap-2">
            <div class="relative w-full sm:w-56">
                <AppIcon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-fg-subtle" />
                <input v-model="q" type="search" placeholder="Cari lead…" class="admin-input pl-9" />
            </div>
            <button type="button" class="admin-btn admin-btn-primary shrink-0" @click="showCreate = true"><AppIcon name="plus" class="size-4" /> Lead</button>
        </div>
    </div>

    <div class="scrollbar-none -mx-4 mt-6 flex snap-x gap-3 overflow-x-auto px-4 pb-4 sm:-mx-6 sm:px-6">
        <section
            v-for="column in columns"
            :key="column.value"
            class="flex w-72 shrink-0 snap-start flex-col rounded-xl border bg-bg/60 transition"
            :class="overStage === column.value ? 'border-accent bg-accent-soft' : 'border-border'"
            @dragover.prevent="overStage = column.value"
            @dragleave.self="overStage = null"
            @drop.prevent="onDrop(column, $event)"
        >
            <header class="flex items-center justify-between gap-2 px-3 pt-3 pb-2">
                <StatusBadge :status="column" />
                <span class="text-xs text-fg-subtle tabular-nums">{{ column.items.length }}<template v-if="column.total"> · Rp{{ moneyShort(column.total) }}</template></span>
            </header>
            <div class="flex min-h-24 flex-1 flex-col gap-2 p-2">
                <article
                    v-for="lead in column.items"
                    :key="lead.id"
                    :data-lead="lead.id"
                    draggable="true"
                    class="group cursor-grab rounded-lg border border-border bg-card p-3 shadow-xs transition hover:border-border-strong active:cursor-grabbing"
                    :class="{ 'opacity-40': dragging?.id === lead.id }"
                    @dragstart="onDragStart(lead, $event)"
                    @dragend="dragging = null; overStage = null"
                >
                    <Link :href="route('app.leads.show', lead.id)" prefetch class="block">
                        <div class="flex items-start justify-between gap-2">
                            <p class="min-w-0 truncate text-sm font-semibold">{{ lead.name }}</p>
                            <span v-if="lead.owner" class="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-surface-2 text-[10px] font-semibold" :title="lead.owner.name">{{ initials(lead.owner.name) }}</span>
                        </div>
                        <p v-if="lead.company || lead.service" class="mt-0.5 truncate text-xs text-fg-muted">{{ [lead.company, lead.service].filter(Boolean).join(' · ') }}</p>
                        <div class="mt-2.5 flex flex-wrap items-center gap-1.5">
                            <StatusBadge :status="lead.source" :dot="false" />
                            <span v-if="lead.estimated_value" class="text-xs font-medium tabular-nums">{{ moneyShort(lead.estimated_value) }}</span>
                            <span v-if="lead.next_follow_up_at" class="ml-auto inline-flex items-center gap-1 text-[11px]" :class="daysUntil(lead.next_follow_up_at) < 0 ? 'text-danger' : 'text-fg-subtle'">
                                <AppIcon name="calendar" class="size-3" /> {{ date(lead.next_follow_up_at, { day: 'numeric', month: 'short' }) }}
                            </span>
                        </div>
                        <p v-if="lead.project_code" class="mt-2 text-[11px] font-medium text-success">→ {{ lead.project_code }}</p>
                    </Link>

                    <div v-if="column.value !== 'won' && column.value !== 'lost'" class="mt-2.5 flex items-center gap-1.5 border-t border-border pt-2">
                        <select class="admin-input h-7 flex-1 py-0 text-xs" :value="lead.stage.value" aria-label="Pindah tahap" @change="moveTo(lead, $event.target.value)">
                            <option v-for="s in stages" :key="s.value" :value="s.value">{{ s.label }}</option>
                        </select>
                        <button type="button" class="admin-btn admin-btn-accent h-7 px-2 text-xs" @click="dealLead = lead">Deal</button>
                    </div>
                </article>
                <p v-if="!column.items.length" class="m-auto py-6 text-xs text-fg-subtle">Kosong</p>
            </div>
        </section>
    </div>

    <AppModal :show="showCreate" title="Lead baru" width="max-w-xl" @close="showCreate = false">
        <form id="lead-form" class="grid grid-cols-1 gap-4 sm:grid-cols-2" @submit.prevent="create">
            <FormField v-model="form.name" label="Nama" :error="form.errors.name" required />
            <FormField v-model="form.company" label="Perusahaan" :error="form.errors.company" />
            <FormField v-model="form.email" type="email" label="Email" :error="form.errors.email" />
            <FormField v-model="form.phone" label="Telepon / WA" :error="form.errors.phone" />
            <FormField v-model="form.service" label="Kebutuhan / layanan" :error="form.errors.service" />
            <FormField v-model="form.estimated_value" type="money" label="Estimasi nilai" :error="form.errors.estimated_value" />
            <FormField v-model="form.source" type="select" label="Sumber" :options="sources" />
            <FormField v-model="form.owner_id" type="select" label="PIC" :options="users.map((u) => ({ value: u.id, label: u.name }))" empty-option="— Belum ada —" />
            <FormField v-model="form.next_follow_up_at" type="date" label="Follow-up berikutnya" :error="form.errors.next_follow_up_at" />
            <FormField v-model="form.notes" type="textarea" label="Catatan" class="sm:col-span-2" :error="form.errors.notes" />
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="showCreate = false">Batal</button>
            <button type="submit" form="lead-form" class="admin-btn admin-btn-primary" :disabled="form.processing">Simpan lead</button>
        </template>
    </AppModal>

    <DealModal :show="!!dealLead" :lead="dealLead" :users="users" @close="dealLead = null" />
</template>
