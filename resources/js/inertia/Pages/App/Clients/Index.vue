<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';
import { initials, relative } from '../../../lib/format';

const props = defineProps({ clients: Object, search: String });

const q = ref(props.search ?? '');
let timer;
watch(q, (value) => {
    clearTimeout(timer);
    timer = setTimeout(() => router.get(route('app.clients.index'), value ? { q: value } : {}, { preserveState: true, replace: true }), 300);
});
</script>

<template>
    <Head title="Klien" />

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Klien</h1>
            <p class="mt-1 text-sm text-fg-muted">Klien dibuat otomatis saat lead di-Deal, atau saat membuat project baru.</p>
        </div>
        <div class="relative w-full sm:w-64">
            <AppIcon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-fg-subtle" />
            <input v-model="q" type="search" placeholder="Cari klien…" class="admin-input pl-9" />
        </div>
    </div>

    <div class="admin-card mt-6 overflow-x-auto">
        <table v-if="clients.data.length" class="admin-table w-full min-w-[640px]">
            <thead><tr><th>Klien</th><th>Project</th><th>Portal</th><th>Login terakhir</th></tr></thead>
            <tbody>
                <tr v-for="client in clients.data" :key="client.id" class="hover:bg-surface/50">
                    <td>
                        <Link :href="route('app.clients.show', client.id)" prefetch class="flex items-center gap-3">
                            <span class="inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-surface-2 text-xs font-semibold">{{ initials(client.name) }}</span>
                            <span class="min-w-0">
                                <span class="block truncate font-medium">{{ client.name }}</span>
                                <span class="block truncate text-xs text-fg-subtle">{{ client.company ? `${client.company} · ` : '' }}{{ client.email }}</span>
                            </span>
                        </Link>
                    </td>
                    <td class="tabular-nums text-fg-muted">{{ client.active_projects_count }} aktif / {{ client.projects_count }}</td>
                    <td>
                        <span v-if="client.activated" class="inline-flex items-center gap-1.5 text-xs font-medium text-success"><span class="size-1.5 rounded-full bg-success" />Aktif</span>
                        <span v-else class="inline-flex items-center gap-1.5 text-xs font-medium text-warning"><span class="size-1.5 rounded-full bg-warning" />Belum aktivasi</span>
                    </td>
                    <td class="text-fg-muted">{{ client.last_login_at ? relative(client.last_login_at) : '—' }}</td>
                </tr>
            </tbody>
        </table>
        <EmptyState v-else icon="building" title="Belum ada klien" text="Klien muncul setelah lead di-Deal di pipeline." />
    </div>
    <Pagination :paginator="clients" />
</template>
