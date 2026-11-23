<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppIcon from '../../components/AppIcon.vue';
import SchemaForm from '../../components/schema/SchemaForm.vue';

const props = defineProps({ group: String, groups: Array, fields: Array, values: Object });
const form = useForm({ values: JSON.parse(JSON.stringify(props.values)) });
const save = () => form.put(route('admin.settings.update', props.group), { preserveScroll: true });
</script>

<template>
    <Head title="Pengaturan situs" />

    <h1 class="text-2xl font-semibold tracking-tight">Pengaturan situs</h1>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-4">
        <nav class="flex gap-1 overflow-x-auto lg:flex-col" aria-label="Kelompok pengaturan">
            <Link v-for="g in groups" :key="g.key" :href="route('admin.settings.edit', g.key)" preserve-scroll
                  class="flex shrink-0 items-start gap-3 rounded-lg px-3 py-2 text-sm transition" :class="g.key === group ? 'bg-surface font-medium text-fg' : 'text-fg-muted hover:bg-surface hover:text-fg'">
                <AppIcon :name="g.icon" class="mt-0.5 size-4 shrink-0" />
                <span><span class="block">{{ g.label }}</span><span v-if="g.description" class="hidden text-xs font-normal text-fg-subtle lg:block">{{ g.description }}</span></span>
            </Link>
        </nav>
        <form :key="group" class="admin-card p-5 lg:col-span-3" @submit.prevent="save">
            <SchemaForm v-model="form.values" :fields="fields" :errors="form.errors" prefix="values" />
            <div class="mt-6 flex items-center gap-3 border-t border-border pt-4">
                <button type="submit" class="admin-btn admin-btn-primary" :disabled="form.processing || !form.isDirty">Simpan</button>
                <span v-if="form.isDirty" class="text-xs text-warning">Ada perubahan yang belum disimpan.</span>
            </div>
        </form>
    </div>
</template>
