<script setup>
import { usePage } from '@inertiajs/vue3';
import FlashToasts from '../components/FlashToasts.vue';

const page = usePage();
</script>

<template>
    <div class="relative isolate flex min-h-dvh items-center justify-center bg-surface px-4 py-12">
        <div class="bg-grid pointer-events-none absolute inset-0 -z-10 opacity-70" aria-hidden="true" />
        <div class="w-full max-w-sm">
            <a :href="page.props.site?.home" class="mb-8 flex justify-center">
                <img v-if="page.props.site?.logo" :src="page.props.site.logo" :alt="page.props.site.name" class="h-8 w-auto" />
                <span v-else class="text-2xl font-bold tracking-[-0.04em]">{{ page.props.site?.name }}<span class="text-accent">.</span></span>
            </a>
            <div class="admin-card p-6 shadow-sm sm:p-8">
                <slot />
            </div>
        </div>
        <FlashToasts />
    </div>
</template>
