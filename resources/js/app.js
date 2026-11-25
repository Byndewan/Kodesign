import Alpine from 'alpinejs';
import collapse from '@alpinejs/collapse';
import morph from '@alpinejs/morph';
import { isDark, toggleTheme, watchSystemTheme } from './theme';
import { registerChatWidget } from './chat-widget';
import { createLiveRefresher } from './live';
import { visitorId } from './visitor';
import { installErrorBeacon } from './error-beacon';

installErrorBeacon();

window.Alpine = Alpine;
window.toggleTheme = toggleTheme;

Alpine.plugin(collapse);
Alpine.plugin(morph);

// Modul WebSocket hanya dimuat bila realtime aktif (menghemat ukuran JS halaman).
// Satu koneksi dipakai bersama oleh widget chat & live update konten.
let echoPromise = null;
const getEcho = () => {
    if (!window.CodevasRealtime) return Promise.resolve(null);

    echoPromise ??= import('./realtime')
        .then((realtime) => {
            const echo = realtime.createEcho('visitor', { chatToken: () => window.__codevasChatToken ?? null });
            return echo ? { realtime, echo } : null;
        })
        .catch(() => null);

    return echoPromise;
};

Alpine.store('presence', { ready: false, adminOnline: false });

registerChatWidget(Alpine, { getEcho });
window.codevasVisitorId = visitorId;

Alpine.store('theme', {
    dark: isDark(),
    toggle() {
        toggleTheme();
        this.dark = isDark();
    },
});

window.addEventListener('theme-changed', () => {
    Alpine.store('theme').dark = isDark();
});

// Filter project di section Projects (tanpa reload).
Alpine.data('projectFilter', () => ({
    active: 'all',
    set(value) {
        this.active = value;
    },
    shows(status) {
        return this.active === 'all' || this.active === status;
    },
}));

// Testimonial spotlight: satu per satu, bisa geser/klik.
Alpine.data('spotlight', (total = 0) => ({
    index: 0,
    total,
    timer: null,
    go(i) {
        this.index = (i + this.total) % this.total;
    },
    next() {
        this.go(this.index + 1);
    },
    prev() {
        this.go(this.index - 1);
    },
    start() {
        if (this.total < 2 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        this.stop();
        this.timer = setInterval(() => this.next(), 7000);
    },
    stop() {
        clearInterval(this.timer);
        this.timer = null;
    },
}));

// Lightbox galeri project.
Alpine.data('lightbox', (images = []) => ({
    images,
    open: false,
    index: 0,
    show(i) {
        this.index = i;
        this.open = true;
        document.documentElement.style.overflow = 'hidden';
    },
    close() {
        this.open = false;
        document.documentElement.style.overflow = '';
    },
    next() {
        this.index = (this.index + 1) % this.images.length;
    },
    prev() {
        this.index = (this.index - 1 + this.images.length) % this.images.length;
    },
}));

Alpine.start();

watchSystemTheme();

// Animasi muncul saat scroll (hanya di section yang mengaktifkannya).
function initReveal() {
    const items = document.querySelectorAll('[data-animate-scope] [data-reveal]:not(.is-visible)');

    if (!('IntersectionObserver' in window)) {
        items.forEach((el) => el.classList.add('is-visible'));
        return;
    }

    const observer = new IntersectionObserver(
        (entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        },
        { rootMargin: '0px 0px -8% 0px', threshold: 0.08 },
    );

    items.forEach((el) => observer.observe(el));
}

initReveal();
window.__codevasReady = true;

// Konten realtime: halaman memperbarui diri saat admin mengubah konten.
// Widget chat membuat koneksi sendiri; di sini cukup dengarkan channel publik.
getEcho().then((connection) => {
    if (!connection) return;

    const { echo } = connection;

    // Presence: semua pengunjung ikut terhitung "online"; tahu juga apakah admin sedang online.
    const members = new Map();
    const presence = Alpine.store('presence');
    const update = () => {
        presence.adminOnline = [...members.values()].some((m) => m?.type === 'admin');
        presence.ready = true;
    };
    echo.join(window.CodevasRealtime.presence)
        .here((list) => {
            members.clear();
            list.forEach((m) => members.set(String(m?.id ?? Math.random()), m));
            update();
        })
        .joining((m) => {
            members.set(String(m?.id ?? Math.random()), m);
            update();
        })
        .leaving((m) => {
            members.delete(String(m?.id));
            update();
        });

    if (document.documentElement.dataset.live === 'off') return;

    const live = createLiveRefresher(Alpine, { onPatched: initReveal });
    echo.channel(window.CodevasRealtime.site).listen('.site.updated', () => live.schedule());
});
