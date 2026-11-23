// Koneksi WebSocket bersama untuk back-office & portal (sesi login, /broadcasting/auth).
import { reactive } from 'vue';
import { router } from '@inertiajs/vue3';

export const connection = reactive({ state: 'idle', connected: false });

let echoPromise = null;

export function getEcho() {
    if (!window.KodesignRealtime) return Promise.resolve(null);

    echoPromise ??= import('../../realtime')
        .then((realtime) => {
            const echo = realtime.createEcho('admin');
            if (!echo) return null;
            realtime.onConnectionChange(echo, (state) => {
                connection.state = state;
                connection.connected = state === 'connected';
            });
            return { echo, realtime };
        })
        .catch(() => null);

    return echoPromise;
}

/**
 * Dengarkan event pada channel privat; kembalikan fungsi untuk berhenti.
 * @param {string} channel  mis. "client-project.12" atau "admin"
 */
export function listen(channel, event, callback) {
    let stopped = false;
    let cleanup = () => {};

    getEcho().then((conn) => {
        if (!conn || stopped) return;
        const ch = conn.echo.private(channel);
        ch.listen(event, callback);
        cleanup = () => ch.stopListening(event, callback);
    });

    return () => {
        stopped = true;
        cleanup();
    };
}

/** Muat ulang sebagian prop halaman (debounce) — dipakai saat data berubah dari tempat lain. */
// Beberapa event bisa datang hampir bersamaan (mis. project.changed + admin.changed):
// kunci prop dari semua pemanggilan digabung, bukan saling menimpa.
let pendingKeys = new Set();
let reloadTimer = null;

export function reloadSoon(only, delay = 250) {
    only.forEach((key) => pendingKeys.add(key));
    clearTimeout(reloadTimer);
    reloadTimer = setTimeout(() => {
        const keys = [...pendingKeys];
        pendingKeys = new Set();
        router.reload({ only: keys, preserveUrl: true });
    }, delay);
}

export async function ping() {
    const conn = await getEcho();
    conn?.realtime.ping();
}

/**
 * Presence: founder yang membuka /app tercatat "online" (dipakai server untuk memutuskan
 * apakah pengunjung live chat perlu dikirimi email saat admin offline), sekaligus daftar pengunjung online.
 */
export const presence = reactive({ ready: false, ids: [], visitors: 0 });
let presenceJoined = false;

export function joinPresence() {
    if (presenceJoined || !window.KodesignRealtime?.presence) return;
    presenceJoined = true;

    getEcho().then((conn) => {
        if (!conn) return;
        const members = new Map();
        const update = () => {
            presence.ids = [...members.keys()];
            presence.visitors = [...members.values()].filter((m) => m?.type === 'visitor').length;
            presence.ready = true;
        };
        conn.echo.join(window.KodesignRealtime.presence)
            .here((list) => {
                members.clear();
                list.forEach((m) => m?.id && members.set(String(m.id), m));
                update();
            })
            .joining((m) => {
                if (m?.id) members.set(String(m.id), m);
                update();
            })
            .leaving((m) => {
                members.delete(String(m?.id));
                update();
            });
    });
}

/** Channel privat mentah (untuk whisper "mengetik" di live chat). */
export async function privateChannel(name) {
    const conn = await getEcho();
    return conn ? { channel: conn.echo.private(name), leave: () => conn.echo.leave(name) } : null;
}
