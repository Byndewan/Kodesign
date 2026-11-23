<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import FormField from '../../../components/FormField.vue';
import { t } from '../../../lib/i18n';

const props = defineProps({ client: Object, action: String });
const form = useForm({ password: '', password_confirmation: '' });
const submit = () => form.post(props.action, { onFinish: () => form.reset() });
</script>

<template>
    <Head :title="t('auth.activate_title')" />
    <h1 class="text-xl font-semibold tracking-tight">{{ t('auth.activate_title') }}</h1>
    <p class="mt-1 text-sm text-fg-muted">{{ t('auth.activate_text', { name: client.name }) }}</p>

    <form class="mt-6 space-y-4" @submit.prevent="submit">
        <div>
            <span class="admin-label">{{ t('auth.email') }}</span>
            <p class="admin-input bg-surface text-fg-muted">{{ client.email }}</p>
        </div>
        <FormField v-model="form.password" :label="t('auth.new_password')" type="password" autocomplete="new-password" :error="form.errors.password" required />
        <FormField v-model="form.password_confirmation" :label="t('auth.confirm_password')" type="password" autocomplete="new-password" required />
        <button type="submit" class="admin-btn admin-btn-accent h-10 w-full" :disabled="form.processing">{{ t('auth.activate') }}</button>
    </form>
</template>
