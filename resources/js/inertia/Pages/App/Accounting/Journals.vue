<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import AppModal from '../../../components/AppModal.vue';
import FormField from '../../../components/FormField.vue';
import EmptyState from '../../../components/EmptyState.vue';
import Pagination from '../../../components/Pagination.vue';
import { date, money } from '../../../lib/format';
import { confirmDialog } from '../../../lib/confirm';

const props = defineProps({ entries: Object, filters: Object, accounts: Array, projects: Array, lockDate: String });

const filter = ref({ ...props.filters });
const apply = () => router.get(route('app.accounting.journals.index'), Object.fromEntries(Object.entries(filter.value).filter(([, v]) => v && v !== 'all')), { preserveState: true, replace: true });
const expanded = ref(new Set());
const toggle = (id) => (expanded.value.has(id) ? expanded.value.delete(id) : expanded.value.add(id));

// ---------------------------------------------------------------- jurnal manual
const showForm = ref(false);
const blankLine = () => ({ account_id: null, debit: null, credit: null, memo: '', project_id: null });
const form = useForm({ date: '', description: '', lines: [] });
const openForm = () => {
    form.reset();
    form.clearErrors();
    form.date = new Date().toLocaleDateString('sv-SE');
    form.lines = [blankLine(), blankLine()];
    showForm.value = true;
};
const totalDebit = computed(() => form.lines.reduce((s, l) => s + (Number(l.debit) || 0), 0));
const totalCredit = computed(() => form.lines.reduce((s, l) => s + (Number(l.credit) || 0), 0));
const balanced = computed(() => totalDebit.value > 0 && totalDebit.value === totalCredit.value);
const save = () => form.post(route('app.accounting.journals.store'), { preserveScroll: true, onSuccess: () => (showForm.value = false) });
const lineError = (i, f) => form.errors[`lines.${i}.${f}`];

const reverse = async (e) => {
    const reason = await confirmDialog({
        title: `Balik jurnal ${e.number}?`,
        message: 'Dibuat jurnal pembalik dengan debit/kredit ditukar. Jurnal aslinya tetap tersimpan untuk jejak audit.',
        tone: 'warning',
        icon: 'undo',
        input: { label: 'Alasan (opsional)', placeholder: 'mis. salah akun' },
        confirmText: 'Balik jurnal',
    });
    if (reason !== false) router.post(route('app.accounting.journals.reverse', e.id), { reason }, { preserveScroll: true });
};
</script>

<template>
    <Head title="Jurnal" />

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight">Jurnal umum</h1>
            <p class="mt-1 text-sm text-fg-muted">Jurnal otomatis dari tagihan & pengeluaran, plus jurnal manual (modal, prive, penyesuaian, saldo awal). Koreksi selalu lewat jurnal pembalik.</p>
        </div>
        <button type="button" class="admin-btn admin-btn-primary" @click="openForm"><AppIcon name="plus" class="size-4" /> Jurnal manual</button>
    </div>

    <div class="mt-6 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end">
        <FormField v-model="filter.from" type="date" label="Dari" class="sm:w-40" />
        <FormField v-model="filter.to" type="date" label="Sampai" class="sm:w-40" />
        <FormField v-model="filter.kind" type="select" label="Jenis" :options="[{ value: 'all', label: 'Semua' }, { value: 'auto', label: 'Otomatis' }, { value: 'manual', label: 'Manual' }]" class="sm:w-40" />
        <FormField v-model="filter.q" label="Cari" placeholder="Nomor / keterangan" class="sm:w-60" />
        <button type="button" class="admin-btn admin-btn-ghost" @click="apply">Terapkan</button>
    </div>

    <div class="admin-card mt-4 overflow-hidden">
        <div v-if="entries.data.length" class="divide-y divide-border">
            <div v-for="e in entries.data" :key="e.id">
                <button type="button" class="flex w-full items-center gap-3 px-4 py-3 text-left transition hover:bg-surface/60" :aria-expanded="expanded.has(e.id)" @click="toggle(e.id)">
                    <AppIcon name="chevron-right" class="size-4 shrink-0 text-fg-subtle transition" :class="{ 'rotate-90': expanded.has(e.id) }" />
                    <span class="w-24 shrink-0 text-xs text-fg-muted">{{ date(e.date) }}<span class="block text-fg-subtle">{{ e.number }}</span></span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm" :class="{ 'text-fg-muted line-through': e.reversed }">{{ e.description }}</span>
                        <span class="text-xs text-fg-subtle">
                            {{ e.manual ? 'Manual' + (e.creator ? ' · ' + e.creator : '') : e.source?.label }}
                            <template v-if="e.reversed"> · dibalik</template>
                            <template v-if="e.is_reversal"> · jurnal pembalik</template>
                        </span>
                    </span>
                    <span class="font-medium tabular-nums">{{ money(e.total) }}</span>
                </button>
                <div v-if="expanded.has(e.id)" class="bg-surface/40 px-4 pt-1 pb-4 sm:pl-12">
                    <table class="w-full text-sm">
                        <thead><tr class="text-left text-xs text-fg-subtle"><th class="py-1.5 font-medium">Akun</th><th class="py-1.5 text-right font-medium">Debit</th><th class="py-1.5 text-right font-medium">Kredit</th></tr></thead>
                        <tbody>
                            <tr v-for="(l, i) in e.lines" :key="i" class="border-t border-border/60">
                                <td class="py-1.5" :class="{ 'pl-6': l.credit > 0 }">{{ l.account }}<span v-if="l.memo" class="block text-xs text-fg-subtle">{{ l.memo }}</span></td>
                                <td class="py-1.5 text-right tabular-nums">{{ l.debit ? money(l.debit) : '' }}</td>
                                <td class="py-1.5 text-right tabular-nums">{{ l.credit ? money(l.credit) : '' }}</td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="mt-2 flex gap-4 text-xs">
                        <Link v-if="e.source?.url" :href="e.source.url" class="font-medium text-accent">Buka {{ e.source.label.toLowerCase() }} →</Link>
                        <button v-if="e.manual && !e.reversed && !e.is_reversal" type="button" class="text-fg-muted hover:text-danger" @click="reverse(e)">Balik jurnal</button>
                    </div>
                </div>
            </div>
        </div>
        <EmptyState v-else icon="list" title="Belum ada jurnal" text="Jurnal muncul otomatis saat invoice terbit, pembayaran diverifikasi, atau pengeluaran dicatat." />
    </div>
    <Pagination :paginator="entries" />

    <AppModal :show="showForm" title="Jurnal manual" description="Contoh: setoran modal (Dr Bank / Cr Modal), prive (Dr Prive / Cr Bank), saldo awal, atau penyesuaian." width="max-w-3xl" @close="showForm = false">
        <form id="journal-form" class="space-y-4" @submit.prevent="save">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <FormField v-model="form.date" type="date" label="Tanggal" :hint="lockDate ? `Terkunci s/d ${date(lockDate)}` : ''" :error="form.errors.date" required />
                <FormField v-model="form.description" label="Keterangan" class="sm:col-span-2" :error="form.errors.description" required />
            </div>
            <div class="space-y-2">
                <div v-for="(line, i) in form.lines" :key="i" class="grid grid-cols-12 gap-2 rounded-lg border border-border p-2">
                    <FormField v-model="line.account_id" type="select" :options="accounts" empty-option="— Akun —" class="col-span-12 sm:col-span-5" :error="lineError(i, 'account_id')" />
                    <FormField v-model="line.debit" type="money" placeholder="Debit" class="col-span-5 sm:col-span-3" @update:model-value="(v) => v && (line.credit = null)" />
                    <FormField v-model="line.credit" type="money" placeholder="Kredit" class="col-span-5 sm:col-span-3" @update:model-value="(v) => v && (line.debit = null)" />
                    <button type="button" class="admin-icon-btn col-span-2 size-9 text-danger sm:col-span-1" :disabled="form.lines.length <= 2" aria-label="Hapus baris" @click="form.lines.splice(i, 1)"><AppIcon name="x" class="size-4" /></button>
                    <FormField v-model="line.memo" placeholder="Memo (opsional)" class="col-span-8 sm:col-span-8" />
                    <FormField v-model="line.project_id" type="select" :options="projects" empty-option="— Project —" class="col-span-4 sm:col-span-3" />
                </div>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
                <button type="button" class="font-medium text-accent" @click="form.lines.push(blankLine())">+ Tambah baris</button>
                <span class="tabular-nums" :class="balanced ? 'text-success' : 'text-warning'">Debit {{ money(totalDebit) }} · Kredit {{ money(totalCredit) }} {{ balanced ? '✓ seimbang' : '— belum seimbang' }}</span>
            </div>
            <p v-if="form.errors.lines" class="text-[13px] text-danger">{{ form.errors.lines }}</p>
        </form>
        <template #footer>
            <button type="button" class="admin-btn admin-btn-ghost" @click="showForm = false">Batal</button>
            <button type="submit" form="journal-form" class="admin-btn admin-btn-primary" :disabled="form.processing || !balanced">Simpan jurnal</button>
        </template>
    </AppModal>
</template>
