<script setup>
// Form dari skema Field PHP. Field multi-bahasa memakai satu pilihan bahasa bersama (provide/inject "schemaLocale").
import { computed, inject } from 'vue';
import SchemaField from './SchemaField.vue';
import LocaleTabs from './LocaleTabs.vue';
import { ensureShape, isVisible, useSchemaLocale } from './schema.js';

const props = defineProps({
    fields: { type: Array, required: true },
    modelValue: { type: Object, required: true },
    errors: { type: Object, default: () => ({}) },
    prefix: { type: String, default: '' }, // mis. "content" → error "content.title.id"
    tabs: { type: Boolean, default: true }, // tampilkan tab bahasa bila form ini pemilik pilihan bahasa
});

// Pakai pilihan bahasa milik halaman/form induk; bila belum ada, form ini menjadi pemiliknya.
const owner = !inject('schemaLocale', null);
if (owner) useSchemaLocale();

ensureShape(props.fields, props.modelValue);

const hasTranslatable = computed(() => {
    const walk = (fields) => fields.some((f) => f.translatable || walk(f.fields ?? []));
    return walk(props.fields);
});
</script>

<template>
    <div>
        <LocaleTabs v-if="owner && tabs && hasTranslatable" :errors="errors" class="mb-4" />
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <template v-for="field in fields" :key="field.name">
                <SchemaField v-if="isVisible(field, modelValue)" v-model="modelValue[field.name]" :field="field" :errors="errors"
                             :path="prefix ? `${prefix}.${field.name}` : field.name" :class="field.width === 'half' ? '' : 'sm:col-span-2'" />
            </template>
        </div>
    </div>
</template>
