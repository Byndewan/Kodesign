<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import FormField from '../../components/FormField.vue';
import { t } from '../../lib/i18n';

const props = defineProps({ client: Object });

const profile = useForm({
    name: props.client.name,
    company: props.client.company ?? '',
    phone: props.client.phone ?? '',
    locale: props.client.locale,
});

const password = useForm({ current_password: '', password: '', password_confirmation: '' });

const saveProfile = () => profile.put(route('portal.profile.update'), { preserveScroll: true });
const savePassword = () => password.put(route('portal.profile.password'), { preserveScroll: true, onSuccess: () => password.reset() });
</script>

<template>
    <Head :title="t('profile.title')" />
    <h1 class="text-2xl font-semibold tracking-tight">{{ t('profile.title') }}</h1>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
        <form class="admin-card space-y-4 p-5" @submit.prevent="saveProfile">
            <FormField v-model="profile.name" :label="t('profile.name')" :error="profile.errors.name" required />
            <div>
                <span class="admin-label">{{ t('auth.email') }}</span>
                <p class="admin-input bg-surface text-fg-muted">{{ client.email }}</p>
            </div>
            <FormField v-model="profile.company" :label="t('profile.company')" :error="profile.errors.company" />
            <FormField v-model="profile.phone" :label="t('profile.phone')" type="tel" :error="profile.errors.phone" />
            <FormField v-model="profile.locale" type="select" :label="t('profile.language')" :options="[{ value: 'id', label: 'Bahasa Indonesia' }, { value: 'en', label: 'English' }]" />
            <button type="submit" class="admin-btn admin-btn-primary" :disabled="profile.processing">{{ t('profile.save') }}</button>
        </form>

        <form class="admin-card space-y-4 p-5" @submit.prevent="savePassword">
            <h2 class="font-semibold">{{ t('profile.password_title') }}</h2>
            <FormField v-model="password.current_password" :label="t('profile.current_password')" type="password" autocomplete="current-password" :error="password.errors.current_password" required />
            <FormField v-model="password.password" :label="t('auth.new_password')" type="password" autocomplete="new-password" :error="password.errors.password" required />
            <FormField v-model="password.password_confirmation" :label="t('auth.confirm_password')" type="password" autocomplete="new-password" required />
            <button type="submit" class="admin-btn admin-btn-primary" :disabled="password.processing">{{ t('auth.save_password') }}</button>
        </form>
    </div>
</template>
