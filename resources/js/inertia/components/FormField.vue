<script setup>
// Input serbaguna: text / email / number / date / password / textarea / select / money.
import { computed, useId } from 'vue';
import { money } from '../lib/format';

const model = defineModel({ type: [String, Number, null], default: '' });

const props = defineProps({
    label: { type: String, default: '' },
    type: { type: String, default: 'text' },
    error: { type: String, default: '' },
    hint: { type: String, default: '' },
    placeholder: { type: String, default: '' },
    options: { type: Array, default: () => [] }, // [{ value, label }]
    rows: { type: Number, default: 3 },
    required: { type: Boolean, default: false },
    min: { type: [Number, String], default: undefined },
    max: { type: [Number, String], default: undefined },
    maxlength: { type: [Number, String], default: undefined },
    autocomplete: { type: String, default: undefined },
    emptyOption: { type: String, default: null },
});

const id = useId();

// Input uang: tampil "15.000.000", tersimpan sebagai angka.
const moneyText = computed({
    get: () => (model.value === null || model.value === '' ? '' : Number(model.value).toLocaleString('id-ID')),
    set: (text) => {
        const digits = String(text).replace(/\D/g, '');
        model.value = digits === '' ? null : Math.min(Number(digits), 999999999999);
    },
});
</script>

<template>
    <div class="min-w-0">
        <label v-if="label" :for="id" class="admin-label">
            {{ label }}<span v-if="required" class="text-danger" aria-hidden="true">*</span>
        </label>

        <textarea
            v-if="type === 'textarea'"
            :id="id"
            v-model="model"
            :rows="rows"
            :placeholder="placeholder"
            :maxlength="maxlength"
            :class="['admin-input resize-y', { 'admin-input-error': error }]"
        />

        <select v-else-if="type === 'select'" :id="id" v-model="model" :class="['admin-input pr-8', { 'admin-input-error': error }]">
            <option v-if="emptyOption !== null" :value="null">{{ emptyOption }}</option>
            <option v-for="option in options" :key="option.value" :value="option.value">{{ option.label }}</option>
        </select>

        <div v-else-if="type === 'money'" class="relative">
            <span class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm text-fg-subtle">Rp</span>
            <input :id="id" v-model="moneyText" inputmode="numeric" :placeholder="placeholder || '0'" :class="['admin-input pl-9 tabular-nums', { 'admin-input-error': error }]" />
        </div>

        <input
            v-else
            :id="id"
            v-model="model"
            :type="type"
            :placeholder="placeholder"
            :min="min"
            :max="max"
            :maxlength="maxlength"
            :autocomplete="autocomplete"
            :class="['admin-input', { 'admin-input-error': error }]"
        />

        <p v-if="error" class="mt-1.5 text-[13px] text-danger">{{ error }}</p>
        <p v-else-if="hint" class="mt-1.5 text-xs text-fg-subtle">{{ type === 'money' && model ? money(model) : hint }}</p>
    </div>
</template>
