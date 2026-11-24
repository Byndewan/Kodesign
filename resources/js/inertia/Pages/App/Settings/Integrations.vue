<script setup>
import { ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import FormField from '../../../components/FormField.vue';
import { dateTime } from '../../../lib/format';
import { confirmDialog } from '../../../lib/confirm';

const props = defineProps({ google: Object });

const form = useForm({ client_id: props.google.client_id ?? '', client_secret: '' });
const save = () => form.put(route('app.integrations.google.save'), { preserveScroll: true, onSuccess: () => form.reset('client_secret') });

const connect = () => router.get(route('app.integrations.google.connect'));
const disconnect = async () => {
    const ok = await confirmDialog({ title: 'Putuskan akun Google?', message: 'Sinkronisasi ke Google Sheets berhenti. Spreadsheet yang sudah ada tetap tersimpan di Drive.', tone: 'danger', icon: 'cloud', confirmText: 'Putuskan' });
    if (ok) router.delete(route('app.integrations.google.disconnect'));
};
const syncAll = () => router.post(route('app.integrations.google.sync-all'), {}, { preserveScroll: true });

const copied = ref(false);
const copyRedirect = async () => {
    await navigator.clipboard.writeText(props.google.redirect_uri);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
};
</script>

<template>
    <Head title="Integrasi" />
    <h1 class="text-2xl font-semibold tracking-tight">Integrasi</h1>
    <p class="mt-1 text-sm text-fg-muted">Hubungkan layanan luar. Kredensial disimpan terenkripsi.</p>

    <section class="admin-card mt-6 overflow-hidden">
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-border p-5">
            <div class="flex items-center gap-3">
                <span class="inline-flex size-10 items-center justify-center rounded-lg bg-success/12 text-success"><AppIcon name="table" /></span>
                <div>
                    <h2 class="font-semibold">Google Sheets</h2>
                    <p class="text-sm text-fg-muted">Spreadsheet progress & permintaan otomatis per project, bisa dibuka klien.</p>
                </div>
            </div>
            <span v-if="google.connected" class="rounded-full bg-success/12 px-2.5 py-1 text-xs font-semibold text-success">Terhubung · {{ google.email }}</span>
            <span v-else class="rounded-full bg-surface-2 px-2.5 py-1 text-xs font-semibold text-fg-muted">Belum terhubung</span>
        </header>

        <div class="grid grid-cols-1 gap-6 p-5 lg:grid-cols-2">
            <div>
                <h3 class="text-sm font-semibold">Langkah penyiapan (sekali saja)</h3>
                <ol class="mt-3 list-decimal space-y-2 pl-5 text-sm text-fg-muted">
                    <li>Buka <a href="https://console.cloud.google.com/" target="_blank" rel="noopener" class="text-accent hover:underline">Google Cloud Console</a> dengan akun Google codevas, lalu buat project baru.</li>
                    <li>Di <strong>APIs & Services → Library</strong>, aktifkan <strong>Google Sheets API</strong> dan <strong>Google Drive API</strong>.</li>
                    <li>Di <strong>OAuth consent screen</strong>: pilih <em>External</em>, isi nama aplikasi & email, tambahkan scope <code class="rounded bg-surface-2 px-1">drive.file</code>, lalu <strong>Publish app</strong> (agar koneksi tidak kedaluwarsa).</li>
                    <li>Di <strong>Credentials → Create credentials → OAuth client ID</strong>: tipe <em>Web application</em>, lalu isi <em>Authorized redirect URI</em> dengan:
                        <div class="mt-1.5 flex items-center gap-2">
                            <code class="min-w-0 flex-1 truncate rounded bg-surface-2 px-2 py-1 text-xs text-fg">{{ google.redirect_uri }}</code>
                            <button type="button" class="admin-btn admin-btn-secondary h-7 px-2 text-xs" @click="copyRedirect">{{ copied ? 'Tersalin' : 'Salin' }}</button>
                        </div>
                    </li>
                    <li>Salin <strong>Client ID</strong> & <strong>Client Secret</strong> ke form di samping, simpan, lalu klik <strong>Hubungkan akun Google</strong>.</li>
                </ol>
                <p class="mt-3 text-xs text-fg-subtle">Izin yang diminta hanya untuk file yang dibuat sistem ini — bukan seluruh Google Drive kamu.</p>
            </div>

            <div class="space-y-4">
                <form class="space-y-4" @submit.prevent="save">
                    <FormField v-model="form.client_id" label="Client ID" placeholder="xxxx.apps.googleusercontent.com" :error="form.errors.client_id" />
                    <FormField v-model="form.client_secret" type="password" label="Client Secret" :placeholder="google.has_secret ? '•••••••• (tersimpan — isi untuk mengganti)' : ''" :error="form.errors.client_secret" autocomplete="off" />
                    <button type="submit" class="admin-btn admin-btn-secondary" :disabled="form.processing">Simpan kredensial</button>
                </form>

                <div class="border-t border-border pt-4">
                    <template v-if="google.connected">
                        <p class="text-sm text-fg-muted">Terhubung sejak {{ dateTime(google.connected_at) }}. {{ google.synced }} dari {{ google.projects }} project sudah punya spreadsheet<template v-if="google.errors">, <span class="text-danger">{{ google.errors }} gagal</span></template>.</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <button type="button" class="admin-btn admin-btn-primary" @click="syncAll"><AppIcon name="refresh" class="size-4" /> Buat & sinkronkan semua</button>
                            <button type="button" class="admin-btn admin-btn-danger" @click="disconnect">Putuskan</button>
                        </div>
                        <p class="mt-2 text-xs text-fg-subtle">Sinkronisasi berjalan di background (queue worker harus aktif).</p>
                    </template>
                    <button v-else type="button" class="admin-btn admin-btn-accent" :disabled="!google.client_id || !google.has_secret" @click="connect">
                        <AppIcon name="link" class="size-4" /> Hubungkan akun Google
                    </button>
                </div>
            </div>
        </div>
    </section>

    <section class="admin-card mt-4 p-5">
        <div class="flex items-center gap-3">
            <span class="inline-flex size-10 items-center justify-center rounded-lg bg-info/12 text-info"><AppIcon name="kanban" /></span>
            <div>
                <h2 class="font-semibold">Trello</h2>
                <p class="text-sm text-fg-muted">Cukup tempel link board Trello di setiap project (tab Ringkasan). Klien melihatnya sebagai tombol "Buka Trello" di portal.</p>
            </div>
        </div>
    </section>
</template>
