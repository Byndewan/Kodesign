<script setup>
// Pengingat: masih ada error belum ditangani yang tidak muncul di periode yang sedang dipilih.
import { Link } from '@inertiajs/vue3';
import AppIcon from './AppIcon.vue';

defineProps({ count: { type: Number, default: 0 } });
</script>

<template>
    <div v-if="count" class="flex flex-col gap-2 rounded-xl border border-warning/40 bg-warning/10 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
        <p class="flex items-center gap-2"><AppIcon name="alert" class="size-4 shrink-0 text-warning" /> Masih ada <strong class="tabular-nums">{{ count }}</strong> error belum ditangani di luar periode ini.</p>
        <Link :href="route('app.developer.errors.index', { status: 'open', period: 'all' })" class="shrink-0 text-sm font-medium text-accent hover:underline">Lihat semua</Link>
    </div>
</template>
