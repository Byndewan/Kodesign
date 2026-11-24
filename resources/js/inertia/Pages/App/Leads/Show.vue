<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import FormField from '../../../components/FormField.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import ActivityTimeline from '../../../components/ActivityTimeline.vue';
import DealModal from '../../../components/DealModal.vue';
import { dateTime, money } from '../../../lib/format';
import { confirmDialog } from '../../../lib/confirm';

const props = defineProps({ lead: Object, activities: Array, stages: Array, sources: Array, users: Array, quotes: Array });

const fields = (lead) => ({
    name: lead.name,
    email: lead.email ?? '',
    phone: lead.phone ?? '',
    company: lead.company ?? '',
    service: lead.service ?? '',
    estimated_value: lead.estimated_value || null,
    source: lead.source.value,
    stage: lead.stage.value,
    owner_id: lead.owner_id,
    next_follow_up_at: lead.next_follow_up_at ?? '',
    lost_reason: lead.lost_reason ?? '',
    notes: lead.notes ?? '',
});

const form = useForm(fields(props.lead));
watch(() => props.lead, (lead) => { if (!form.isDirty) form.defaults(fields(lead)).reset(); });

const save = () => form.put(route('app.leads.update', props.lead.id), { preserveScroll: true, onSuccess: () => form.defaults() });
const showDeal = ref(false);
const destroy = async () => {
    const ok = await confirmDialog({ title: `Hapus lead "${props.lead.name}"?`, message: 'Lead ini dihapus permanen dari pipeline.', tone: 'danger', confirmText: 'Hapus lead' });
    if (ok) router.delete(route('app.leads.destroy', props.lead.id));
};

const stageOptions = props.stages.filter((s) => s.value !== 'won' || props.lead.stage.value === 'won');
</script>

<template>
    <Head :title="`Lead: ${lead.name}`" />

    <Link :href="route('app.leads.index')" class="inline-flex items-center gap-1.5 text-sm text-fg-muted hover:text-fg"><AppIcon name="arrow-left" class="size-4" /> Pipeline</Link>

    <div class="mt-4 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                <h1 class="text-2xl font-semibold tracking-tight">{{ lead.name }}</h1>
                <StatusBadge :status="lead.stage" />
                <StatusBadge :status="lead.source" :dot="false" />
            </div>
            <p class="mt-1 text-sm text-fg-muted">{{ [lead.company, lead.email, lead.phone].filter(Boolean).join(' · ') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a v-if="lead.chat_id" :href="route('admin.chat.index', { c: lead.chat_id })" class="admin-btn admin-btn-secondary"><AppIcon name="message" class="size-4" /> Buka chat</a>
            <a v-if="lead.email" :href="`mailto:${lead.email}`" class="admin-btn admin-btn-secondary"><AppIcon name="mail" class="size-4" /> Email</a>
            <Link v-if="!lead.project_code && $page.props.can?.finance" :href="route('app.quotes.create', { lead: lead.id })" class="admin-btn admin-btn-secondary"><AppIcon name="file-text" class="size-4" /> Penawaran</Link>
            <Link v-if="lead.project_code" :href="route('app.projects.show', lead.project_code)" class="admin-btn admin-btn-primary"><AppIcon name="folder" class="size-4" /> {{ lead.project_code }}</Link>
            <button v-else type="button" class="admin-btn admin-btn-accent" @click="showDeal = true"><AppIcon name="check" class="size-4" /> Deal</button>
        </div>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <form class="admin-card space-y-4 p-5 lg:col-span-2" @submit.prevent="save">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <FormField v-model="form.name" label="Nama" :error="form.errors.name" required />
                <FormField v-model="form.company" label="Perusahaan" :error="form.errors.company" />
                <FormField v-model="form.email" type="email" label="Email" :error="form.errors.email" />
                <FormField v-model="form.phone" label="Telepon / WA" :error="form.errors.phone" />
                <FormField v-model="form.service" label="Kebutuhan / layanan" :error="form.errors.service" />
                <FormField v-model="form.estimated_value" type="money" label="Estimasi nilai" :error="form.errors.estimated_value" hint=" " />
                <FormField v-model="form.stage" type="select" label="Tahap" :options="stageOptions" :error="form.errors.stage" />
                <FormField v-model="form.source" type="select" label="Sumber" :options="sources" />
                <FormField v-model="form.owner_id" type="select" label="PIC" :options="users.map((u) => ({ value: u.id, label: u.name }))" empty-option="— Belum ada —" />
                <FormField v-model="form.next_follow_up_at" type="date" label="Follow-up berikutnya" :error="form.errors.next_follow_up_at" />
                <FormField v-if="form.stage === 'lost'" v-model="form.lost_reason" label="Alasan batal" class="sm:col-span-2" :error="form.errors.lost_reason" />
                <FormField v-model="form.notes" type="textarea" :rows="5" label="Catatan" class="sm:col-span-2" :error="form.errors.notes" />
            </div>
            <div class="flex items-center justify-between gap-3 border-t border-border pt-4">
                <button type="button" class="admin-btn admin-btn-danger" @click="destroy"><AppIcon name="trash" class="size-4" /> Hapus</button>
                <div class="flex items-center gap-3">
                    <span v-if="form.isDirty" class="text-xs text-warning">Belum disimpan</span>
                    <button type="submit" class="admin-btn admin-btn-primary" :disabled="form.processing || !form.isDirty">Simpan</button>
                </div>
            </div>
        </form>

        <aside class="space-y-4">
            <section v-if="quotes.length" class="admin-card p-5">
                <h2 class="text-sm font-semibold">Penawaran</h2>
                <ul class="mt-3 space-y-2">
                    <li v-for="q in quotes" :key="q.id">
                        <Link :href="route('app.quotes.show', q.id)" class="flex items-center justify-between gap-2 rounded-lg border border-border p-3 text-sm hover:border-border-strong">
                            <span class="min-w-0"><span class="block font-medium tabular-nums">{{ q.number }}</span><span class="block truncate text-xs text-fg-muted">{{ money(q.total) }}</span></span>
                            <StatusBadge :status="q.status" />
                        </Link>
                    </li>
                </ul>
            </section>
            <section v-if="lead.contact_message" class="admin-card p-5">
                <h2 class="text-sm font-semibold">Pesan dari form kontak</h2>
                <p v-if="lead.contact_message.subject" class="mt-2 text-sm font-medium">{{ lead.contact_message.subject }}</p>
                <p class="mt-1 text-sm whitespace-pre-wrap text-fg-muted">{{ lead.contact_message.message }}</p>
            </section>
            <section class="admin-card p-5 pl-7">
                <h2 class="-ml-2 mb-4 text-sm font-semibold">Riwayat</h2>
                <ActivityTimeline :activities="activities" />
                <p class="mt-4 -ml-2 text-xs text-fg-subtle">Masuk: {{ dateTime(lead.created_at) }}</p>
            </section>
        </aside>
    </div>

    <DealModal :show="showDeal" :lead="lead" :users="users" @close="showDeal = false" />
</template>
