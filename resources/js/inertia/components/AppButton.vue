<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import AppIcon from './AppIcon.vue';

const props = defineProps({
    href: { type: String, default: null },
    variant: { type: String, default: 'secondary' }, // primary | accent | secondary | ghost | danger
    size: { type: String, default: 'md' }, // sm | md
    icon: { type: String, default: null },
    type: { type: String, default: 'button' },
    loading: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
    external: { type: Boolean, default: false },
});

const classes = computed(() => [
    'admin-btn',
    {
        primary: 'admin-btn-primary',
        accent: 'admin-btn-accent',
        secondary: 'admin-btn-secondary',
        ghost: 'admin-btn-ghost',
        danger: 'admin-btn-danger',
    }[props.variant],
    props.size === 'sm' ? 'h-8 px-2.5 text-xs' : '',
]);
</script>

<template>
    <a v-if="href && external" :href="href" target="_blank" rel="noopener" :class="classes">
        <AppIcon v-if="icon" :name="icon" class="size-4" />
        <slot />
    </a>
    <Link v-else-if="href" :href="href" prefetch :class="classes">
        <AppIcon v-if="icon" :name="icon" class="size-4" />
        <slot />
    </Link>
    <button v-else :type="type" :class="classes" :disabled="disabled || loading">
        <svg v-if="loading" class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
            <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" opacity=".25" />
            <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
        </svg>
        <AppIcon v-else-if="icon" :name="icon" class="size-4" />
        <slot />
    </button>
</template>
