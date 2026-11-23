// Format angka & tanggal (Rupiah, tanggal Indonesia/Inggris).

const localeTag = () => (document.documentElement.lang?.startsWith('en') ? 'en-US' : 'id-ID');

const rupiah = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 });

export function money(value) {
    return rupiah.format(Number(value) || 0);
}

/** Ringkas: 1.500.000 → "1,5 jt" */
export function moneyShort(value) {
    const n = Number(value) || 0;
    if (n >= 1_000_000_000) return `${(n / 1_000_000_000).toLocaleString('id-ID', { maximumFractionDigits: 1 })} M`;
    if (n >= 1_000_000) return `${(n / 1_000_000).toLocaleString('id-ID', { maximumFractionDigits: 1 })} jt`;
    if (n >= 1_000) return `${(n / 1_000).toLocaleString('id-ID', { maximumFractionDigits: 0 })} rb`;
    return n.toLocaleString('id-ID');
}

export function date(value, options = { day: 'numeric', month: 'short', year: 'numeric' }) {
    if (!value) return '—';
    const d = new Date(value.length === 10 ? `${value}T00:00:00` : value);
    return Number.isNaN(d.getTime()) ? '—' : d.toLocaleDateString(localeTag(), options);
}

export function dateTime(value) {
    if (!value) return '—';
    const d = new Date(value);
    return d.toLocaleString(localeTag(), { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}

export function relative(value) {
    if (!value) return '';
    const diff = (new Date(value).getTime() - Date.now()) / 1000;
    const rtf = new Intl.RelativeTimeFormat(localeTag(), { numeric: 'auto' });
    const units = [['year', 31536000], ['month', 2592000], ['week', 604800], ['day', 86400], ['hour', 3600], ['minute', 60]];
    for (const [unit, seconds] of units) {
        if (Math.abs(diff) >= seconds) return rtf.format(Math.round(diff / seconds), unit);
    }
    return rtf.format(Math.round(diff), 'second');
}

export function bytes(value) {
    const n = Number(value) || 0;
    if (n >= 1048576) return `${(n / 1048576).toFixed(1)} MB`;
    return `${Math.max(1, Math.round(n / 1024))} KB`;
}

export function initials(name) {
    return (name || '?').split(/\s+/).filter((w) => /^[\p{L}\p{N}]/u.test(w)).slice(0, 2).map((w) => w[0].toUpperCase()).join('') || '•';
}

/** Hari tersisa sampai tanggal (negatif = lewat). */
export function daysUntil(value) {
    if (!value) return null;
    const target = new Date(`${value.slice(0, 10)}T00:00:00`);
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    return Math.round((target - today) / 86400000);
}
