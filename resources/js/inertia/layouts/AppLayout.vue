<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AppIcon from '../components/AppIcon.vue';
import FlashToasts from '../components/FlashToasts.vue';
import { connection, joinPresence, listen, ping, presence, reloadSoon } from '../lib/realtime';
import { dateTime, initials } from '../lib/format';

const page = usePage();
const sidebar = ref(false);
const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

const user = computed(() => page.props.auth?.user);
const counts = computed(() => page.props.counts ?? {});

const can = computed(() => page.props.can ?? {});
const allGroups = computed(() => [
    { items: [{ label: 'Dashboard', icon: 'dashboard', href: route('app.dashboard'), active: 'app.dashboard' }] },
    {
        heading: 'Penjualan',
        items: [
            { label: 'Pipeline', icon: 'kanban', href: route('app.leads.index'), active: 'app.leads.*', badge: counts.value.leads },
            { label: 'Klien', icon: 'building', href: route('app.clients.index'), active: 'app.clients.*' },
        ],
    },
    {
        heading: 'Pengerjaan',
        items: [
            { label: 'Project', icon: 'folder', href: route('app.projects.index'), active: 'app.projects.*' },
            { label: 'Ulasan klien', icon: 'star', href: route('app.reviews.index'), active: 'app.reviews.*' },
        ],
    },
    {
        heading: 'Keuangan',
        show: can.value.finance,
        items: [
            { label: 'Penawaran', icon: 'file-text', href: route('app.quotes.index'), active: 'app.quotes.*' },
            { label: 'Invoice', icon: 'receipt', href: route('app.invoices.index'), active: 'app.invoices.*' },
            { label: 'Invoice berulang', icon: 'refresh', href: route('app.recurring.index'), active: 'app.recurring.*' },
            { label: 'Pembayaran', icon: 'wallet', href: route('app.payments.index'), active: 'app.payments.*', badge: counts.value.payments },
        ],
    },
    {
        heading: 'Pembukuan',
        show: can.value.finance,
        items: [
            { label: 'Ringkasan', icon: 'chart', href: route('app.accounting.dashboard'), active: 'app.accounting.dashboard' },
            { label: 'Pengeluaran', icon: 'credit-card', href: route('app.accounting.expenses.index'), active: 'app.accounting.expenses.*' },
            { label: 'Jurnal', icon: 'list', href: route('app.accounting.journals.index'), active: 'app.accounting.journals.*' },
            { label: 'Laporan', icon: 'file-text', href: route('app.accounting.reports'), active: ['app.accounting.reports', 'app.accounting.ledger'] },
            { label: 'PPh Final', icon: 'percent', href: route('app.accounting.tax'), active: 'app.accounting.tax' },
            { label: 'Bagi hasil', icon: 'users', href: route('app.profit.index'), active: 'app.profit.*', show: can.value.founder },
            { label: 'Bagan akun', icon: 'layers', href: route('app.accounting.accounts.index'), active: 'app.accounting.accounts.*' },
        ],
    },
    {
        heading: 'Komunikasi',
        items: [
            { label: 'Live chat', icon: 'message', href: route('admin.chat.index'), active: 'admin.chat.*', badge: counts.value.chats },
            { label: 'Pesan masuk', icon: 'inbox', href: route('admin.messages.index'), active: 'admin.messages.*', badge: counts.value.messages },
        ],
    },
    {
        heading: 'Website',
        items: [
            { label: 'Ringkasan website', icon: 'globe', href: route('admin.dashboard'), active: 'admin.dashboard' },
            { label: 'Halaman & section', icon: 'layout', href: route('admin.pages.index'), active: ['admin.pages.*', 'admin.sections.*'] },
            { label: 'Portfolio', icon: 'briefcase', href: route('admin.projects.index'), active: 'admin.projects.*' },
            { label: 'Testimoni', icon: 'quote', href: route('admin.testimonials.index'), active: 'admin.testimonials.*' },
            { label: 'Founder', icon: 'user', href: route('admin.founders.index'), active: 'admin.founders.*' },
            { label: 'Pengaturan situs', icon: 'settings', href: route('admin.settings.edit'), active: 'admin.settings.*' },
        ],
    },
    {
        heading: 'Pengaturan',
        items: [
            { label: 'Tagihan & pajak', icon: 'percent', href: route('app.billing.edit'), active: 'app.billing.*', show: can.value.finance },
            { label: 'Integrasi', icon: 'link', href: route('app.integrations.edit'), active: 'app.integrations.*', show: can.value.finance },
            { label: 'Tim', icon: 'users', href: route('app.team.index'), active: 'app.team.*', show: can.value.founder },
            { label: 'Audit log', icon: 'shield', href: route('app.audit.index'), active: 'app.audit.*', show: can.value.founder },
            { label: 'Tempat sampah', icon: 'trash', href: route('app.trash.index'), active: 'app.trash.*', show: can.value.founder },
            { label: 'Backup', icon: 'database', href: route('app.backups.index'), active: 'app.backups.*', show: can.value.founder },
            { label: 'Profil saya', icon: 'user', href: route('admin.profile.edit'), active: 'admin.profile.*' },
        ],
    },
    {
        heading: 'Developer',
        show: can.value.developer,
        items: [
            { label: 'Mode Developer', icon: 'code', href: route('app.developer.index'), active: 'app.developer.*', badge: counts.value.errors },
        ],
    },
]);

// Menu disaring sesuai peran (server tetap menolak akses lewat middleware "role").
const groups = computed(() => allGroups.value
    .filter((g) => g.show !== false)
    .map((g) => ({ ...g, items: g.items.filter((i) => i.show !== false) }))
    .filter((g) => g.items.length));

const isActive = (pattern) => pattern && [].concat(pattern).some((p) => route().current(p));
const toggleTheme = () => window.toggleTheme?.();

// Tutup menu mobile setiap pindah halaman.
watch(() => page.url, () => (sidebar.value = false));

const toast = (message, type = 'info') => window.dispatchEvent(new CustomEvent('app-toast', { detail: { message, type } }));

let stops = [];
onMounted(() => {
    stops = [
        listen('admin', '.leads.changed', (e) => {
            reloadSoon(['counts']);
            if (e.message && e.by_user !== page.props.auth.user?.id) toast(e.message);
        }),
        listen('admin', '.project.changed', (e) => {
            if (e.by_client && e.message) {
                toast(`${e.code}: ${e.message}`);
                ping();
            }
        }),
        listen('admin', '.admin.changed', (e) => {
            reloadSoon(['counts']);
            // Error baru dari pengguna: hanya developer yang diberi tahu.
            if (e.source === 'errors' && e.message && can.value.developer) toast(e.message, 'error');
        }),
        listen('admin', '.billing.changed', (e) => {
            reloadSoon(['counts']);
            if (e.by_client && e.admin_message) {
                toast(e.admin_message);
                ping();
            } else if (e.admin_message && e.by_user !== page.props.auth.user?.id) {
                toast(e.admin_message);
            }
        }),
        listen('admin', '.chat.message', (e) => {
            reloadSoon(['counts']);
            if (e.message?.sender !== 'visitor') return;
            const viewing = window.__adminChatActive === e.conversation.id && !document.hidden;
            if (viewing) return;
            const text = e.message.body || (e.message.attachment ? `📎 ${e.message.attachment.name}` : '');
            // Di halaman inbox, percakapan baru sudah terlihat di daftar → cukup bunyi.
            if (window.__adminChatActive === undefined) toast(`💬 ${e.conversation.name}: ${text.slice(0, 70)}`);
            ping();
            if (document.hidden && 'Notification' in window && Notification.permission === 'granted') {
                try {
                    const n = new Notification(`Chat dari ${e.conversation.name}`, { body: text.slice(0, 140), tag: e.conversation.id });
                    n.onclick = () => {
                        window.focus();
                        router.visit(route('admin.chat.index', { c: e.conversation.id }));
                        n.close();
                    };
                } catch {
                    // sebagian browser mobile tidak mendukung constructor Notification
                }
            }
        }),
    ];
    // Founder di /app tercatat online → pengunjung chat tidak menerima email "admin offline".
    joinPresence();
});
onBeforeUnmount(() => stops.forEach((stop) => stop()));
</script>

<template>
    <div class="min-h-dvh bg-surface">
        <!-- Overlay mobile -->
        <Transition enter-active-class="transition" enter-from-class="opacity-0" leave-active-class="transition" leave-to-class="opacity-0">
            <div v-if="sidebar" class="fixed inset-0 z-40 bg-black/40 lg:hidden" @click="sidebar = false" />
        </Transition>

        <aside
            class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col border-r border-border bg-bg transition-transform duration-200 max-lg:-translate-x-full"
            :class="{ 'max-lg:translate-x-0': sidebar }"
        >
            <div class="flex h-16 items-center justify-between gap-2 border-b border-border px-5">
                <Link :href="route('app.dashboard')" class="flex items-center gap-2">
                    <img v-if="page.props.site?.logo" :src="page.props.site.logo" :alt="page.props.site.name" class="h-7 w-auto" />
                    <span v-else class="text-lg font-bold tracking-[-0.04em]">{{ page.props.site?.name }}<span class="text-accent">.</span></span>
                </Link>
                <span class="rounded-md bg-accent-soft px-1.5 py-0.5 text-[10px] font-semibold tracking-wider text-accent uppercase">Bisnis</span>
            </div>

            <nav class="flex-1 space-y-1 overflow-y-auto p-3" aria-label="Menu back-office">
                <template v-for="(group, gi) in groups" :key="gi">
                    <p v-if="group.heading" class="px-3 pt-5 pb-1.5 text-[11px] font-semibold tracking-wider text-fg-subtle uppercase">{{ group.heading }}</p>
                    <template v-for="item in group.items" :key="item.label">
                        <a v-if="item.external" :href="item.href" class="admin-nav-link">
                            <AppIcon :name="item.icon" class="size-[18px]" />
                            <span class="flex-1">{{ item.label }}</span>
                            <span v-if="item.badge" class="rounded-full bg-accent px-1.5 py-0.5 text-[11px] leading-none font-semibold text-accent-fg tabular-nums">{{ item.badge }}</span>
                        </a>
                        <Link v-else :href="item.href" prefetch class="admin-nav-link" :aria-current="isActive(item.active) ? 'page' : undefined">
                            <AppIcon :name="item.icon" class="size-[18px]" />
                            <span class="flex-1">{{ item.label }}</span>
                            <span v-if="item.badge" class="rounded-full bg-accent px-1.5 py-0.5 text-[11px] leading-none font-semibold text-accent-fg tabular-nums">{{ item.badge }}</span>
                        </Link>
                    </template>
                </template>
            </nav>

            <div class="border-t border-border p-3">
                <a :href="page.props.site?.home" target="_blank" rel="noopener" class="admin-nav-link">
                    <AppIcon name="external" class="size-[18px]" /> Lihat situs
                </a>
                <form method="POST" :action="route('admin.logout')">
                    <input type="hidden" name="_token" :value="csrf" />
                    <button type="submit" class="admin-nav-link w-full"><AppIcon name="log-out" class="size-[18px]" /> Keluar</button>
                </form>
            </div>
        </aside>

        <div class="lg:pl-64">
            <header class="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-border bg-bg/85 px-4 backdrop-blur-lg sm:px-6">
                <button type="button" class="admin-icon-btn lg:hidden" aria-label="Buka menu" @click="sidebar = true">
                    <AppIcon name="menu" />
                </button>
                <div class="flex-1" />
                <span
                    v-if="connection.state !== 'idle'"
                    class="hidden items-center gap-2 rounded-full border border-border px-2.5 py-1 text-xs text-fg-muted sm:inline-flex"
                    :title="connection.connected ? 'Realtime tersambung' : 'Menyambung ulang…'"
                >
                    <span class="size-2 rounded-full" :class="connection.connected ? 'bg-success' : 'bg-warning'" />
                    {{ connection.connected ? 'Live' : 'Menyambung…' }}
                    <template v-if="presence.ready && connection.connected"> · {{ presence.visitors }} pengunjung</template>
                </span>
                <button type="button" class="admin-icon-btn size-9" aria-label="Ganti mode terang/gelap" @click="toggleTheme">
                    <AppIcon name="moon" class="size-[18px] dark:hidden" />
                    <AppIcon name="sun" class="hidden size-[18px] dark:block" />
                </button>
                <span v-if="user" class="flex items-center gap-2 pl-1 text-sm text-fg-muted">
                    <span class="inline-flex size-8 items-center justify-center rounded-full bg-surface-2 text-xs font-semibold text-fg">{{ initials(user.name) }}</span>
                    <span class="hidden sm:inline">{{ user.name }}</span>
                </span>
            </header>

            <main class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 sm:py-8">
                <!-- Hanya untuk developer: komponen latar belakang mati > 15 menit -->
                <div v-if="page.props.systemDown?.length" class="mb-6 rounded-xl border border-danger/40 bg-danger/5 p-4 text-sm" role="alert">
                    <p class="flex items-center gap-2 font-semibold text-danger"><AppIcon name="alert" class="size-4" /> Ada komponen sistem yang mati</p>
                    <ul class="mt-2 space-y-1.5">
                        <li v-for="item in page.props.systemDown" :key="item.label">
                            <strong>{{ item.label }}</strong> · sejak {{ dateTime(item.since) }}
                            <span class="block text-xs text-fg-muted">{{ item.hint }}</span>
                        </li>
                    </ul>
                    <Link :href="route('app.developer.index')" class="mt-2 inline-block text-xs font-medium text-accent hover:underline">Buka Mode Developer</Link>
                </div>
                <slot />
            </main>
        </div>

        <FlashToasts />
    </div>
</template>
