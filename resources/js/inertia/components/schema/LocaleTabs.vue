<script setup>
// Tab bahasa konten. Halaman dengan beberapa SchemaForm memanggil useSchemaLocale() lalu memasang komponen ini sekali.
import { computed, inject } from 'vue';
import { usePage } from '@inertiajs/vue3';

const props = defineProps({ errors: { type: Object, default: () => ({}) } });
const page = usePage();
const locale = inject('schemaLocale');
const locales = computed(() => page.props.cms?.locales ?? [{ code: 'id', name: 'Indonesia' }]);
const defaultLocale = computed(() => page.props.cms?.defaultLocale ?? 'id');
const hasError = (code) => Object.keys(props.errors).some((key) => key.endsWith(`.${code}`));
</script>

<template>
    <div v-if="locales.length > 1" class="flex items-center gap-1 rounded-lg bg-surface p-1 text-sm sm:w-fit" role="tablist" aria-label="Bahasa konten">
        <button v-for="l in locales" :key="l.code" type="button" role="tab" :aria-selected="locale === l.code"
                class="relative rounded-md px-3 py-1.5 font-medium transition" :class="locale === l.code ? 'bg-card shadow-sm' : 'text-fg-muted hover:text-fg'"
                @click="locale = l.code">
            {{ l.name }}<span v-if="l.code === defaultLocale" class="ml-1 text-[10px] text-fg-subtle">utama</span>
            <span v-if="hasError(l.code)" class="absolute top-1 right-1 size-1.5 rounded-full bg-danger" />
        </button>
    </div>
</template>
