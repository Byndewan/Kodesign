<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import FormField from '../../../components/FormField.vue';
import LineItemsEditor from '../../../components/LineItemsEditor.vue';
import { confirmDialog } from '../../../lib/confirm';
import { date, money } from '../../../lib/format';

const props = defineProps({ quote: Object, defaults: Object, context: Object, ppnEnabled: Boolean, ppnRate: Number, termsByLocale: Object });

const editing = computed(() => !!props.quote);
const sent = computed(() => editing.value && props.quote.status.value !== 'draft');

const source = props.quote
    ? {
        title: props.quote.title,
        recipient_name: props.quote.recipient_name,
        recipient_email: props.quote.recipient_email,
        recipient_company: props.quote.recipient_company ?? '',
        locale: props.quote.locale,
        issue_date: props.quote.issue_date,
        valid_until: props.quote.valid_until ?? '',
        items: props.quote.items.map((i) => ({ description: i.description, qty: i.qty, unit: i.unit, price: i.price })),
        discount: props.quote.discount,
        ppn: props.quote.ppn_rate > 0,
        notes: props.quote.notes ?? '',
        terms: props.quote.terms ?? '',
    }
    : { ...props.defaults, items: props.defaults.items.map((i) => ({ ...i })) };

const form = useForm({ ...source, send: false });

// Ganti bahasa → syarat default ikut berganti (bila belum diubah manual).
watch(() => form.locale, (locale, previous) => {
    if (form.terms === props.termsByLocale[previous]) form.terms = props.termsByLocale[locale];
});

const editor = ref(null);

const confirmSend = () => confirmDialog({
    title: sent.value ? 'Simpan & kirim ulang penawaran?' : 'Simpan & kirim penawaran?',
    message: 'Cek sekali lagi sebelum terkirim. Klien bisa langsung menerima penawaran ini secara online.',
    icon: 'send',
    details: [
        { label: 'Kepada', value: form.recipient_company || form.recipient_name || '—' },
        { label: 'Dikirim ke', value: form.recipient_email || '—' },
        { label: 'Judul', value: form.title || '—' },
        { label: 'Berlaku sampai', value: form.valid_until ? date(form.valid_until) : '—' },
        { label: 'Rincian', value: `${form.items.length} item` },
        { label: 'Total penawaran', value: money(editor.value?.total ?? 0), strong: true },
    ],
    notesTitle: 'Setelah dikirim:',
    notes: ['Email berisi PDF dan link penawaran dikirim ke klien.', 'Bila klien menerima, harga & rincian ini menjadi dasar invoice.'],
    acknowledge: 'Saya sudah mengecek penerima, rincian, dan total penawaran ini.',
    confirmText: sent.value ? 'Simpan & kirim ulang' : 'Simpan & kirim',
});

const submit = async (send = false) => {
    if (send && !(await confirmSend())) return;

    form.send = send;
    editing.value
        ? form.put(route('app.quotes.update', props.quote.id), { preserveScroll: true })
        : form.post(route('app.quotes.store'), { preserveScroll: true });
};
</script>

<template>
    <Head :title="editing ? `Edit ${quote.number}` : 'Penawaran baru'" />

    <Link :href="editing ? route('app.quotes.show', quote.id) : route('app.quotes.index')" class="inline-flex items-center gap-1.5 text-sm text-fg-muted hover:text-fg">
        <AppIcon name="arrow-left" class="size-4" /> {{ editing ? quote.number : 'Penawaran' }}
    </Link>
    <h1 class="mt-3 text-2xl font-semibold tracking-tight">{{ editing ? `Edit penawaran ${quote.number}` : 'Penawaran baru' }}</h1>
    <p v-if="context.lead || context.client || context.project" class="mt-1 text-sm text-fg-muted">
        Untuk
        <template v-if="context.project">project {{ context.project.code }}</template>
        <template v-else-if="context.client">klien {{ context.client.name }}</template>
        <template v-else>lead {{ context.lead.name }}</template>
    </p>

    <form class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3" @submit.prevent="submit(false)">
        <div class="space-y-6 lg:col-span-2">
            <section class="admin-card grid grid-cols-1 gap-4 p-5 sm:grid-cols-2">
                <FormField v-model="form.title" label="Judul penawaran" placeholder="mis. Website company profile PT Maju" class="sm:col-span-2" :error="form.errors.title" required />
                <FormField v-model="form.recipient_name" label="Nama penerima" :error="form.errors.recipient_name" required />
                <FormField v-model="form.recipient_email" type="email" label="Email penerima" :error="form.errors.recipient_email" required />
                <FormField v-model="form.recipient_company" label="Perusahaan" :error="form.errors.recipient_company" />
                <FormField v-model="form.locale" type="select" label="Bahasa dokumen & email" :options="[{ value: 'id', label: 'Bahasa Indonesia' }, { value: 'en', label: 'English' }]" />
            </section>

            <section class="admin-card p-5">
                <h2 class="mb-4 font-semibold">Rincian</h2>
                <LineItemsEditor ref="editor" v-model:items="form.items" v-model:discount="form.discount" v-model:ppn="form.ppn" :errors="form.errors" :ppn-enabled="ppnEnabled" :ppn-rate="ppnRate" />
            </section>

            <section class="admin-card grid gap-4 p-5">
                <FormField v-model="form.notes" type="textarea" :rows="4" label="Catatan / ruang lingkup (opsional)" hint="Tampil di dokumen dan email penawaran." :error="form.errors.notes" />
                <FormField v-model="form.terms" type="textarea" :rows="3" label="Syarat & ketentuan" :error="form.errors.terms" />
            </section>
        </div>

        <aside>
            <section class="admin-card space-y-4 p-5 lg:sticky lg:top-20">
                <FormField v-model="form.issue_date" type="date" label="Tanggal" :error="form.errors.issue_date" />
                <FormField v-model="form.valid_until" type="date" label="Berlaku sampai" :error="form.errors.valid_until" />
                <div class="flex flex-col gap-2 border-t border-border pt-4">
                    <button type="button" class="admin-btn admin-btn-accent w-full" :disabled="form.processing" @click="submit(true)">
                        <AppIcon name="send" class="size-4" /> {{ sent ? 'Simpan & kirim ulang' : 'Simpan & kirim' }}
                    </button>
                    <button type="submit" class="admin-btn admin-btn-ghost w-full" :disabled="form.processing">{{ sent ? 'Simpan tanpa kirim' : 'Simpan sebagai draf' }}</button>
                    <p class="text-xs text-fg-muted">Penerima mendapat email (PDF terlampir) berisi link untuk menerima/menolak tanpa login.</p>
                </div>
            </section>
        </aside>
    </form>
</template>
