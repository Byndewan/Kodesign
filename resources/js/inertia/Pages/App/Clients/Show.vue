<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import FormField from '../../../components/FormField.vue';
import StatusBadge from '../../../components/StatusBadge.vue';
import ProgressBar from '../../../components/ProgressBar.vue';
import { date, dateTime, money } from '../../../lib/format';
import { confirmDialog } from '../../../lib/confirm';

const props = defineProps({ client: Object, projects: Array, activationUrl: String, invoices: Array, billingStats: Object });

const form = useForm({
    name: props.client.name,
    company: props.client.company ?? '',
    email: props.client.email,
    phone: props.client.phone ?? '',
    locale: props.client.locale,
    address: props.client.address ?? '',
    notes: props.client.notes ?? '',
});
// Developer: buka portal persis seperti yang dilihat klien (hanya-baca, tercatat di riwayat).
const isDeveloper = usePage().props.can?.developer;
const viewAsClient = async () => {
    const ok = await confirmDialog({
        title: `Lihat portal sebagai ${props.client.name}?`,
        message: 'Hanya untuk troubleshooting. Anda melihat portal persis seperti klien, tanpa bisa mengubah apa pun.',
        icon: 'eye',
        notes: ['Semua aksi (upload, komentar, bayar, ubah profil) diblokir.', 'Pemakaian dicatat di riwayat klien beserta nama Anda.', `Berakhir otomatis setelah 30 menit, atau klik "Selesai" di banner.`],
        acknowledge: 'Saya membuka portal klien ini sesuai SOP privasi.',
        confirmText: 'Lihat sebagai klien',
    });
    if (ok) router.post(route('app.developer.view-as.start', props.client.id));
};
const save = () => form.put(route('app.clients.update', props.client.id), { preserveScroll: true, onSuccess: () => form.defaults() });

const copied = ref(false);
const copyLink = async () => {
    await navigator.clipboard.writeText(props.activationUrl);
    copied.value = true;
    setTimeout(() => (copied.value = false), 2000);
};
const resend = async () => {
    const ok = await confirmDialog({ title: 'Kirim ulang undangan portal?', message: `Email berisi link aktivasi akun dikirim ke ${props.client.email}.`, icon: 'mail', confirmText: 'Kirim undangan' });
    if (ok) router.post(route('app.clients.invite', props.client.id), {}, { preserveScroll: true });
};
const destroy = async () => {
    const ok = await confirmDialog({
        title: `Hapus klien ${props.client.name}?`,
        message: 'Akses portal klien ikut hilang. Klien yang masih punya project atau riwayat invoice tidak bisa dihapus.',
        tone: 'danger',
        confirmText: 'Hapus klien',
    });
    if (ok) router.delete(route('app.clients.destroy', props.client.id));
};
</script>

<template>
    <Head :title="client.name" />
    <Link :href="route('app.clients.index')" class="inline-flex items-center gap-1.5 text-sm text-fg-muted hover:text-fg"><AppIcon name="arrow-left" class="size-4" /> Klien</Link>

    <div class="mt-4 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">{{ client.name }}</h1>
            <p class="mt-1 text-sm text-fg-muted">{{ [client.company, client.email].filter(Boolean).join(' · ') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <span v-if="client.activated" class="rounded-full bg-success/12 px-2.5 py-1 text-xs font-semibold text-success">Portal aktif · login {{ client.last_login_at ? dateTime(client.last_login_at) : '—' }}</span>
            <button v-if="isDeveloper" type="button" class="admin-btn admin-btn-secondary h-8 text-xs" @click="viewAsClient"><AppIcon name="eye" class="size-4" /> Lihat sebagai klien</button>
        </div>
    </div>

    <!-- Akses portal -->
    <section v-if="!client.activated" class="mt-5 rounded-xl border border-warning/30 bg-warning/10 p-4">
        <p class="text-sm font-medium">Klien belum mengaktifkan akun portal.</p>
        <p class="mt-0.5 text-sm text-fg-muted">Undangan terakhir: {{ client.invited_at ? dateTime(client.invited_at) : 'belum pernah' }}. Kirim ulang email, atau salin link aktivasi untuk dibagikan lewat WhatsApp.</p>
        <div class="mt-3 flex flex-wrap gap-2">
            <button type="button" class="admin-btn admin-btn-primary" @click="resend"><AppIcon name="send" class="size-4" /> Kirim ulang email</button>
            <button v-if="activationUrl" type="button" class="admin-btn admin-btn-secondary" @click="copyLink"><AppIcon name="copy" class="size-4" /> {{ copied ? 'Tersalin!' : 'Salin link aktivasi' }}</button>
        </div>
    </section>

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="lg:col-span-2">
            <h2 class="mb-3 font-semibold">Project ({{ projects.length }})</h2>
            <div class="space-y-3">
                <Link v-for="p in projects" :key="p.id" :href="route('app.projects.show', p.code)" prefetch class="admin-card block p-4 hover:border-border-strong">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-xs text-fg-subtle">{{ p.code }}</p>
                            <p class="truncate font-medium">{{ p.title }}</p>
                        </div>
                        <StatusBadge :status="p.status" />
                    </div>
                    <ProgressBar :value="p.progress" class="mt-3" />
                    <p class="mt-2 text-xs text-fg-subtle">Target {{ date(p.due_date) }} · {{ money(p.contract_value) }}<template v-if="p.open_requests"> · {{ p.open_requests }} permintaan terbuka</template></p>
                </Link>
                <p v-if="!projects.length" class="admin-card p-6 text-center text-sm text-fg-muted">Belum ada project.</p>
            </div>

            <template v-if="billingStats">
            <div class="mt-8 mb-3 flex items-center justify-between gap-3">
                <h2 class="font-semibold">Tagihan</h2>
                <div class="flex gap-2">
                    <Link :href="route('app.quotes.create', { client: client.id })" class="admin-btn admin-btn-ghost h-8"><AppIcon name="file-text" class="size-4" /> Penawaran</Link>
                    <Link :href="route('app.invoices.create', { client: client.id })" class="admin-btn admin-btn-ghost h-8"><AppIcon name="plus" class="size-4" /> Invoice</Link>
                </div>
            </div>
            <div class="mb-3 grid grid-cols-3 gap-3 text-sm">
                <div class="admin-card p-3"><p class="text-xs text-fg-muted">Belum dibayar</p><p class="font-semibold tabular-nums">{{ money(billingStats.outstanding) }}</p></div>
                <div class="admin-card p-3"><p class="text-xs text-fg-muted">Lewat jatuh tempo</p><p class="font-semibold tabular-nums" :class="{ 'text-danger': billingStats.overdue }">{{ money(billingStats.overdue) }}</p></div>
                <div class="admin-card p-3"><p class="text-xs text-fg-muted">Bukti menunggu</p><p class="font-semibold tabular-nums">{{ billingStats.pending_payments }}</p></div>
            </div>
            <div class="admin-card divide-y divide-border overflow-hidden">
                <Link v-for="inv in invoices" :key="inv.id" :href="route('app.invoices.show', inv.id)" class="flex items-center gap-4 px-4 py-3 transition hover:bg-surface/60">
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2"><span class="text-sm font-semibold tabular-nums">{{ inv.number }}</span><StatusBadge :status="inv.status" /></div>
                        <p class="truncate text-sm text-fg-muted">{{ inv.title }}</p>
                    </div>
                    <div class="text-right text-sm">
                        <p class="font-semibold tabular-nums">{{ money(inv.total) }}</p>
                        <p class="text-xs text-fg-muted">{{ date(inv.due_date) }}</p>
                    </div>
                </Link>
                <p v-if="!invoices.length" class="p-6 text-center text-sm text-fg-muted">Belum ada invoice.</p>
            </div>
            </template>
        </section>

        <form class="admin-card h-fit space-y-4 p-5" @submit.prevent="save">
            <h2 class="font-semibold">Data klien</h2>
            <FormField v-model="form.name" label="Nama" :error="form.errors.name" required />
            <FormField v-model="form.company" label="Perusahaan" :error="form.errors.company" />
            <FormField v-model="form.email" type="email" label="Email login" :error="form.errors.email" hint="Mengubah email membatalkan link aktivasi lama." required />
            <FormField v-model="form.phone" label="Telepon" :error="form.errors.phone" />
            <FormField v-model="form.locale" type="select" label="Bahasa" :options="[{ value: 'id', label: 'Indonesia' }, { value: 'en', label: 'English' }]" />
            <FormField v-model="form.address" type="textarea" :rows="2" label="Alamat" :error="form.errors.address" />
            <FormField v-model="form.notes" type="textarea" :rows="3" label="Catatan internal" :error="form.errors.notes" />
            <div class="flex items-center justify-between">
                <button type="button" class="admin-btn admin-btn-danger" @click="destroy"><AppIcon name="trash" class="size-4" /></button>
                <button type="submit" class="admin-btn admin-btn-primary" :disabled="form.processing || !form.isDirty">Simpan</button>
            </div>
        </form>
    </div>
</template>
