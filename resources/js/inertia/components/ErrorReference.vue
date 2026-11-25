<script setup>
// Kode referensi error teknis + tombol salin / WhatsApp tim / detail (khusus developer).
// Label & tautan disiapkan server (ErrorResponder::reference) sesuai bahasa pengguna.
import { ref } from 'vue';
import AppIcon from './AppIcon.vue';

const props = defineProps({
    reference: { type: Object, required: true },
    large: { type: Boolean, default: false },
});

const copied = ref(false);
const copy = async () => {
    try {
        await navigator.clipboard.writeText(props.reference.code);
    } catch {
        // Browser lama / tanpa izin clipboard: pilih teks agar bisa disalin manual.
        const range = document.createRange();
        range.selectNodeContents(document.getElementById(`err-${props.reference.code}`));
        window.getSelection()?.removeAllRanges();
        window.getSelection()?.addRange(range);
    }
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
};
</script>

<template>
    <div>
        <p class="text-xs font-medium tracking-wide text-fg-subtle uppercase">{{ reference.labels.code }}</p>
        <div class="mt-1.5 flex flex-wrap items-center gap-2">
            <code :id="`err-${reference.code}`" :class="['rounded-lg border border-border bg-surface px-3 py-1.5 font-mono font-semibold tracking-wider text-fg select-all', large ? 'text-xl' : 'text-base']">{{ reference.code }}</code>
            <button type="button" class="admin-btn admin-btn-secondary h-8 px-2.5 text-xs" @click="copy">
                <AppIcon :name="copied ? 'check' : 'copy'" class="size-3.5" /> {{ copied ? reference.labels.copied : reference.labels.copy }}
            </button>
        </div>
        <div v-if="reference.whatsapp_url || reference.details_url" class="mt-3 flex flex-wrap gap-2">
            <a v-if="reference.whatsapp_url" :href="reference.whatsapp_url" target="_blank" rel="noopener" class="admin-btn h-9 bg-[#25D366] text-white hover:brightness-105">
                <AppIcon name="whatsapp" class="size-4" /> {{ reference.labels.whatsapp }}
            </a>
            <a v-if="reference.details_url" :href="reference.details_url" class="admin-btn admin-btn-ghost h-9">
                <AppIcon name="code" class="size-4" /> {{ reference.labels.details }}
            </a>
        </div>
    </div>
</template>
