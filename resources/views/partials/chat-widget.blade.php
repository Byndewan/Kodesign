@php
    $chatService = app(\App\Services\ChatService::class);
@endphp
@if ($chatService->enabled())
    @php
        $chatSettings = $settings->resolved('chat');
        $maxKb = (int) config('codevas.chat.attachment_max_kb');
        $i18n = trans('chat');
        $i18n['error_file'] = __('chat.error_file', ['size' => (int) ($maxKb / 1024)]);
        $chatConfig = [
            'locale' => app()->getLocale(),
            'maxFileKb' => $maxKb,
            'i18n' => $i18n,
        ];
        $teamName = __('chat.team', ['site' => $settings->siteName()]);
    @endphp
    <div x-data="chatWidget({{ \Illuminate\Support\Js::from($chatConfig) }})" @keydown.escape.window="open = false">
        {{-- Tombol pembuka --}}
        <button
            type="button"
            @click="open = !open"
            class="fixed right-4 bottom-4 z-[70] inline-flex size-14 items-center justify-center rounded-full bg-accent text-accent-fg shadow-lg shadow-black/20 transition duration-200 hover:scale-105 focus-visible:ring-4 focus-visible:ring-accent/30 sm:right-6 sm:bottom-6"
            :class="open && 'max-sm:hidden'"
            :aria-expanded="open.toString()"
            aria-controls="chat-panel"
            :aria-label="open ? i18n.close : i18n.open"
            aria-label="{{ __('chat.open') }}"
        >
            <x-icon name="message" class="size-6" x-show="!open" />
            <x-icon name="x" class="size-6" x-show="open" x-cloak />
            <span x-show="unread > 0 && !open" x-cloak x-text="unread > 9 ? '9+' : unread"
                  class="absolute -top-1 -right-1 h-5 min-w-5 rounded-full bg-danger px-1 text-center text-[11px] leading-5 font-bold text-white ring-2 ring-bg"></span>
        </button>

        {{-- Panel --}}
        <section
            id="chat-panel"
            x-show="open"
            x-cloak
            x-transition:enter="transition duration-200 ease-out"
            x-transition:enter-start="opacity-0 translate-y-3 sm:scale-95"
            x-transition:leave="transition duration-150 ease-in"
            x-transition:leave-end="opacity-0 translate-y-3 sm:scale-95"
            role="dialog"
            aria-labelledby="chat-title"
            class="fixed z-[71] flex origin-bottom-right flex-col overflow-hidden bg-bg shadow-2xl shadow-black/20 max-sm:inset-0 sm:right-6 sm:bottom-24 sm:h-[min(640px,calc(100dvh-8rem))] sm:w-[380px] sm:rounded-card sm:border sm:border-border"
        >
            {{-- Header --}}
            <header class="flex items-center gap-3 border-b border-border px-4 py-3">
                <span class="relative inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-accent text-sm font-bold text-accent-fg">
                    {{ initials($settings->siteName()) }}
                    <span class="absolute -right-0.5 -bottom-0.5 size-3 rounded-full ring-2 ring-bg transition" :class="adminOnline ? 'bg-success' : 'bg-fg-subtle'"></span>
                </span>
                <div class="min-w-0 flex-1">
                    <p id="chat-title" class="truncate text-sm font-semibold">{{ $chatSettings['title'] ?: __('chat.open') }}</p>
                    <p class="text-xs text-fg-muted" x-text="adminOnline ? i18n.online : i18n.offline">{{ __('chat.offline') }}</p>
                </div>
                <div class="relative" x-data="{ menu: false }" x-show="started" x-cloak @click.outside="menu = false">
                    <button type="button" class="btn-icon size-9" @click="menu = !menu" :aria-expanded="menu.toString()" aria-label="Menu">
                        <x-icon name="more" class="size-4" />
                    </button>
                    <div x-show="menu" x-cloak x-transition.opacity class="absolute top-full right-0 z-10 mt-1 w-56 rounded-xl border border-border bg-card p-1 shadow-lg">
                        <button type="button" class="w-full rounded-lg px-3 py-2 text-left text-sm hover:bg-surface" @click="menu = false; newConversation()" x-text="i18n.new_chat"></button>
                    </div>
                </div>
                <button type="button" class="btn-icon size-9" @click="open = false" :aria-label="i18n.close">
                    <x-icon name="x" class="size-4" />
                </button>
            </header>

            {{-- Isi --}}
            <div x-ref="scroller" class="flex-1 space-y-3 overflow-y-auto overscroll-contain px-4 py-4" aria-live="polite">
                {{-- Sambutan --}}
                @if ($chatSettings['welcome'])
                    <div class="flex justify-start">
                        <div class="max-w-[85%]">
                            <p class="mb-1 text-[11px] font-medium text-fg-subtle">{{ $teamName }}</p>
                            <div class="rounded-2xl rounded-bl-md bg-surface px-3.5 py-2.5 text-sm leading-relaxed text-fg">{{ $chatSettings['welcome'] }}</div>
                        </div>
                    </div>
                @endif

                @if ($chatSettings['offline'])
                    <p x-show="!adminOnline" x-cloak class="rounded-xl border border-border bg-surface/60 px-3 py-2 text-xs leading-relaxed text-fg-muted">{{ $chatSettings['offline'] }}</p>
                @endif

                <div x-show="loading" x-cloak class="py-6 text-center text-xs text-fg-subtle">…</div>

                {{-- Daftar pesan --}}
                <template x-for="m in messages" :key="m.id">
                    <div class="flex" :class="m.sender === 'visitor' ? 'justify-end' : 'justify-start'">
                        <div class="max-w-[85%] min-w-0">
                            <div class="overflow-hidden rounded-2xl px-3.5 py-2.5 text-sm leading-relaxed break-words"
                                 :class="m.sender === 'visitor' ? 'rounded-br-md bg-accent text-accent-fg' : 'rounded-bl-md bg-surface text-fg'">
                                <template x-if="m.attachment && m.attachment.is_image">
                                    <a :href="m.attachment.url" target="_blank" rel="noopener" class="-mx-1.5 -mt-1 mb-1 block">
                                        <img :src="m.attachment.url" :alt="m.attachment.name" loading="lazy" class="max-h-56 w-full rounded-xl object-cover" @load="scrollBottom()">
                                    </a>
                                </template>
                                <template x-if="m.attachment && !m.attachment.is_image">
                                    <a :href="m.attachment.url" target="_blank" rel="noopener" class="mb-1 flex items-center gap-2 rounded-lg bg-black/5 px-2.5 py-2 text-xs dark:bg-white/10">
                                        <x-icon name="file" class="size-4 shrink-0" />
                                        <span class="min-w-0 flex-1 truncate font-medium" x-text="m.attachment.name"></span>
                                        <span class="shrink-0 opacity-70" x-text="fileSize(m.attachment.size)"></span>
                                    </a>
                                </template>
                                <p x-show="m.body" x-text="m.body" class="whitespace-pre-wrap"></p>
                            </div>
                            <p class="mt-1 flex items-center gap-1 text-[11px] text-fg-subtle" :class="m.sender === 'visitor' && 'justify-end'">
                                <span x-text="time(m.created_at)"></span>
                                <template x-if="m.sender === 'visitor'">
                                    <span :class="isRead(m) && 'text-accent'" :title="isRead(m) ? i18n.read : i18n.sent" x-text="isRead(m) ? '✓✓' : '✓'"></span>
                                </template>
                            </p>
                        </div>
                    </div>
                </template>

                <div x-show="adminTyping" x-cloak class="flex items-center gap-2 text-xs text-fg-muted">
                    <span class="typing-dots inline-flex items-center gap-1 rounded-2xl rounded-bl-md bg-surface px-3 py-3 text-fg-subtle"><span></span><span></span><span></span></span>
                    <span x-text="{{ \Illuminate\Support\Js::from($teamName.' ') }} + i18n.typing"></span>
                </div>

                <p x-show="started && closed" x-cloak class="text-center text-xs text-fg-subtle" x-text="i18n.closed"></p>

                {{-- Form mulai chat --}}
                <form x-show="!started && !loading" x-cloak @submit.prevent="start()" class="space-y-3 pt-2" novalidate>
                    {{-- Jebakan bot: disembunyikan total (hidden) agar autofill browser tidak mengisinya; bot tetap mengisi. --}}
                    <div hidden aria-hidden="true">
                        <input type="text" x-ref="honeypot" tabindex="-1" autocomplete="off">
                    </div>
                    <div>
                        <label for="chat-name" class="mb-1 block text-xs font-medium" x-text="i18n.name"></label>
                        <input id="chat-name" x-ref="nameInput" type="text" x-model="form.name" maxlength="100" autocomplete="name" required
                               :placeholder="i18n.name_placeholder" class="input py-2.5 text-sm" :class="errors.name && 'input-error'">
                        <p x-show="errors.name" x-text="errors.name?.[0]" class="mt-1 text-xs text-danger"></p>
                    </div>
                    <div>
                        <label for="chat-email" class="mb-1 block text-xs font-medium" x-text="i18n.email"></label>
                        <input id="chat-email" type="email" x-model="form.email" maxlength="255" autocomplete="email" required
                               :placeholder="i18n.email_placeholder" class="input py-2.5 text-sm" :class="errors.email && 'input-error'">
                        <p x-show="errors.email" x-text="errors.email?.[0]" class="mt-1 text-xs text-danger"></p>
                    </div>
                    <div>
                        <label for="chat-body" class="mb-1 block text-xs font-medium" x-text="i18n.message"></label>
                        <textarea id="chat-body" x-model="form.body" rows="3" maxlength="2000" required
                                  :placeholder="i18n.message_placeholder" class="input resize-none py-2.5 text-sm" :class="errors.body && 'input-error'"
                                  @keydown.enter.ctrl.prevent="start()" @keydown.enter.meta.prevent="start()"></textarea>
                        <p x-show="errors.body || errors.file" x-text="(errors.body || errors.file)?.[0]" class="mt-1 text-xs text-danger"></p>
                    </div>
                    <p x-show="error" x-text="error" class="text-xs text-danger"></p>
                    <button type="submit" class="btn btn-primary w-full" :disabled="sending">
                        <span x-text="sending ? i18n.starting : i18n.start"></span>
                        <x-icon name="send" class="size-4" />
                    </button>
                    <p class="text-center text-[11px] text-fg-subtle" x-text="i18n.privacy"></p>
                </form>
            </div>

            {{-- Komposer --}}
            <form x-show="started" x-cloak @submit.prevent="send()" class="border-t border-border p-3">
                <template x-if="file">
                    <div class="mb-2 flex items-center gap-2 rounded-lg bg-surface px-2.5 py-1.5 text-xs">
                        <x-icon name="paperclip" class="size-3.5 shrink-0 text-fg-muted" />
                        <span class="min-w-0 flex-1 truncate" x-text="file.name"></span>
                        <button type="button" class="text-fg-subtle hover:text-danger" @click="file = null" :aria-label="i18n.remove_attachment"><x-icon name="x" class="size-3.5" /></button>
                    </div>
                </template>
                <p x-show="error" x-text="error" class="mb-2 text-xs text-danger"></p>
                <div class="flex items-end gap-2">
                    <label class="btn-icon size-10 shrink-0 cursor-pointer" :title="i18n.attach">
                        <x-icon name="paperclip" class="size-[18px]" />
                        <span class="sr-only" x-text="i18n.attach"></span>
                        <input type="file" class="sr-only" accept="image/jpeg,image/png,image/webp,image/gif,application/pdf" @change="pickFile($event)">
                    </label>
                    <textarea
                        x-ref="composer"
                        x-model="draft"
                        rows="1"
                        maxlength="2000"
                        @keydown="onComposerKeydown($event)"
                        @input="onTyping()"
                        :placeholder="i18n.message_placeholder"
                        :aria-label="i18n.message"
                        class="max-h-36 min-h-10 flex-1 resize-none rounded-xl border border-border-strong bg-card px-3 py-2 text-sm text-fg outline-none placeholder:text-fg-subtle focus:border-accent focus:ring-3 focus:ring-accent/15"
                    ></textarea>
                    <button type="submit" class="inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-accent text-accent-fg transition disabled:opacity-40"
                            :disabled="sending || (!draft.trim() && !file)" :aria-label="i18n.send">
                        <x-icon name="send" class="size-4" />
                    </button>
                </div>
            </form>
        </section>
    </div>
@endif
