// ID anonim per browser (untuk presence & percakapan chat). Tidak berisi data pribadi.
const VISITOR_KEY = 'kodesign:visitor';

function uuid() {
    if (window.crypto?.randomUUID) return window.crypto.randomUUID();

    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
        const r = (Math.random() * 16) | 0;
        return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
    });
}

export function visitorId() {
    try {
        let id = localStorage.getItem(VISITOR_KEY);
        if (!id || !/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i.test(id)) {
            id = uuid();
            localStorage.setItem(VISITOR_KEY, id);
        }
        return id;
    } catch {
        return (window.__kodesignVisitorId ??= uuid());
    }
}
