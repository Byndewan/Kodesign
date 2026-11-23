<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import FormField from '../../../components/FormField.vue';
import { t } from '../../../lib/i18n';

const props = defineProps({ token: String, email: String });
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
const submit = () => form.post(route('portal.password.store'), { onFinish: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <Head :title="t('auth.reset_title')" />
    <h1 class="text-xl font-semibold tracking-tight">{{ t('auth.reset_title') }}</h1>
    <form class="mt-6 space-y-4" @submit.prevent="submit">
        <FormField v-model="form.email" :label="t('auth.email')" type="email" autocomplete="username" :error="form.errors.email" required />
        <FormField v-model="form.password" :label="t('auth.new_password')" type="password" autocomplete="new-password" :error="form.errors.password" required />
        <FormField v-model="form.password_confirmation" :label="t('auth.confirm_password')" type="password" autocomplete="new-password" required />
        <button type="submit" class="admin-btn admin-btn-accent h-10 w-full" :disabled="form.processing">{{ t('auth.save_password') }}</button>
    </form>
</template>
