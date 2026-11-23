<script setup>
import { computed, ref } from 'vue';
import AppIcon from '../AppIcon.vue';

const model = defineModel({ type: [String, null], default: null });
const props = defineProps({ options: { type: Array, required: true } });

const open = ref(false);
const q = ref('');
const filtered = computed(() => props.options.filter((o) => !q.value || o.label.toLowerCase().includes(q.value.toLowerCase()) || o.value.includes(q.value.toLowerCase())));
const current = computed(() => props.options.find((o) => o.value === model.value));
const choose = (value) => {
    model.value = value;
    open.value = false;
};
</script>

<template>
    <div class="relative">
        <button type="button" class="admin-input flex items-center gap-2 text-left" :aria-expanded="open" @click="open = !open">
            <AppIcon v-if="model" :name="model" class="size-4" />
            <span class="flex-1 truncate">{{ current?.label ?? 'Pilih ikon' }}</span>
            <AppIcon name="chevron-down" class="size-4 text-fg-subtle" />
        </button>
        <div v-if="open" class="absolute z-20 mt-1 w-full min-w-64 rounded-xl border border-border bg-card p-2 shadow-lg" @keydown.esc="open = false">
            <input v-model="q" type="search" placeholder="Cari ikon…" class="admin-input mb-2 h-8 text-sm" />
            <div class="grid max-h-56 grid-cols-6 gap-1 overflow-y-auto">
                <button v-for="o in filtered" :key="o.value" type="button" :title="o.label" class="flex aspect-square items-center justify-center rounded-lg transition hover:bg-surface"
                        :class="{ 'bg-accent-soft text-accent': o.value === model }" @click="choose(o.value)">
                    <AppIcon :name="o.value" class="size-5" />
                </button>
            </div>
        </div>
    </div>
</template>
