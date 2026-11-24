// Dialog konfirmasi global (pengganti window.confirm/prompt). Dirender sekali oleh ConfirmDialog.vue.
//
//   if (!(await confirmDialog({ title: 'Terbitkan invoice?', details: [...], acknowledge: 'Saya sudah cek' }))) return;
//   const reason = await confirmDialog({ title: 'Balik jurnal?', input: { label: 'Alasan', required: true } });
//
// Hasil: false bila dibatalkan; true bila disetujui; string bila memakai `input`.
import { reactive } from 'vue';

export const confirmState = reactive({ open: false, options: {}, resolve: null });

/**
 * @param {{
 *   title: string, message?: string, tone?: 'accent'|'danger'|'warning', icon?: string,
 *   details?: Array<{label: string, value: string|number, strong?: boolean}|false|null>,
 *   notes?: Array<string|false|null>, notesTitle?: string, acknowledge?: string,
 *   input?: {label: string, placeholder?: string, required?: boolean, match?: string, multiline?: boolean, value?: string},
 *   confirmText?: string, cancelText?: string,
 * }} options
 * @returns {Promise<boolean|string>}
 */
export function confirmDialog(options) {
    // Dialog sebelumnya (bila ada) dianggap dibatalkan.
    confirmState.resolve?.(false);

    return new Promise((resolve) => {
        confirmState.options = {
            tone: 'accent',
            ...options,
            details: (options.details ?? []).filter(Boolean),
            notes: (options.notes ?? []).filter(Boolean),
        };
        confirmState.resolve = resolve;
        confirmState.open = true;
    });
}

export function settleConfirm(value) {
    const resolve = confirmState.resolve;
    confirmState.open = false;
    confirmState.resolve = null;
    resolve?.(value);
}
