<script setup>
import { Head, Link } from '@inertiajs/vue3';
import AppIcon from '../../components/AppIcon.vue';
import { relative } from '../../lib/format';

defineProps({
    projectStats: Array, projectTotal: Number, testimonialCount: Number, founderCount: Number, pageCount: Number,
    unreadCount: Number, unreadChatCount: Number, recentMessages: Array, recentProjects: Array, home: Object,
});
</script>

<template>
    <Head title="Website" />

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Website</h1>
            <p class="mt-1 text-sm text-fg-muted">Kelola isi website: halaman & section, portfolio, testimoni, founder, dan pengaturan situs.</p>
        </div>
        <a :href="route('home')" target="_blank" class="admin-btn admin-btn-ghost"><AppIcon name="external" class="size-4" /> Lihat website</a>
    </div>

    <div v-if="home && !home.published" class="mt-5 rounded-xl border border-warning/50 bg-warning/5 p-4 text-sm">
        Halaman Home masih <strong>Draft</strong> — pengunjung melihat halaman "Segera hadir".
        <Link :href="route('admin.pages.edit', home.id)" class="font-medium text-accent hover:underline">Buka Home →</Link>
    </div>

    <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <Link :href="route('admin.pages.index')" class="admin-card p-4 transition hover:border-border-strong"><AppIcon name="layout" class="size-5 text-fg-muted" /><p class="mt-2 text-2xl font-semibold tabular-nums">{{ pageCount }}</p><p class="text-xs text-fg-muted">Halaman</p></Link>
        <Link :href="route('admin.projects.index')" class="admin-card p-4 transition hover:border-border-strong"><AppIcon name="folder" class="size-5 text-fg-muted" /><p class="mt-2 text-2xl font-semibold tabular-nums">{{ projectTotal }}</p><p class="text-xs text-fg-muted">Project portfolio</p></Link>
        <Link :href="route('admin.testimonials.index')" class="admin-card p-4 transition hover:border-border-strong"><AppIcon name="quote" class="size-5 text-fg-muted" /><p class="mt-2 text-2xl font-semibold tabular-nums">{{ testimonialCount }}</p><p class="text-xs text-fg-muted">Testimoni</p></Link>
        <Link :href="route('admin.founders.index')" class="admin-card p-4 transition hover:border-border-strong"><AppIcon name="users" class="size-5 text-fg-muted" /><p class="mt-2 text-2xl font-semibold tabular-nums">{{ founderCount }}</p><p class="text-xs text-fg-muted">Founder</p></Link>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="admin-card p-5">
            <h2 class="font-semibold">Portfolio per status</h2>
            <ul class="mt-3 space-y-2 text-sm">
                <li v-for="s in projectStats" :key="s.value">
                    <Link :href="route('admin.projects.index', { status: s.value })" class="flex justify-between rounded-lg px-2 py-1.5 hover:bg-surface"><span>{{ s.label }}</span><span class="font-medium tabular-nums">{{ s.count }}</span></Link>
                </li>
            </ul>
        </section>
        <section class="admin-card p-5">
            <div class="flex items-center justify-between"><h2 class="font-semibold">Pesan terbaru</h2><Link :href="route('admin.messages.index')" class="text-sm text-accent">Semua →</Link></div>
            <ul class="mt-3 divide-y divide-border text-sm">
                <li v-for="m in recentMessages" :key="m.id">
                    <Link :href="route('admin.messages.show', m.id)" class="flex items-center gap-2 py-2">
                        <span v-if="!m.read" class="size-2 shrink-0 rounded-full bg-accent" />
                        <span class="min-w-0 flex-1 truncate" :class="{ 'font-medium': !m.read }">{{ m.name }} — {{ m.subject || 'tanpa subjek' }}</span>
                        <span class="shrink-0 text-xs text-fg-subtle">{{ relative(m.created_at) }}</span>
                    </Link>
                </li>
                <li v-if="!recentMessages.length" class="py-3 text-fg-muted">Belum ada pesan.</li>
            </ul>
        </section>
        <section class="admin-card p-5">
            <h2 class="font-semibold">Baru diubah</h2>
            <ul class="mt-3 divide-y divide-border text-sm">
                <li v-for="p in recentProjects" :key="p.id">
                    <Link :href="route('admin.projects.edit', p.id)" class="flex items-center gap-2 py-2">
                        <span class="min-w-0 flex-1 truncate">{{ p.title || '(tanpa judul)' }}</span>
                        <span class="shrink-0 text-xs text-fg-subtle">{{ p.published ? p.status : 'Draft' }}</span>
                    </Link>
                </li>
            </ul>
        </section>
    </div>
</template>
