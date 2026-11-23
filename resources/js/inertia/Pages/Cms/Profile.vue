<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import FormField from '../../components/FormField.vue';

const props = defineProps({ user: Object });
const form = useForm({ name: props.user.name, email: props.user.email, current_password: '', password: '', password_confirmation: '' });
const save = () => form.put(route('admin.profile.update'), { preserveScroll: true, onSuccess: () => form.reset('current_password', 'password', 'password_confirmation') });
</script>

<template>
    <Head title="Profil" />

    <h1 class="text-2xl font-semibold tracking-tight">Profil</h1>
    <form class="admin-card mt-6 max-w-xl space-y-4 p-5" @submit.prevent="save">
        <FormField v-model="form.name" label="Nama" :error="form.errors.name" required />
        <FormField v-model="form.email" type="email" label="Email login" :error="form.errors.email" required />
        <div class="border-t border-border pt-4">
            <p class="mb-3 text-sm font-medium">Ganti password <span class="font-normal text-fg-muted">(opsional)</span></p>
            <div class="space-y-4">
                <FormField v-model="form.current_password" type="password" label="Password saat ini" autocomplete="current-password" :error="form.errors.current_password" />
                <FormField v-model="form.password" type="password" label="Password baru" autocomplete="new-password" :error="form.errors.password" />
                <FormField v-model="form.password_confirmation" type="password" label="Ulangi password baru" autocomplete="new-password" />
            </div>
        </div>
        <button type="submit" class="admin-btn admin-btn-primary" :disabled="form.processing">Simpan</button>
    </form>
</template>
