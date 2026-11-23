<script setup>
import icons from '../icons.json';

const props = defineProps({
    name: { type: String, required: true },
    stroke: { type: [Number, String], default: 1.75 },
});
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        :stroke-width="stroke"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
        focusable="false"
        class="size-5 shrink-0"
        v-html="icons[props.name] ?? icons.sparkles"
    />
</template>
