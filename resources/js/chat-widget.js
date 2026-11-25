// Widget live chat pengunjung (tanpa login: nama + email).
// Realtime via Reverb bila tersedia; jika tidak, otomatis polling.

const STORE_KEY = 'codevas:chat';

function readStore() {
    try {
        const data = JSON.parse(localStorage.getItem(STORE_KEY) || 'null');
        return data && data.id && data.token ? data : null;
    } catch {
        return null;
    }
}

function writeStore(data) {
    try {
        data ? localStorage.setItem(STORE_KEY, JSON.stringify(data)) : localStorage.removeItem(STORE_KEY);
    } catch {
        // storage diblokir — sesi chat hanya bertahan di tab ini
    }
}

export function registerChatWidget(Alpine, { getEcho }) {
    Alpine.data('chatWidget', (config) => {
    // Objek koneksi disimpan di luar state reaktif Alpine (proxy bisa merusak internal pusher-js).
    let echo = null;
    let channel = null;
    let pollTimer = null;
    let typingTimer = null;

    return {
        open: false,
        // Kapan widget pertama dibuka (jebakan waktu anti-bot: manusia butuh > 1,5 detik untuk mengisi form).
        openedAt: null,
        session: readStore(),
        conversation: null,
        messages: [],
        form: { name: '', email: '', body: '' },
        draft: '',
        file: null,
        errors: {},
        error: '',
        sending: false,
        loading: false,
        adminOnline: false,
        adminTyping: false,
        connected: false,
        unread: 0,
        lastWhisper: 0,
        subscribeAttempts: 0,
        i18n: config.i18n,

        async init() {
            this.consumeLinkToken();
            this.syncToken();
            this.$watch('session', () => this.syncToken());

            if (this.session) await this.load();
            this.setupRealtime();
            this.schedulePoll();

            this.$watch('open', (value) => {
                if (value && !this.openedAt) this.openedAt = Date.now();
                if (value) {
                    this.markRead();
                    this.$nextTick(() => {
                        this.scrollBottom(true);
                        (this.$refs.composer || this.$refs.nameInput)?.focus({ preventScroll: true });
                    });
                }
                document.documentElement.classList.toggle('chat-open', value);
                this.schedulePoll();
            });

            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) {
                    this.markRead();
                    if (this.session && !this.connected) this.load(true);
                }
            });
        },

        // ------------------------------------------------------------ state

        /** Token dipakai koneksi WebSocket bersama untuk otorisasi channel chat. */
        syncToken() {
            window.__codevasChatToken = this.session?.token ?? null;
        },

        get started() {
            return Boolean(this.session && this.conversation);
        },

        get closed() {
            return this.conversation?.status === 'closed';
        },

        get headers() {
            return { Accept: 'application/json', 'X-Chat-Token': this.session?.token ?? '' };
        },

        /** Link dari email: ?chat={id}.{token} → simpan lalu buka. */
        consumeLinkToken() {
            const url = new URL(window.location.href);
            const param = url.searchParams.get('chat');
            if (!param) return;

            const [id, token] = param.split('.');
            if (id && token) {
                this.session = { id, token };
                writeStore(this.session);
                this.open = true;
            }

            url.searchParams.delete('chat');
            window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash);
        },

        async load(onlyNew = false) {
            if (!this.session) return;
            this.loading = !onlyNew;

            const after = onlyNew && this.messages.length ? this.messages[this.messages.length - 1].id : 0;

            try {
                const response = await fetch(`/chat/${encodeURIComponent(this.session.id)}/messages?after=${after}`, { headers: this.headers });

                if (response.status === 404) {
                    this.reset(false);
                    return;
                }
                if (!response.ok) return;

                const data = await response.json();
                this.conversation = data.conversation;
                this.adminOnline = this.connected ? this.adminOnline : data.admin_online;
                this.addMessages(data.messages, !onlyNew);
            } catch {
                // offline — coba lagi nanti
            } finally {
                this.loading = false;
            }
        },

        addMessages(list, replace = false) {
            if (replace) this.messages = [];
            const known = new Set(this.messages.map((m) => m.id));
            let added = false;

            for (const message of list) {
                if (!known.has(message.id)) {
                    this.messages.push(message);
                    known.add(message.id);
                    added = true;
                }
            }

            if (added) {
                this.messages.sort((a, b) => a.id - b.id);
                this.recount();
                if (this.open) this.markRead();
                this.$nextTick(() => this.scrollBottom());
            }
        },

        recount() {
            const lastRead = this.conversation?.visitor_last_read_id ?? 0;
            this.unread = this.messages.filter((m) => m.sender === 'admin' && m.id > lastRead).length;
        },

        isRead(message) {
            return message.sender === 'visitor' && (this.conversation?.admin_last_read_id ?? 0) >= message.id;
        },

        // ------------------------------------------------------------ actions

        async start() {
            if (this.sending) return;
            this.errors = {};
            this.error = '';
            this.sending = true;

            const body = new FormData();
            body.append('name', this.form.name);
            body.append('email', this.form.email);
            body.append('body', this.form.body);
            body.append('locale', config.locale);
            body.append('visitor_id', window.codevasVisitorId());
            body.append('page_url', window.location.href.split('?')[0]);
            body.append('website', this.$refs.honeypot?.value ?? '');
            if (this.openedAt) body.append('elapsed', String(Date.now() - this.openedAt));
            if (this.file) body.append('file', this.file);

            try {
                const response = await fetch('/chat/start', { method: 'POST', headers: { Accept: 'application/json' }, body });
                const data = await response.json().catch(() => ({}));

                if (response.status === 422) {
                    this.errors = data.errors ?? {};
                    return;
                }
                if (response.status === 429) {
                    this.error = this.i18n.error_rate;
                    return;
                }
                if (!response.ok || !data.token) {
                    this.error = this.i18n.error_generic;
                    return;
                }

                this.session = { id: data.conversation.id, token: data.token };
                writeStore(this.session);
                this.conversation = data.conversation;
                this.addMessages(data.messages, true);
                this.form.body = '';
                this.file = null;
                this.subscribeConversation();
                this.schedulePoll();
                this.$nextTick(() => this.$refs.composer?.focus());
            } catch {
                this.error = this.i18n.error_generic;
            } finally {
                this.sending = false;
            }
        },

        async send() {
            const text = this.draft.trim();
            if ((!text && !this.file) || this.sending || !this.session) return;

            this.sending = true;
            this.error = '';
            const body = new FormData();
            if (text) body.append('body', text);
            if (this.file) body.append('file', this.file);

            try {
                const response = await fetch(`/chat/${encodeURIComponent(this.session.id)}/messages`, { method: 'POST', headers: this.headers, body });
                const data = await response.json().catch(() => ({}));

                if (response.status === 404) {
                    this.reset(false);
                    return;
                }
                if (response.status === 422) {
                    this.error = Object.values(data.errors ?? {}).flat()[0] ?? this.i18n.error_generic;
                    return;
                }
                if (response.status === 429) {
                    this.error = this.i18n.error_rate;
                    return;
                }
                if (!response.ok) {
                    this.error = this.i18n.error_generic;
                    return;
                }

                this.draft = '';
                this.file = null;
                if (this.conversation) this.conversation.status = data.status ?? 'open';
                this.addMessages([data.message]);
                this.$nextTick(() => this.autosize());
            } catch {
                this.error = this.i18n.error_generic;
            } finally {
                this.sending = false;
            }
        },

        onComposerKeydown(event) {
            if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
                event.preventDefault();
                this.send();
            }
        },

        onTyping() {
            this.autosize();
            const now = Date.now();
            if (channel && now - this.lastWhisper > 2500) {
                this.lastWhisper = now;
                try {
                    channel.whisper('typing', { from: 'visitor' });
                } catch {
                    // belum terhubung
                }
            }
        },

        autosize() {
            const el = this.$refs.composer;
            if (!el) return;
            el.style.height = 'auto';
            el.style.height = Math.min(el.scrollHeight, 140) + 'px';
        },

        pickFile(event) {
            const file = event.target.files?.[0];
            event.target.value = '';
            if (!file) return;

            const allowed = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf'];
            if (!allowed.includes(file.type) || file.size > config.maxFileKb * 1024) {
                this.error = this.i18n.error_file;
                return;
            }

            this.error = '';
            this.file = file;
        },

        async markRead() {
            if (!this.open || document.hidden || !this.session || !this.conversation) return;

            const lastAdmin = [...this.messages].reverse().find((m) => m.sender === 'admin');
            if (!lastAdmin || lastAdmin.id <= (this.conversation.visitor_last_read_id ?? 0)) {
                this.unread = 0;
                return;
            }

            this.conversation.visitor_last_read_id = lastAdmin.id;
            this.recount();

            try {
                await fetch(`/chat/${encodeURIComponent(this.session.id)}/read`, {
                    method: 'POST',
                    headers: { ...this.headers, 'Content-Type': 'application/json' },
                    body: JSON.stringify({ last_id: lastAdmin.id }),
                });
            } catch {
                // abaikan
            }
        },

        newConversation() {
            if (!window.confirm(this.i18n.new_chat_confirm)) return;
            this.reset(true);
        },

        reset(keepIdentity) {
            this.leaveConversation();
            const { name, email } = keepIdentity && this.conversation ? this.conversation : { name: '', email: '' };
            this.session = null;
            this.conversation = null;
            this.messages = [];
            this.unread = 0;
            this.form = { name, email, body: '' };
            writeStore(null);
            this.schedulePoll();
        },

        scrollBottom(force = false) {
            const el = this.$refs.scroller;
            if (!el) return;
            const nearBottom = el.scrollHeight - el.scrollTop - el.clientHeight < 160;
            if (force || nearBottom) el.scrollTop = el.scrollHeight;
        },

        // ------------------------------------------------------------ realtime

        async setupRealtime() {
            const connection = await getEcho();
            if (!connection) return;

            const { realtime } = connection;
            echo = connection.echo;

            realtime.onConnectionChange(echo, (state) => {
                const wasConnected = this.connected;
                this.connected = state === 'connected';
                // Setelah tersambung ulang, ambil pesan yang mungkin terlewat.
                if (this.connected && !wasConnected && this.session) this.load(true);
                this.schedulePoll();
            });

            // Status admin online berasal dari presence channel (lihat app.js).
            this.$watch('$store.presence.adminOnline', (value) => {
                if (this.connected) this.adminOnline = value;
            });
            if (Alpine.store('presence').ready) this.adminOnline = Alpine.store('presence').adminOnline;

            this.subscribeConversation();
        },

        subscribeConversation() {
            if (!echo || !this.session || channel) return;

            // Token harus tersedia SEBELUM otorisasi channel ($watch Alpine berjalan asinkron).
            this.syncToken();
            const id = this.session.id;

            channel = echo.private(`chat.${id}`)
                .error(() => {
                    // Otorisasi gagal (mis. jaringan) → coba lagi beberapa kali.
                    if (this.session?.id !== id) return;
                    echo.leave(`chat.${id}`);
                    channel = null;
                    if ((this.subscribeAttempts = (this.subscribeAttempts ?? 0) + 1) <= 3) {
                        setTimeout(() => this.subscribeConversation(), 3000 * this.subscribeAttempts);
                    }
                })
                .listen('.chat.message', (event) => {
                    this.addMessages([event.message]);
                    if (event.message.sender === 'admin') {
                        this.adminTyping = false;
                        if (this.conversation) this.conversation.status = event.conversation?.status ?? this.conversation.status;
                    }
                })
                .listen('.chat.read', (event) => {
                    if (event.reader === 'admin' && this.conversation) {
                        this.conversation.admin_last_read_id = Math.max(this.conversation.admin_last_read_id ?? 0, event.last_read_id);
                    }
                })
                .listen('.chat.status', (event) => {
                    if (event.action === 'deleted') {
                        this.reset(true);
                        return;
                    }
                    if (this.conversation) this.conversation.status = event.conversation.status;
                })
                .listenForWhisper('typing', (event) => {
                    if (event?.from !== 'admin') return;
                    this.adminTyping = true;
                    clearTimeout(typingTimer);
                    typingTimer = setTimeout(() => (this.adminTyping = false), 4000);
                    this.$nextTick(() => this.scrollBottom());
                });
        },

        leaveConversation() {
            if (echo && this.session) echo.leave(`chat.${this.session.id}`);
            channel = null;
        },

        /** Polling cadangan saat WebSocket tidak tersedia. */
        schedulePoll() {
            clearInterval(pollTimer);
            if (!this.session || this.connected) return;

            pollTimer = setInterval(() => {
                if (!document.hidden) this.load(true);
            }, this.open ? 6000 : 30000);
        },

        // ------------------------------------------------------------ format

        time(iso) {
            if (!iso) return '';
            const date = new Date(iso);
            const sameDay = date.toDateString() === new Date().toDateString();
            const time = date.toLocaleTimeString(config.locale, { hour: '2-digit', minute: '2-digit' });
            return sameDay ? time : `${date.toLocaleDateString(config.locale, { day: 'numeric', month: 'short' })} ${time}`;
        },

        fileSize(bytes) {
            if (!bytes) return '';
            return bytes > 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
        },
    };
    });
}
