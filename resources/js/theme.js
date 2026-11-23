// Mode terang/gelap. Pilihan disimpan di localStorage ('light' | 'dark').
// Script inline di <head> (partials/theme-script) sudah memasang class awal agar tidak "flash".

const STORAGE_KEY = 'theme';

function stored() {
    try {
        return localStorage.getItem(STORAGE_KEY);
    } catch {
        return null;
    }
}

export function isDark() {
    return document.documentElement.classList.contains('dark');
}

export function setTheme(mode) {
    const root = document.documentElement;
    root.classList.add('theme-switching');
    root.classList.toggle('dark', mode === 'dark');

    try {
        localStorage.setItem(STORAGE_KEY, mode);
    } catch {
        // Mode privat / storage diblokir: abaikan.
    }

    // Matikan transisi sesaat agar perpindahan warna terasa instan & rapi.
    requestAnimationFrame(() => requestAnimationFrame(() => root.classList.remove('theme-switching')));
    window.dispatchEvent(new CustomEvent('theme-changed', { detail: { mode } }));
}

export function toggleTheme() {
    setTheme(isDark() ? 'light' : 'dark');
}

export function watchSystemTheme() {
    const media = window.matchMedia('(prefers-color-scheme: dark)');
    const defaultMode = document.documentElement.dataset.themeDefault || 'system';

    media.addEventListener?.('change', (event) => {
        if (!stored() && defaultMode === 'system') {
            document.documentElement.classList.toggle('dark', event.matches);
        }
    });
}
