<script setup>
// "Deal": ubah lead menjadi klien + project, lalu kirim undangan portal ke email klien.
import { watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppModal from './AppModal.vue';
import AppIcon from './AppIcon.vue';
import FormField from './FormField.vue';

const props = defineProps({
    show: Boolean,
    lead: { type: Object, default: null },
    users: { type: Array, default: () => [] },
});
const emit = defineEmits(['close']);

const form = useForm({
    client: { name: '', email: '', company: '', phone: '', locale: 'id' },
    project: { title: '', service: '', description: '', contract_value: null, start_date: '', due_date: '', trello_url: '', manager_id: null },
    template: true,
});

watch(
    () => [props.show, props.lead?.id],
    () => {
        if (!props.show || !props.lead) return;
        const lead = props.lead;
        form.clearErrors();
        form.client = { name: lead.name ?? '', email: lead.email ?? '', company: lead.company ?? '', phone: lead.phone ?? '', locale: 'id' };
        form.project = {
            title: lead.service ? `${lead.service} — ${lead.company || lead.name}` : `Project ${lead.company || lead.name}`,
            service: lead.service ?? '',
            description: lead.notes ?? '',
            contract_value: lead.accepted_quote_value || lead.estimated_value || null,
            start_date: new Date().toISOString().slice(0, 10),
            due_date: '',
            trello_url: '',
            manager_id: lead.owner_id ?? null,
        };
        form.template = true;
    },
    { immediate: true },
);

const submit = () => form.post(route('app.leads.convert', props.lead.id), { onSuccess: () => emit('close') });
const error = (key) => form.errors[key];
</script>

<template>
    <AppModal :show="show" title="Deal 🎉 — buat klien & project" description="Klien akan menerima email undangan untuk mengakses portal project-nya." width="max-w-2xl" @close="emit('close')">
        <form id="deal-form" class="space-y-6" @submit.prevent="submit">
            <fieldset>
                <legend class="mb-3 text-xs font-semibold tracking-wide text-fg-subtle uppercase">Klien</legend>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <FormField v-model="form.client.name" label="Nama" :error="error('client.name')" required />
                    <FormField v-model="form.client.email" label="Email (untuk login portal)" type="email" :error="error('client.email')" required />
                    <FormField v-model="form.client.company" label="Perusahaan" :error="error('client.company')" />
                    <FormField v-model="form.client.phone" label="Telepon" :error="error('client.phone')" />
                    <FormField v-model="form.client.locale" type="select" label="Bahasa portal & email" :options="[{ value: 'id', label: 'Bahasa Indonesia' }, { value: 'en', label: 'English' }]" />
                </div>
            </fieldset>

            <fieldset>
                <legend class="mb-3 text-xs font-semibold tracking-wide text-fg-subtle uppercase">Project</legend>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <FormField v-model="form.project.title" label="Judul project" :error="error('project.title')" class="sm:col-span-2" required />
                    <FormField v-model="form.project.service" label="Layanan" placeholder="Website, Mobile App, Branding…" :error="error('project.service')" />
                    <FormField v-model="form.project.contract_value" type="money" label="Nilai kontrak" :error="error('project.contract_value')" />
                    <FormField v-model="form.project.start_date" type="date" label="Mulai" :error="error('project.start_date')" />
                    <FormField v-model="form.project.due_date" type="date" label="Target selesai" :error="error('project.due_date')" />
                    <FormField v-model="form.project.manager_id" type="select" label="Penanggung jawab (PM)" :options="users.map((u) => ({ value: u.id, label: u.name }))" empty-option="— Belum ditentukan —" />
                    <FormField v-model="form.project.trello_url" label="Link Trello (opsional)" placeholder="https://trello.com/b/…" :error="error('project.trello_url')" />
                    <FormField v-model="form.project.description" type="textarea" label="Deskripsi / scope" :rows="3" :error="error('project.description')" class="sm:col-span-2" />
                </div>
                <label class="mt-4 flex items-start gap-3 rounded-lg border border-border p-3 text-sm">
                    <input v-model="form.template" type="checkbox" class="mt-0.5 size-4 accent-[var(--color-accent)]" />
                    <span>
                        <span class="font-medium">Pakai tahapan standar</span>
                        <span class="block text-xs text-fg-muted">Discovery → Desain → Development → Testing → Launch (bisa diubah nanti).</span>
                    </span>
                </label>
            </fieldset>
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="emit('close')">Batal</button>
            <button type="submit" form="deal-form" class="admin-btn admin-btn-accent" :disabled="form.processing">
                <AppIcon name="check" class="size-4" /> Deal & kirim undangan
            </button>
        </template>
    </AppModal>
</template>
