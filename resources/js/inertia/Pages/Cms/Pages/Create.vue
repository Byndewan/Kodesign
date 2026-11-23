<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import SchemaForm from '../../../components/schema/SchemaForm.vue';
import LocaleTabs from '../../../components/schema/LocaleTabs.vue';
import { useSchemaLocale } from '../../../components/schema/schema.js';

const props = defineProps({ fields: Array, seoFields: Array, values: Object });
useSchemaLocale();
const form = useForm(JSON.parse(JSON.stringify(props.values)));
const save = () => form.post(route('admin.pages.store'));
</script>

<template>
    <Head title="Halaman baru" />

    <Link :href="route('admin.pages.index')" class="inline-flex items-center gap-1.5 text-sm text-fg-muted hover:text-fg"><AppIcon name="arrow-left" class="size-4" /> Halaman</Link>
    <h1 class="mt-3 text-2xl font-semibold tracking-tight">Halaman baru</h1>

    <form class="mt-6 max-w-3xl space-y-6" @submit.prevent="save">
        <section class="admin-card p-5">
            <LocaleTabs :errors="form.errors" class="mb-4" />
            <SchemaForm v-model="form" :fields="fields" :errors="form.errors" />
        </section>
        <section class="admin-card p-5">
            <h2 class="mb-4 font-semibold">SEO</h2>
            <SchemaForm v-model="form" :fields="seoFields" :errors="form.errors" />
        </section>
        <button type="submit" class="admin-btn admin-btn-primary" :disabled="form.processing">Buat halaman & tambah section</button>
    </form>
</template>
