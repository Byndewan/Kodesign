<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import FormField from '../../../components/FormField.vue';
import { t } from '../../../lib/i18n';

const form = useForm({ email: '', password: '', remember: true });
const submit = () => form.post(route('portal.login.store'), { onFinish: () => form.reset('password') });
</script>

<template>
    <Head :title="t('auth.login')" />
    <h1 class="text-xl font-semibold tracking-tight">{{ t('auth.title') }}</h1>
    <p class="mt-1 text-sm text-fg-muted">{{ t('auth.subtitle') }}</p>

    <form class="mt-6 space-y-4" @submit.prevent="submit">
        <FormField v-model="form.email" :label="t('auth.email')" type="email" autocomplete="username" :error="form.errors.email" required />
        <FormField v-model="form.password" :label="t('auth.password')" type="password" autocomplete="current-password" :error="form.errors.password" required />
        <div class="flex items-center justify-between gap-3">
            <label class="flex items-center gap-2 text-sm text-fg-muted">
                <input v-model="form.remember" type="checkbox" class="size-4 rounded accent-[var(--color-accent)]" />
                {{ t('auth.remember') }}
            </label>
            <Link :href="route('portal.password.request')" class="text-sm text-fg-muted hover:text-fg">{{ t('auth.forgot') }}</Link>
        </div>
        <button type="submit" class="admin-btn admin-btn-accent h-10 w-full" :disabled="form.processing">{{ t('auth.login') }}</button>
    </form>
</template>
