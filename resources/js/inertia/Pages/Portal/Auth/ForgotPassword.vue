<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import FormField from '../../../components/FormField.vue';
import { t } from '../../../lib/i18n';

const form = useForm({ email: '' });
const submit = () => form.post(route('portal.password.email'));
</script>

<template>
    <Head :title="t('auth.forgot_title')" />
    <h1 class="text-xl font-semibold tracking-tight">{{ t('auth.forgot_title') }}</h1>
    <p class="mt-1 text-sm text-fg-muted">{{ t('auth.forgot_text') }}</p>

    <form class="mt-6 space-y-4" @submit.prevent="submit">
        <FormField v-model="form.email" :label="t('auth.email')" type="email" autocomplete="email" :error="form.errors.email" required />
        <button type="submit" class="admin-btn admin-btn-accent h-10 w-full" :disabled="form.processing">{{ t('auth.send_link') }}</button>
    </form>
    <Link :href="route('portal.login')" class="mt-5 block text-center text-sm text-fg-muted hover:text-fg">← {{ t('auth.back_to_login') }}</Link>
</template>
