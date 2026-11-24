<script setup>
// Dialog konfirmasi global ala "sweet alert". Dipanggil lewat confirmDialog() di lib/confirm.js.
import { computed, nextTick, ref, watch } from 'vue';
import AppIcon from './AppIcon.vue';
import { confirmState, settleConfirm } from '../lib/confirm';
import { t } from '../lib/i18n';

const opts = computed(() => confirmState.options);
const checked = ref(false);
const text = ref('');
const confirmBtn = ref(null);
const cancelBtn = ref(null);
const inputEl = ref(null);

// Teks tombol bawaan: portal klien ikut bahasa klien, panel tim berbahasa Indonesia.
const label = (key, fallback) => {
    const value = t(`dialog.${key}`);
    return value === `dialog.${key}` ? fallback : value;
};

const tone = computed(() => ({
    accent: { ring: 'bg-accent/10 text-accent', button: 'admin-btn-accent', icon: 'check-circle' },
    warning: { ring: 'bg-warning/15 text-warning', button: 'admin-btn-primary', icon: 'alert' },
    danger: { ring: 'bg-danger/10 text-danger', button: 'admin-btn-danger-solid', icon: 'trash' },
})[opts.value.tone] ?? { ring: 'bg-accent/10 text-accent', button: 'admin-btn-accent', icon: 'check-circle' });

const inputValid = computed(() => {
    const input = opts.value.input;
    if (!input) return true;
    const value = text.value.trim();
    if (input.match !== undefined) return value === input.match;
    return !input.required || value !== '';
});
const canConfirm = computed(() => (!opts.value.acknowledge || checked.value) && inputValid.value);

const cancel = () => settleConfirm(false);
const confirm = () => {
    if (!canConfirm.value) return;
    settleConfirm(opts.value.input ? text.value.trim() : true);
};

// Fase capture + stop: Esc hanya menutup dialog ini, bukan modal di bawahnya (mis. form pembayaran).
const onKey = (event) => {
    if (event.key !== 'Escape') return;
    event.stopImmediatePropagation();
    cancel();
};

watch(
    () => confirmState.open,
    async (open) => {
        if (open) {
            checked.value = false;
            text.value = opts.value.input?.value ?? '';
            window.addEventListener('keydown', onKey, true);
            await nextTick();
            // Aksi berbahaya: fokus awal di "Batal" agar Enter tidak langsung menghapus.
            (inputEl.value ?? (opts.value.tone === 'danger' ? cancelBtn.value : confirmBtn.value))?.focus();
        } else {
            window.removeEventListener('keydown', onKey, true);
        }
    },
);
</script>

<template>
    <Teleport to="body">
        <Transition enter-active-class="transition duration-150" enter-from-class="opacity-0" leave-active-class="transition duration-100" leave-to-class="opacity-0">
            <div v-if="confirmState.open" class="fixed inset-0 z-[90] flex items-end justify-center bg-black/50 sm:items-center sm:p-4" @mousedown.self="cancel">
                <div class="flex max-h-[92dvh] w-full max-w-md flex-col overflow-hidden rounded-t-2xl bg-bg shadow-2xl sm:rounded-2xl" role="alertdialog" aria-modal="true" aria-labelledby="confirm-title">
                    <form class="flex min-h-0 flex-col" @submit.prevent="confirm">
                        <!-- Isi bisa di-scroll; tombol tetap terlihat di bawah (penting di layar HP). -->
                        <div class="min-h-0 overflow-y-auto px-6 pt-7 pb-2 text-center">
                            <span :class="['mx-auto flex size-14 items-center justify-center rounded-full', tone.ring]">
                                <AppIcon :name="opts.icon || tone.icon" class="size-7" />
                            </span>
                            <h2 id="confirm-title" class="mt-4 text-lg font-semibold text-balance">{{ opts.title }}</h2>
                            <p v-if="opts.message" class="mt-1.5 text-sm text-pretty text-fg-muted">{{ opts.message }}</p>

                            <dl v-if="opts.details.length" class="mt-5 divide-y divide-border rounded-xl border border-border bg-surface/60 text-left text-sm">
                                <div v-for="(row, i) in opts.details" :key="i" class="flex items-start justify-between gap-4 px-4 py-2.5">
                                    <dt class="shrink-0 text-fg-muted">{{ row.label }}</dt>
                                    <dd :class="['min-w-0 text-right break-words tabular-nums', row.strong ? 'text-base font-semibold' : 'font-medium']">{{ row.value }}</dd>
                                </div>
                            </dl>

                            <div v-if="opts.notes.length" class="mt-4 text-left text-sm">
                                <p v-if="opts.notesTitle" class="mb-1.5 font-medium">{{ opts.notesTitle }}</p>
                                <ul class="space-y-1.5 text-fg-muted">
                                    <li v-for="(note, i) in opts.notes" :key="i" class="flex gap-2"><span class="mt-2 size-1.5 shrink-0 rounded-full bg-fg-subtle" />{{ note }}</li>
                                </ul>
                            </div>

                            <label v-if="opts.input" class="mt-5 block text-left">
                                <span class="admin-label">{{ opts.input.label }}<span v-if="opts.input.required || opts.input.match !== undefined" class="text-danger">*</span></span>
                                <textarea v-if="opts.input.multiline" ref="inputEl" v-model="text" rows="3" class="admin-input" :placeholder="opts.input.placeholder" />
                                <input v-else ref="inputEl" v-model="text" type="text" class="admin-input" :placeholder="opts.input.placeholder" autocomplete="off" />
                            </label>

                            <label v-if="opts.acknowledge" class="mt-5 flex cursor-pointer items-start gap-3 rounded-xl border border-border p-3 text-left text-sm">
                                <input v-model="checked" type="checkbox" class="mt-0.5 size-4 shrink-0 accent-[var(--color-accent)]" />
                                <span>{{ opts.acknowledge }}</span>
                            </label>
                        </div>
                        <div class="flex flex-col-reverse gap-2 px-6 pt-4 pb-[max(1.25rem,env(safe-area-inset-bottom))] sm:flex-row sm:justify-center">
                            <button ref="cancelBtn" type="button" class="admin-btn admin-btn-ghost sm:min-w-32" @click="cancel">{{ opts.cancelText || label('cancel', 'Batal') }}</button>
                            <button ref="confirmBtn" type="submit" :class="['admin-btn sm:min-w-32', tone.button]" :disabled="!canConfirm">{{ opts.confirmText || label('confirm', 'Ya, lanjutkan') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
