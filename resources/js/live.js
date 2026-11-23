// Live update halaman: saat konten berubah, ambil ulang HTML halaman ini lalu perbarui
// hanya region yang berubah. Setiap region punya [data-live="kunci"] + data-hash (md5 isi dari server).
// Region yang sedang dipakai pengguna (fokus / form sudah diisi) ditunda sampai aman.

const key = (el) => el.dataset.live;

/** Region [data-live] yang langsung berada di bawah root (bukan cucu region lain). */
function liveChildren(root) {
    const rootIsLive = root.hasAttribute?.('data-live');

    return Array.from(root.querySelectorAll('[data-live]')).filter((el) => {
        const parentLive = el.parentElement ? el.parentElement.closest('[data-live]') : null;
        return rootIsLive ? parentLive === root : parentLive === null;
    });
}

export function createLiveRefresher(Alpine, { onPatched } = {}) {
    let timer = null;
    let busy = false;
    let pendingWhileHidden = false;
    let retryArmed = false;
    let deferred = 0;

    function schedule(delay = 300) {
        clearTimeout(timer);
        // Jitter acak agar tidak semua pengunjung meminta halaman di detik yang sama.
        timer = setTimeout(refresh, delay + Math.random() * 900);
    }

    async function refresh() {
        if (document.hidden) {
            pendingWhileHidden = true;
            return;
        }
        if (busy) {
            schedule(800);
            return;
        }

        busy = true;
        try {
            const response = await fetch(window.location.href, {
                headers: { Accept: 'text/html', 'X-Live-Refresh': '1' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            if (!response.ok || response.redirected) return;

            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            patchHead(doc);
            if (patchChildren(document.body, doc.body)) onPatched?.();
        } catch {
            // jaringan putus — dicoba lagi pada event berikutnya
        } finally {
            busy = false;
        }
    }

    function patchHead(doc) {
        const title = doc.title;
        if (title && !document.title.endsWith(title)) {
            // Pertahankan prefix notifikasi "(3) " bila ada.
            const prefix = document.title.match(/^\(\d+\)\s/)?.[0] ?? '';
            document.title = prefix + title;
        }

        const style = doc.getElementById('theme-vars');
        const currentStyle = document.getElementById('theme-vars');
        if (style && currentStyle && style.textContent !== currentStyle.textContent) currentStyle.textContent = style.textContent;

        const font = doc.getElementById('theme-font');
        const currentFont = document.getElementById('theme-font');
        if (font && currentFont && font.getAttribute('href') !== currentFont.getAttribute('href')) {
            currentFont.setAttribute('href', font.getAttribute('href'));
        }

        const mode = doc.documentElement.dataset.themeDefault;
        if (mode) document.documentElement.dataset.themeDefault = mode;
    }

    /** @returns {boolean} ada yang berubah */
    function patchChildren(currentRoot, nextRoot) {
        let changed = false;

        for (const next of liveChildren(nextRoot)) {
            const current = currentRoot.querySelector(`[data-live="${CSS.escape(key(next))}"]`);
            if (current && current.dataset.hash !== next.dataset.hash) {
                changed = patchRegion(current, next) || changed;
            }
        }

        return changed;
    }

    function patchRegion(current, next) {
        const nextKids = liveChildren(next);
        const sameStructure = nextKids.length > 0
            && liveChildren(current).map(key).join('|') === nextKids.map(key).join('|');

        if (sameStructure) {
            const anyChildChanged = nextKids.some(
                (kid) => current.querySelector(`[data-live="${CSS.escape(key(kid))}"]`)?.dataset.hash !== kid.dataset.hash,
            );

            // Hanya isi bagian tertentu yang berubah → perbarui bagian itu saja.
            if (anyChildChanged) {
                const before = deferred;
                const changed = patchChildren(current, next);
                if (deferred === before) current.dataset.hash = next.dataset.hash;
                return changed;
            }
        }

        // Struktur berubah (section ditambah/dihapus/diurutkan) → perbarui seluruh region.
        return morph(current, next);
    }

    function inUse(element) {
        if (element.querySelector('[data-live-keep]')) return true;
        if (document.activeElement && document.activeElement !== document.body && element.contains(document.activeElement)) return true;

        return Array.from(element.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]), textarea'))
            .some((field) => field.value !== field.defaultValue);
    }

    function morph(current, next) {
        if (inUse(current)) {
            deferred++;
            if (!retryArmed) {
                retryArmed = true;
                document.addEventListener('focusout', () => {
                    retryArmed = false;
                    schedule(1500);
                }, { once: true });
            }
            return false;
        }

        Alpine.morph(current, next.outerHTML);
        // Konten baru langsung tampil (tanpa animasi muncul ulang).
        current.querySelectorAll('[data-reveal]').forEach((el) => el.classList.add('is-visible'));
        return true;
    }

    document.addEventListener('visibilitychange', () => {
        if (!document.hidden && pendingWhileHidden) {
            pendingWhileHidden = false;
            schedule(200);
        }
    });

    return { schedule, refresh };
}
