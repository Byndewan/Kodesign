// Terjemahan portal klien: teks dikirim server (lang/{id,en}/portal.php) sebagai prop `i18n`.
import { usePage } from '@inertiajs/vue3';

let cache = null;

function lookup(key) {
    const page = usePage();
    const dict = page.props.i18n ?? cache;
    if (page.props.i18n) cache = page.props.i18n;
    return key.split('.').reduce((node, part) => (node && typeof node === 'object' ? node[part] : undefined), dict);
}

/** t('dashboard.hello', { name: 'Budi' }) → "Halo, Budi" */
export function t(key, params = {}) {
    const value = lookup(key);
    if (typeof value !== 'string') return key;
    return value.replace(/:(\w+)/g, (match, name) => (params[name] !== undefined ? params[name] : match));
}

export const i18nPlugin = {
    install(app) {
        app.config.globalProperties.t = t;
    },
};
