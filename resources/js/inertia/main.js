import { createApp, h } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { toggleTheme, watchSystemTheme } from '../theme';
import AppLayout from './layouts/AppLayout.vue';
import PortalLayout from './layouts/PortalLayout.vue';
import AuthLayout from './layouts/AuthLayout.vue';
import PublicLayout from './layouts/PublicLayout.vue';
import { i18nPlugin } from './lib/i18n';
import ConfirmDialog from './components/ConfirmDialog.vue';
import { installErrorBeacon, reportError } from '../error-beacon';

installErrorBeacon();

window.toggleTheme = toggleTheme;

const siteName = document.querySelector('meta[name="application-name"]')?.content || 'codevas';

createInertiaApp({
    title: (title) => (title ? `${title} · ${siteName}` : siteName),

    // Code-splitting per halaman; chunk ikut di-prefetch saat link di-hover.
    resolve: (name) => {
        const pages = import.meta.glob('./Pages/**/*.vue');
        const page = pages[`./Pages/${name}.vue`];
        if (!page) throw new Error(`Halaman Inertia tidak ditemukan: ${name}`);
        return page();
    },

    // Layout persisten: sidebar/topbar tidak di-render ulang saat pindah halaman.
    layout: (name) => {
        if (name === 'Error') return null; // halaman error berdiri sendiri (tanpa menu)
        if (name.startsWith('Portal/Auth/')) return AuthLayout;
        if (name.startsWith('Portal/Public/')) return PublicLayout;
        if (name.startsWith('Portal/')) return PortalLayout;
        return AppLayout;
    },

    setup({ el, App, props, plugin }) {
        // Dialog konfirmasi global ikut dirender di semua area (panel tim, portal, halaman publik).
        const app = createApp({ render: () => [h(App, props), h(ConfirmDialog)] });
        app.use(plugin);
        app.use(i18nPlugin);
        app.config.globalProperties.route = window.route;
        // Error di komponen Vue tidak sampai ke window.onerror: laporkan juga.
        app.config.errorHandler = (error) => {
            console.error(error);
            reportError(error, { kind: 'vue' });
        };
        app.mount(el);
    },

    // Progress bar hanya muncul bila perpindahan > 250 ms (umumnya tidak terlihat).
    progress: { delay: 250, color: '#3b82f6', showSpinner: false },

    defaults: {
        prefetch: { cacheFor: '30s', hoverDelay: 60 },
    },
});

watchSystemTheme();
