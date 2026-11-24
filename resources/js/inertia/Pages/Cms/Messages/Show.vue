<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { confirmDialog } from '../../../lib/confirm';
import AppIcon from '../../../components/AppIcon.vue';
import { dateTime } from '../../../lib/format';

const props = defineProps({ message: Object, lead: Object });
const toggle = () => router.patch(route('admin.messages.toggle', props.message.id), {}, { preserveScroll: true });
const destroy = async () => {
    const ok = await confirmDialog({ title: 'Hapus pesan ini?', message: 'Pesan dihapus permanen.', tone: 'danger', confirmText: 'Hapus pesan' });
    if (ok) router.delete(route('admin.messages.destroy', props.message.id));
};
</script>

<template>
    <Head :title="message.subject || 'Pesan'" />

    <Link :href="route('admin.messages.index')" class="inline-flex items-center gap-1.5 text-sm text-fg-muted hover:text-fg"><AppIcon name="arrow-left" class="size-4" /> Pesan masuk</Link>

    <article class="admin-card mt-4 max-w-3xl p-5 sm:p-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <h1 class="text-xl font-semibold">{{ message.subject || '(tanpa subjek)' }}</h1>
                <p class="mt-1 text-sm">{{ message.name }} · <a :href="`mailto:${message.email}`" class="text-accent hover:underline">{{ message.email }}</a><template v-if="message.phone"> · {{ message.phone }}</template></p>
                <p class="text-xs text-fg-subtle">{{ dateTime(message.created_at) }}</p>
            </div>
            <div class="flex shrink-0 gap-2">
                <a :href="`mailto:${message.email}?subject=${encodeURIComponent('Re: ' + (message.subject || ''))}`" class="admin-btn admin-btn-primary"><AppIcon name="mail" class="size-4" /> Balas</a>
                <button type="button" class="admin-btn admin-btn-ghost" @click="toggle">{{ message.read ? 'Tandai belum dibaca' : 'Tandai dibaca' }}</button>
                <button type="button" class="admin-icon-btn size-9 text-danger" aria-label="Hapus" @click="destroy"><AppIcon name="trash" class="size-4" /></button>
            </div>
        </div>
        <p class="mt-6 text-sm leading-relaxed whitespace-pre-line">{{ message.message }}</p>
        <Link v-if="lead" :href="route('app.leads.show', lead.id)" class="mt-6 inline-flex items-center gap-2 rounded-lg bg-surface px-3 py-2 text-sm hover:bg-surface-2">
            <AppIcon name="kanban" class="size-4" /> Lead di pipeline · {{ lead.stage }}
        </Link>
    </article>
</template>
