<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';
import { relative } from '../../../lib/format';

const props = defineProps({ messages: Object, filter: String, search: String });
const q = ref(props.search ?? '');
const f = ref(props.filter);
let timer;
const go = () => router.get(route('admin.messages.index'), { ...(f.value === 'unread' ? { filter: 'unread' } : {}), ...(q.value ? { q: q.value } : {}) }, { preserveState: true, replace: true });
watch(q, () => { clearTimeout(timer); timer = setTimeout(go, 300); });
watch(f, go);
</script>

<template>
    <Head title="Pesan masuk" />

    <h1 class="text-2xl font-semibold tracking-tight">Pesan masuk</h1>
    <p class="mt-1 text-sm text-fg-muted">Dari form kontak website. Setiap pesan otomatis jadi lead di pipeline.</p>

    <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:items-center">
        <div class="flex gap-1 rounded-lg bg-surface p-1 sm:w-fit">
            <button type="button" class="rounded-md px-3 py-1.5 text-sm font-medium" :class="f === 'all' ? 'bg-card shadow-sm' : 'text-fg-muted'" @click="f = 'all'">Semua</button>
            <button type="button" class="rounded-md px-3 py-1.5 text-sm font-medium" :class="f === 'unread' ? 'bg-card shadow-sm' : 'text-fg-muted'" @click="f = 'unread'">Belum dibaca</button>
        </div>
        <div class="relative w-full sm:ml-auto sm:w-72">
            <AppIcon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-fg-subtle" />
            <input v-model="q" type="search" placeholder="Cari nama, email, isi…" class="admin-input pl-9" />
        </div>
    </div>

    <div class="admin-card mt-4 overflow-hidden">
        <ul v-if="messages.data.length" class="divide-y divide-border">
            <li v-for="m in messages.data" :key="m.id">
                <Link :href="route('admin.messages.show', m.id)" class="flex items-start gap-3 px-4 py-3 transition hover:bg-surface/60">
                    <span class="mt-1.5 size-2 shrink-0 rounded-full" :class="m.read ? 'bg-transparent' : 'bg-accent'" />
                    <span class="min-w-0 flex-1">
                        <span class="flex items-center justify-between gap-3"><span class="truncate text-sm" :class="{ 'font-semibold': !m.read }">{{ m.name }} <span class="font-normal text-fg-subtle">{{ m.email }}</span></span><span class="shrink-0 text-xs text-fg-subtle">{{ relative(m.created_at) }}</span></span>
                        <span class="block truncate text-sm" :class="m.read ? 'text-fg-muted' : 'text-fg'">{{ m.subject || '(tanpa subjek)' }}</span>
                        <span class="block truncate text-xs text-fg-subtle">{{ m.excerpt }}</span>
                    </span>
                </Link>
            </li>
        </ul>
        <EmptyState v-else icon="inbox" title="Tidak ada pesan" />
    </div>
    <Pagination :paginator="messages" />
</template>
