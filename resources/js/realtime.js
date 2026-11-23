// Koneksi WebSocket (Laravel Reverb via Echo). Dimuat secara dinamis hanya bila realtime aktif.
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { visitorId } from './visitor';

window.Pusher = Pusher;

/**
 * @param {'visitor'|'admin'} mode
 * @param {{ chatToken?: () => string|null }} options
 */
export function createEcho(mode, options = {}) {
    const config = window.KodesignRealtime;
    if (!config) return null;

    const base = {
        broadcaster: 'reverb',
        key: config.key,
        wsHost: config.host,
        wsPort: config.port,
        wssPort: config.port,
        forceTLS: config.tls,
        enabledTransports: ['ws', 'wss'],
        disableStats: true,
    };

    if (mode === 'admin') {
        return new Echo({
            ...base,
            authEndpoint: '/broadcasting/auth',
            auth: { headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' } },
        });
    }

    return new Echo({
        ...base,
        authorizer: (channel) => ({
            authorize: (socketId, callback) => {
                const headers = { 'Content-Type': 'application/json', Accept: 'application/json' };
                const token = options.chatToken?.();
                if (token) headers['X-Chat-Token'] = token;

                fetch('/realtime/auth', {
                    method: 'POST',
                    headers,
                    body: JSON.stringify({ socket_id: socketId, channel_name: channel.name, visitor_id: visitorId() }),
                })
                    .then((r) => (r.ok ? r.json() : Promise.reject(new Error(`auth ${r.status}`))))
                    .then((data) => callback(null, data))
                    .catch((error) => callback(error, null));
            },
        }),
    });
}

/** Panggil callback setiap status koneksi berubah ('connected', 'connecting', 'unavailable', ...). */
export function onConnectionChange(echo, callback) {
    const connection = echo?.connector?.pusher?.connection;
    if (!connection) return;
    callback(connection.state);
    connection.bind('state_change', ({ current }) => callback(current));
}

/** Bunyi notifikasi singkat (tanpa file audio). */
export function ping() {
    try {
        const Ctx = window.AudioContext || window.webkitAudioContext;
        if (!Ctx) return;
        const ctx = (window.__kodesignAudio ??= new Ctx());
        const now = ctx.currentTime;
        [880, 1320].forEach((freq, i) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.frequency.value = freq;
            osc.type = 'sine';
            gain.gain.setValueAtTime(0.0001, now + i * 0.12);
            gain.gain.exponentialRampToValueAtTime(0.12, now + i * 0.12 + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, now + i * 0.12 + 0.18);
            osc.connect(gain).connect(ctx.destination);
            osc.start(now + i * 0.12);
            osc.stop(now + i * 0.12 + 0.2);
        });
    } catch {
        // audio diblokir browser — abaikan
    }
}
