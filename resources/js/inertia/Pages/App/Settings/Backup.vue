<script setup>
import { computed, onBeforeUnmount, onMounted } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import EmptyState from '../../../components/EmptyState.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import { bytes, dateTime, relative } from '../../../lib/format';
import { confirmDialog } from '../../../lib/confirm';
import { listen, reloadSoon } from '../../../lib/realtime';

const props = defineProps({
    drive: Object,
    problems: Array,
    schedule: Object,
    last: Object,
    pending: Boolean,
    verifyPending: Boolean,
    backups: Array,
});

const visit = { preserveScroll: true };
const tone = { requested: 'info', running: 'info', success: 'success', failed: 'danger' };
const sameAsSheets = computed(() => props.drive.connected && props.drive.sheets_email && props.drive.sheets_email === props.drive.email);
const stale = computed(() => !props.last || Date.now() - new Date(props.last.at).getTime() > 26 * 3600 * 1000);

const connect = () => router.get(route('app.backups.connect'));
const disconnect = async () => {
    const ok = await confirmDialog({
        title: 'Putuskan akun Google backup?',
        message: 'Backup otomatis berhenti sampai akun dihubungkan lagi. File backup yang sudah ada tetap di Google Drive.',
        tone: 'danger',
        icon: 'cloud',
        confirmText: 'Putuskan',
    });
    if (ok) router.delete(route('app.backups.disconnect'), visit);
};
const runNow = () => router.post(route('app.backups.run'), {}, visit);
const verifyNow = () => router.post(route('app.backups.verify'), {}, visit);

// Status backup ikut berubah tanpa reload (backup berjalan di proses cron).
let stop = () => {};
let poll = null;
onMounted(() => {
    stop = listen('admin', '.admin.changed', (e) => e?.source === 'backups' && reloadSoon(['backups', 'last', 'pending', 'verifyPending']));
    poll = setInterval(() => (props.pending || props.verifyPending) && router.reload({ only: ['backups', 'last', 'pending', 'verifyPending'] }), 15000);
});
onBeforeUnmount(() => {
    stop();
    clearInterval(poll);
});
</script>

<template>
    <Head title="Backup" />
    <h1 class="text-2xl font-semibold tracking-tight">Backup</h1>
    <p class="mt-1 text-sm text-fg-muted">Database dan semua file (bukti transfer, file project, gambar) dibackup otomatis ke Google Drive akun khusus backup, terenkripsi.</p>

    <!-- Ringkasan status -->
    <div class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div class="admin-card p-4">
            <p class="text-xs text-fg-muted">Backup terakhir berhasil</p>
            <p :class="['mt-1 text-lg font-semibold', stale ? 'text-danger' : '']">{{ last ? relative(last.at) : 'Belum pernah' }}</p>
            <p v-if="last" class="text-xs text-fg-subtle">{{ dateTime(last.at) }} · {{ bytes(last.size) }}</p>
        </div>
        <div class="admin-card p-4">
            <p class="text-xs text-fg-muted">Jadwal</p>
            <p class="mt-1 text-lg font-semibold">Setiap hari {{ schedule.time }} WIB</p>
            <p class="text-xs text-fg-subtle">Disimpan {{ schedule.keep.daily }} harian · {{ schedule.keep.weekly }} mingguan · {{ schedule.keep.monthly }} bulanan</p>
        </div>
        <div class="admin-card p-4">
            <p class="text-xs text-fg-muted">Pengecekan isi</p>
            <p class="mt-1 text-lg font-semibold">Setiap Minggu</p>
            <p class="text-xs text-fg-subtle">Backup terbaru diunduh & dicek utuh</p>
        </div>
    </div>

    <div v-if="problems.length" class="mt-4 rounded-xl border border-warning/40 bg-warning/10 p-4 text-sm" role="alert">
        <p class="flex items-center gap-2 font-semibold"><AppIcon name="alert" class="size-4 text-warning" /> Backup belum bisa berjalan</p>
        <ul class="mt-2 list-disc space-y-1 pl-5">
            <li v-for="p in problems" :key="p">{{ p }}</li>
        </ul>
    </div>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-5">
        <!-- Akun Google -->
        <section class="admin-card overflow-hidden lg:col-span-3">
            <header class="flex flex-wrap items-center justify-between gap-3 border-b border-border p-5">
                <div class="flex items-center gap-3">
                    <span class="inline-flex size-10 items-center justify-center rounded-lg bg-info/12 text-info"><AppIcon name="cloud" /></span>
                    <div>
                        <h2 class="font-semibold">Google Drive (akun backup)</h2>
                        <p class="text-sm text-fg-muted">Folder <code class="rounded bg-surface-2 px-1 text-xs">{{ schedule.folder }}</code> · hanya file buatan sistem yang bisa diakses.</p>
                    </div>
                </div>
                <span v-if="drive.connected" class="rounded-full bg-success/12 px-2.5 py-1 text-xs font-semibold text-success">Terhubung · {{ drive.email }}</span>
                <span v-else class="rounded-full bg-surface-2 px-2.5 py-1 text-xs font-semibold text-fg-muted">Belum terhubung</span>
            </header>
            <div class="space-y-4 p-5 text-sm">
                <p v-if="!drive.has_credentials" class="text-fg-muted">
                    Isi dulu Client ID & Client Secret Google di <Link :href="route('app.integrations.edit')" class="font-medium text-accent hover:underline">Pengaturan → Integrasi</Link> (dipakai bersama Google Sheets).
                </p>
                <template v-else-if="!drive.connected">
                    <p class="text-fg-muted">Masuk dengan <strong>akun Google khusus backup</strong> (bukan akun yang dipakai untuk Google Sheets), supaya backup terpisah dari akun yang diakses banyak orang.</p>
                    <button type="button" class="admin-btn admin-btn-primary" @click="connect"><AppIcon name="link" class="size-4" /> Hubungkan akun Google backup</button>
                </template>
                <template v-else>
                    <p class="text-fg-muted">Terhubung sejak {{ dateTime(drive.connected_at) }}.</p>
                    <p v-if="sameAsSheets" class="rounded-lg bg-warning/10 p-3 text-warning">Akun ini sama dengan akun Google Sheets. Disarankan memakai akun khusus backup.</p>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="admin-btn admin-btn-primary" :disabled="pending || problems.length > 0" @click="runNow">
                            <AppIcon name="refresh" class="size-4" /> {{ pending ? 'Backup sedang diproses…' : 'Backup sekarang' }}
                        </button>
                        <button type="button" class="admin-btn admin-btn-secondary" :disabled="verifyPending || !last" @click="verifyNow">
                            <AppIcon name="check-circle" class="size-4" /> {{ verifyPending ? 'Pengecekan dijadwalkan…' : 'Cek backup terbaru' }}
                        </button>
                        <button type="button" class="admin-btn admin-btn-ghost text-danger" @click="disconnect">Putuskan</button>
                    </div>
                    <p class="text-xs text-fg-subtle">Tombol dijalankan oleh cron server dalam ±1 menit. Developer mendapat email bila backup atau pengecekan gagal.</p>
                </template>
            </div>
        </section>

        <!-- Penting -->
        <section class="admin-card p-5 text-sm lg:col-span-2">
            <h2 class="flex items-center gap-2 font-semibold"><AppIcon name="shield" class="size-4" /> Wajib disimpan di tempat aman</h2>
            <p class="mt-2 text-fg-muted">Tanpa dua kunci ini backup <strong>tidak bisa dipulihkan</strong>. Simpan di password manager, bukan di server yang sama:</p>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-fg-muted">
                <li><code class="rounded bg-surface-2 px-1 text-xs">BACKUP_PASSWORD</code> — pembuka file ZIP backup.</li>
                <li><code class="rounded bg-surface-2 px-1 text-xs">APP_KEY</code> — pembuka data terenkripsi di database.</li>
            </ul>
            <p class="mt-3 text-fg-muted">Pemulihan hanya lewat server (aman dari salah klik):</p>
            <code class="mt-1 block rounded bg-surface-2 px-2 py-1.5 text-xs">php artisan codevas:backup-restore latest</code>
        </section>
    </div>

    <!-- Riwayat -->
    <section class="admin-card mt-6">
        <h2 class="border-b border-border px-5 py-4 font-semibold">Riwayat backup</h2>
        <ul v-if="backups.length" class="divide-y divide-border">
            <li v-for="b in backups" :key="b.id" class="flex flex-col gap-2 px-5 py-3.5 sm:flex-row sm:items-start sm:justify-between">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <StatusBadge :status="{ label: b.status_label, tone: tone[b.status] }" />
                        <span v-if="b.verify_status === 'ok'" class="rounded-full bg-success/12 px-2 py-0.5 text-[11px] font-semibold text-success">✓ dicek utuh</span>
                        <span v-else-if="b.verify_status === 'failed'" class="rounded-full bg-danger/12 px-2 py-0.5 text-[11px] font-semibold text-danger">cek gagal</span>
                        <span v-if="b.pruned" class="rounded-full bg-surface-2 px-2 py-0.5 text-[11px] text-fg-muted">dihapus dari Drive (aturan simpanan)</span>
                        <span class="text-xs text-fg-subtle">{{ b.trigger === 'manual' ? `manual${b.by ? ' · ' + b.by : ''}` : 'terjadwal' }}</span>
                    </div>
                    <p v-if="b.filename" class="mt-1 truncate font-mono text-xs">{{ b.filename }}</p>
                    <p v-if="b.status === 'success'" class="mt-0.5 text-xs text-fg-muted">{{ bytes(b.size) }} · {{ b.tables }} tabel · {{ b.rows?.toLocaleString('id-ID') }} baris · {{ b.files }} file<template v-if="b.method"> · dump: {{ b.method }}</template></p>
                    <p v-if="b.error" class="mt-1 rounded-md bg-danger/5 px-2.5 py-1.5 text-xs break-words text-danger">{{ b.error }}</p>
                    <p v-if="b.verify_error" class="mt-1 rounded-md bg-danger/5 px-2.5 py-1.5 text-xs break-words text-danger">Cek: {{ b.verify_error }}</p>
                </div>
                <div class="shrink-0 text-xs text-fg-muted sm:text-right">
                    <p>{{ dateTime(b.finished_at || b.created_at) }}</p>
                    <p v-if="b.verified_at" class="text-fg-subtle">dicek {{ relative(b.verified_at) }}</p>
                </div>
            </li>
        </ul>
        <EmptyState v-else icon="database" title="Belum ada backup" text="Backup pertama berjalan otomatis malam ini, atau klik “Backup sekarang”." class="py-10" />
    </section>
</template>
