// Laporkan error JavaScript di browser pengguna ke server agar tercatat di Mode Developer
// (BrowserErrorController). Pengguna tidak melihat apa pun. Maksimal 5 laporan per halaman,
// laporan yang sama tidak dikirim dua kali, dan kegagalan mengirim diabaikan.

const MAX_PER_PAGE = 5;
const sent = new Set();
let count = 0;

const xsrfToken = () => {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : null;
};

const describe = (value) => {
    if (typeof value === 'string') return value;
    try {
        return JSON.stringify(value)?.slice(0, 500) || String(value);
    } catch {
        return String(value);
    }
};

export function reportError(error, { source = null, line = null, kind = 'error' } = {}) {
    try {
        if (count >= MAX_PER_PAGE) return;

        const message = String(error?.message ?? describe(error) ?? '').slice(0, 2000) || 'Unknown error';
        const stack = typeof error?.stack === 'string' ? error.stack.slice(0, 20000) : null;

        // Lokasi dari stack bila browser tidak memberikannya (mis. error Vue / promise).
        if (!source && stack) {
            const match = stack.match(/(https?:\/\/[^\s)]+?):(\d+):\d+/);
            if (match) [source, line] = [match[1], Number(match[2])];
        }

        const key = `${message}|${source}|${line}`;
        if (sent.has(key)) return;
        sent.add(key);
        count++;

        const headers = { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        const token = xsrfToken();
        if (token) headers['X-XSRF-TOKEN'] = token;

        fetch('/__browser-error', {
            method: 'POST',
            headers,
            credentials: 'same-origin',
            keepalive: true,
            body: JSON.stringify({
                name: typeof error?.name === 'string' ? error.name : 'Error',
                message,
                source: source || null,
                line: Number.isFinite(line) && line > 0 ? line : null,
                stack,
                page: window.location.href,
                kind,
            }),
        }).catch(() => {});
    } catch {
        // Pelaporan tidak boleh menimbulkan error baru.
    }
}

export function installErrorBeacon() {
    if (window.__codevasErrorBeacon) return;
    window.__codevasErrorBeacon = true;

    window.addEventListener('error', (event) => {
        if (!event.error && !event.message) return;
        reportError(event.error ?? { message: event.message }, { source: event.filename, line: event.lineno, kind: 'error' });
    });

    window.addEventListener('unhandledrejection', (event) => {
        const reason = event.reason;
        // Permintaan yang dibatalkan (pindah halaman) bukan error aplikasi.
        if (reason?.name === 'AbortError' || reason?.code === 'ERR_CANCELED') return;
        reportError(reason instanceof Error ? reason : { name: 'UnhandledRejection', message: describe(reason) }, { kind: 'rejection' });
    });
}
