<script setup>
// Inbox live chat: daftar percakapan + ruang chat realtime (mengetik, dibaca, lampiran, online, tutup/hapus).
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppIcon from '../../components/AppIcon.vue';
import EmptyState from '../../components/EmptyState.vue';
import { initials } from '../../lib/format';
import { confirmDialog } from '../../lib/confirm';
import { connection, listen, presence, privateChannel, reloadSoon } from '../../lib/realtime';

const props = defineProps({ conversations: Array, selected: String });

const MAX_FILE_KB = 10240;
const conversations = ref([...props.conversations]);
const selectedId = ref(null);
const current = ref(null);
const messages = ref([]);
const draft = ref('');
const file = ref(null);
const sending = ref(false);
const loading = ref(false);
const error = ref('');
const filter = ref('all');
const q = ref('');
const visitorTyping = ref(false);
const scroller = ref(null);
const composer = ref(null);
let chat = null; // { channel, leave } — di luar state reaktif (pusher-js tidak suka proxy)
let typingTimer;
let lastWhisper = 0;
let pollTimer;
let searchTimer;

const toast = (message, type = 'success') => window.dispatchEvent(new CustomEvent('app-toast', { detail: { message, type } }));
async function request(url, { method = 'POST', body } = {}) {
    const headers = { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' };
    let payload = body;
    if (body && !(body instanceof FormData)) {
        headers['Content-Type'] = 'application/json';
        payload = JSON.stringify(body);
    }
    const response = await fetch(url, { method, headers, body: method === 'GET' ? undefined : payload });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.message || Object.values(data.errors ?? {})[0]?.[0] || 'Terjadi kesalahan.');
    return data;
}

const selected = computed(() => conversations.value.find((c) => c.id === selectedId.value) ?? current.value);
const isOnline = (c) => Boolean(c) && presence.ids.includes(`v-${c.visitor_id}`);

// ---------------------------------------------------------------- daftar
async function search() {
    try {
        const params = new URLSearchParams({ filter: filter.value, q: q.value });
        conversations.value = (await request(`${route('admin.chat.conversations')}?${params}`, { method: 'GET' })).conversations;
    } catch (e) {
        toast(e.message, 'error');
    }
}
watch(q, () => { clearTimeout(searchTimer); searchTimer = setTimeout(search, 350); });
watch(filter, search);

const matchesFilter = (s) => {
    if (filter.value === 'unread' && !s.unread) return false;
    if (filter.value !== 'all' && filter.value !== 'unread' && s.status !== filter.value) return false;
    if (q.value) {
        const needle = q.value.toLowerCase();
        return [s.name, s.email, s.preview].some((v) => (v ?? '').toLowerCase().includes(needle));
    }
    return true;
};
function upsert(summary) {
    conversations.value = conversations.value.filter((c) => c.id !== summary.id);
    if (matchesFilter(summary)) conversations.value.unshift(summary);
}
function upsertKeepPosition(summary) {
    const item = conversations.value.find((c) => c.id === summary.id);
    if (item) Object.assign(item, { status: summary.status, unread: summary.unread, preview: summary.preview });
}

// ---------------------------------------------------------------- percakapan
async function select(id) {
    if (selectedId.value === id && current.value) return;
    leave();
    selectedId.value = id;
    current.value = null;
    messages.value = [];
    draft.value = '';
    file.value = null;
    error.value = '';
    visitorTyping.value = false;
    window.__adminChatActive = id;
    const url = new URL(window.location.href);
    url.searchParams.set('c', id);
    window.history.replaceState(window.history.state, '', url);

    // Subscribe dulu (paralel dengan memuat pesan) agar event "mengetik" tidak terlewat.
    subscribe(id);
    await loadMessages(id);
    nextTick(() => composer.value?.focus({ preventScroll: true }));
}
function back() {
    leave();
    selectedId.value = null;
    current.value = null;
    window.__adminChatActive = null;
    const url = new URL(window.location.href);
    url.searchParams.delete('c');
    window.history.replaceState(window.history.state, '', url);
}
async function loadMessages(id, silent = false) {
    if (!silent) loading.value = true;
    try {
        const data = await request(route('admin.chat.messages', id), { method: 'GET' });
        if (selectedId.value !== id) return;
        current.value = data.conversation;
        merge(data.messages, !silent);
        upsertKeepPosition(data.conversation);
        markRead();
    } catch {
        if (!silent) {
            toast('Percakapan tidak ditemukan atau sudah dihapus.', 'error');
            conversations.value = conversations.value.filter((c) => c.id !== id);
            back();
        }
    } finally {
        loading.value = false;
    }
}
function merge(list, replace = false) {
    if (replace) messages.value = [];
    const known = new Set(messages.value.map((m) => m.id));
    let added = false;
    for (const m of list) {
        if (!known.has(m.id)) {
            messages.value.push(m);
            known.add(m.id);
            added = true;
        }
    }
    if (added || replace) {
        messages.value.sort((a, b) => a.id - b.id);
        nextTick(() => scrollBottom(replace));
    }
}
async function subscribe(id) {
    const joined = await privateChannel(`chat.${id}`);
    if (!joined || selectedId.value !== id) return joined?.leave();
    chat = joined;
    chat.channel.listenForWhisper('typing', (event) => {
        if (event?.from !== 'visitor') return;
        visitorTyping.value = true;
        clearTimeout(typingTimer);
        typingTimer = setTimeout(() => (visitorTyping.value = false), 4000);
        nextTick(() => scrollBottom());
    });
}
function leave() {
    chat?.leave();
    chat = null;
}

// ---------------------------------------------------------------- aksi
async function send() {
    const text = draft.value.trim();
    if ((!text && !file.value) || sending.value || !selectedId.value) return;
    sending.value = true;
    error.value = '';
    const body = new FormData();
    if (text) body.append('body', text);
    if (file.value) body.append('file', file.value);
    try {
        const data = await request(route('admin.chat.send', selectedId.value), { body });
        draft.value = '';
        file.value = null;
        merge([data.message]);
        nextTick(autosize);
    } catch (e) {
        error.value = e.message;
    } finally {
        sending.value = false;
    }
}
function onComposerKeydown(event) {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        send();
    }
}
function onTyping() {
    autosize();
    const now = Date.now();
    if (chat && now - lastWhisper > 2500) {
        lastWhisper = now;
        try {
            chat.channel.whisper('typing', { from: 'admin' });
        } catch {
            // belum tersambung
        }
    }
}
function autosize() {
    const el = composer.value;
    if (!el) return;
    el.style.height = 'auto';
    el.style.height = `${Math.min(el.scrollHeight, 180)}px`;
}
function pickFile(event) {
    const picked = event.target.files?.[0];
    event.target.value = '';
    if (!picked) return;
    const allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf'];
    if (!allowed.includes(picked.type) || picked.size > MAX_FILE_KB * 1024) {
        error.value = `File harus gambar (JPG, PNG, WebP, GIF) atau PDF, maksimal ${Math.round(MAX_FILE_KB / 1024)} MB.`;
        return;
    }
    error.value = '';
    file.value = picked;
}
async function markRead() {
    if (!current.value || document.hidden) return;
    const lastVisitor = [...messages.value].reverse().find((m) => m.sender === 'visitor');
    if (!lastVisitor || lastVisitor.id <= (current.value.admin_last_read_id ?? 0)) return;
    current.value.admin_last_read_id = lastVisitor.id;
    const item = conversations.value.find((c) => c.id === selectedId.value);
    if (item) item.unread = false;
    try {
        await request(route('admin.chat.read', selectedId.value), { body: { last_id: lastVisitor.id } });
        reloadSoon(['counts']);
    } catch {
        // dicoba lagi saat pesan berikutnya
    }
}
async function setStatus(status) {
    try {
        const data = await request(route('admin.chat.status', selectedId.value), { method: 'PATCH', body: { status } });
        upsertKeepPosition(data.conversation);
        if (current.value) current.value.status = data.conversation.status;
        toast(status === 'closed' ? 'Percakapan ditutup.' : 'Percakapan dibuka kembali.');
    } catch (e) {
        toast(e.message, 'error');
    }
}
async function destroy() {
    const ok = await confirmDialog({ title: 'Hapus percakapan ini?', message: 'Semua pesan & lampirannya ikut terhapus. Tindakan ini tidak bisa dibatalkan.', tone: 'danger', confirmText: 'Hapus percakapan' });
    if (!ok) return;
    const id = selectedId.value;
    try {
        await request(route('admin.chat.destroy', id), { method: 'DELETE' });
        conversations.value = conversations.value.filter((c) => c.id !== id);
        back();
        toast('Percakapan dihapus.');
    } catch (e) {
        toast(e.message, 'error');
    }
}

// ---------------------------------------------------------------- realtime & cadangan polling
const stops = [];
const onVisible = () => {
    if (!document.hidden) {
        markRead();
        if (!connection.connected) refreshAll();
    }
};
async function refreshAll() {
    await search();
    if (selectedId.value) await loadMessages(selectedId.value, true);
}
const schedulePoll = () => {
    clearInterval(pollTimer);
    if (connection.connected) return;
    pollTimer = setInterval(() => !document.hidden && refreshAll(), 8000);
};
watch(() => connection.connected, schedulePoll);

const notifyPermission = ref('Notification' in window ? Notification.permission : 'denied');
const askNotify = async () => (notifyPermission.value = await Notification.requestPermission());

onMounted(() => {
    window.__adminChatActive = null;
    stops.push(
        listen('admin', '.chat.message', ({ conversation, message }) => {
            upsert(conversation);
            if (conversation.id === selectedId.value) {
                merge([message]);
                if (message.sender === 'visitor') visitorTyping.value = false;
                if (current.value) current.value.status = conversation.status;
                markRead();
            }
        }),
        listen('admin', '.chat.read', ({ conversation_id: id, reader, last_read_id: lastId }) => {
            if (id === selectedId.value && current.value) {
                const key = reader === 'visitor' ? 'visitor_last_read_id' : 'admin_last_read_id';
                current.value[key] = Math.max(current.value[key] ?? 0, lastId);
            }
            if (reader === 'admin') {
                const item = conversations.value.find((c) => c.id === id);
                if (item) item.unread = false;
            }
        }),
        listen('admin', '.chat.status', ({ action, conversation }) => {
            if (action === 'deleted') {
                conversations.value = conversations.value.filter((c) => c.id !== conversation.id);
                if (conversation.id === selectedId.value) back();
            } else if (action === 'created') {
                upsert(conversation);
            } else {
                upsertKeepPosition(conversation);
                if (conversation.id === selectedId.value && current.value) current.value.status = conversation.status;
            }
        }),
    );
    document.addEventListener('visibilitychange', onVisible);

    if (props.selected) select(props.selected);
    else if (window.matchMedia('(min-width: 1024px)').matches && conversations.value[0]) select(conversations.value[0].id);
    schedulePoll();
});
onBeforeUnmount(() => {
    stops.forEach((stop) => stop());
    leave();
    clearInterval(pollTimer);
    document.removeEventListener('visibilitychange', onVisible);
    window.__adminChatActive = undefined;
});

// ---------------------------------------------------------------- format
const isRead = (m) => m.sender === 'admin' && (current.value?.visitor_last_read_id ?? 0) >= m.id;
const scrollBottom = (force = false) => {
    const el = scroller.value;
    if (el && (force || el.scrollHeight - el.scrollTop - el.clientHeight < 200)) el.scrollTop = el.scrollHeight;
};
const time = (iso) => {
    if (!iso) return '';
    const d = new Date(iso);
    const t = d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
    return d.toDateString() === new Date().toDateString() ? t : `${d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short' })} ${t}`;
};
const fileSize = (b) => (!b ? '' : b > 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`);
</script>

<template>
    <Head title="Live chat" />

    <div class="-mx-4 -my-6 flex h-[calc(100dvh-4rem)] overflow-hidden sm:-mx-6 sm:-my-8 lg:mx-0 lg:my-0 lg:h-[calc(100dvh-8.5rem)] lg:rounded-xl lg:border lg:border-border">
        <!-- daftar -->
        <aside class="flex w-full flex-col border-r border-border bg-card lg:w-80" :class="{ 'hidden lg:flex': selectedId }">
            <div class="space-y-2 border-b border-border p-3">
                <div class="flex items-center justify-between">
                    <h1 class="font-semibold">Live chat</h1>
                    <span class="flex items-center gap-1.5 text-xs text-fg-muted"><span class="size-2 rounded-full" :class="connection.connected ? 'bg-success' : 'bg-warning'" /> {{ presence.visitors }} pengunjung online</span>
                </div>
                <div class="relative">
                    <AppIcon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-fg-subtle" />
                    <input v-model="q" type="search" placeholder="Cari nama, email, pesan…" class="admin-input h-9 pl-9 text-sm" />
                </div>
                <div class="flex gap-1 text-xs">
                    <button v-for="f in [{ v: 'all', l: 'Semua' }, { v: 'unread', l: 'Belum dibaca' }, { v: 'open', l: 'Aktif' }, { v: 'closed', l: 'Ditutup' }]" :key="f.v" type="button"
                            class="rounded-md px-2 py-1 font-medium" :class="filter === f.v ? 'bg-surface-2 text-fg' : 'text-fg-muted hover:text-fg'" @click="filter = f.v">{{ f.l }}</button>
                </div>
                <button v-if="notifyPermission === 'default'" type="button" class="flex w-full items-center gap-2 rounded-lg bg-accent-soft px-2 py-1.5 text-left text-xs text-accent" @click="askNotify">
                    <AppIcon name="bell" class="size-3.5" /> Aktifkan notifikasi browser untuk chat baru
                </button>
            </div>
            <ul class="flex-1 overflow-y-auto">
                <li v-for="c in conversations" :key="c.id">
                    <button type="button" class="flex w-full items-start gap-3 border-b border-border/60 px-3 py-3 text-left transition hover:bg-surface" :class="{ 'bg-surface': c.id === selectedId }" @click="select(c.id)">
                        <span class="relative inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-surface-2 text-xs font-semibold">
                            {{ initials(c.name) }}<span v-if="isOnline(c)" class="absolute -right-0.5 -bottom-0.5 size-3 rounded-full border-2 border-card bg-success" />
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-center justify-between gap-2">
                                <span class="truncate text-sm" :class="c.unread ? 'font-semibold' : 'font-medium'">{{ c.name }}</span>
                                <span class="shrink-0 text-[11px] text-fg-subtle">{{ time(c.last_message_at) }}</span>
                            </span>
                            <span class="flex items-center gap-1.5">
                                <span class="truncate text-xs" :class="c.unread ? 'text-fg' : 'text-fg-muted'"><template v-if="c.preview_sender === 'admin'">Kamu: </template>{{ c.preview }}</span>
                                <span v-if="c.unread" class="size-2 shrink-0 rounded-full bg-accent" />
                                <span v-if="c.status === 'closed'" class="shrink-0 text-[10px] text-fg-subtle">ditutup</span>
                            </span>
                        </span>
                    </button>
                </li>
                <li v-if="!conversations.length"><EmptyState icon="message" title="Belum ada percakapan" text="Chat dari pengunjung website muncul di sini secara realtime." /></li>
            </ul>
        </aside>

        <!-- ruang chat -->
        <section class="min-w-0 flex-1 flex-col bg-bg" :class="selectedId ? 'flex' : 'hidden lg:flex'">
            <template v-if="selected">
                <header class="flex items-center gap-3 border-b border-border px-3 py-2.5 sm:px-4">
                    <button type="button" class="admin-icon-btn size-8 lg:hidden" aria-label="Kembali" @click="back"><AppIcon name="arrow-left" class="size-4" /></button>
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-semibold">{{ selected.name }}</p>
                        <p class="truncate text-xs text-fg-muted">
                            <a :href="`mailto:${selected.email}`" class="hover:underline">{{ selected.email }}</a>
                            · <span :class="isOnline(selected) ? 'text-success' : ''">{{ isOnline(selected) ? 'sedang di situs' : 'tidak di situs' }}</span>
                            <template v-if="current?.page_url"> · <a :href="current.page_url" target="_blank" class="hover:underline">halaman</a></template>
                        </p>
                    </div>
                    <button type="button" class="admin-btn admin-btn-ghost h-8 text-xs" title="Jadikan lead di pipeline penjualan" @click="router.post(route('app.leads.from-chat', selected.id))"><AppIcon name="kanban" class="size-4" /> Lead</button>
                    <button type="button" class="admin-btn admin-btn-ghost h-8 text-xs" @click="setStatus(selected.status === 'closed' ? 'open' : 'closed')">{{ selected.status === 'closed' ? 'Buka lagi' : 'Tutup' }}</button>
                    <button type="button" class="admin-icon-btn size-8 text-danger" aria-label="Hapus percakapan" @click="destroy"><AppIcon name="trash" class="size-4" /></button>
                </header>

                <div ref="scroller" class="flex-1 space-y-2 overflow-y-auto px-3 py-4 sm:px-6">
                    <p v-if="loading" class="text-center text-sm text-fg-muted">Memuat…</p>
                    <div v-for="m in messages" :key="m.id" class="flex" :class="m.sender === 'admin' ? 'justify-end' : 'justify-start'">
                        <div class="max-w-[80%] rounded-2xl px-3.5 py-2 text-sm" :class="m.sender === 'admin' ? 'rounded-br-md bg-accent text-accent-fg' : m.sender === 'system' ? 'bg-surface text-fg-muted italic' : 'rounded-bl-md bg-surface-2'">
                            <p v-if="m.body" class="break-words whitespace-pre-line">{{ m.body }}</p>
                            <a v-if="m.attachment?.is_image" :href="m.attachment.url" target="_blank" class="mt-1 block"><img :src="m.attachment.url" :alt="m.attachment.name" class="max-h-60 rounded-lg" loading="lazy" /></a>
                            <a v-else-if="m.attachment" :href="m.attachment.url" target="_blank" class="mt-1 flex items-center gap-2 rounded-lg bg-black/10 px-2 py-1.5 text-xs">
                                <AppIcon name="paperclip" class="size-3.5" /> <span class="truncate">{{ m.attachment.name }}</span> <span class="opacity-70">{{ fileSize(m.attachment.size) }}</span>
                            </a>
                            <p class="mt-0.5 text-right text-[10px] opacity-70">{{ time(m.created_at) }}<template v-if="m.sender === 'admin'"> · {{ isRead(m) ? '✓✓ dibaca' : '✓' }}</template></p>
                        </div>
                    </div>
                    <p v-if="visitorTyping" class="text-xs text-fg-muted">{{ selected.name }} sedang mengetik…</p>
                </div>

                <footer class="border-t border-border p-3">
                    <p v-if="error" class="mb-2 text-xs text-danger">{{ error }}</p>
                    <div v-if="file" class="mb-2 flex items-center gap-2 rounded-lg bg-surface px-2 py-1.5 text-xs">
                        <AppIcon name="paperclip" class="size-3.5" /> <span class="truncate">{{ file.name }}</span>
                        <button type="button" class="ml-auto" aria-label="Batalkan lampiran" @click="file = null"><AppIcon name="x" class="size-3.5" /></button>
                    </div>
                    <div class="flex items-end gap-2">
                        <label class="admin-icon-btn size-9 shrink-0 cursor-pointer" title="Lampirkan gambar/PDF">
                            <AppIcon name="paperclip" class="size-4" />
                            <input type="file" class="hidden" accept="image/jpeg,image/png,image/webp,image/gif,application/pdf" @change="pickFile" />
                        </label>
                        <textarea ref="composer" v-model="draft" rows="1" maxlength="4000" placeholder="Tulis balasan… (Enter kirim, Shift+Enter baris baru)" class="admin-input max-h-44 min-h-9 flex-1 resize-none py-2"
                                  @keydown="onComposerKeydown" @input="onTyping" />
                        <button type="button" class="admin-btn admin-btn-primary h-9 shrink-0" :disabled="sending || (!draft.trim() && !file)" @click="send"><AppIcon name="send" class="size-4" /></button>
                    </div>
                </footer>
            </template>
            <EmptyState v-else icon="message" title="Pilih percakapan" text="Balasanmu langsung muncul di widget chat pengunjung." class="m-auto" />
        </section>
    </div>
</template>
