<script setup>
// Editor item baris penawaran/invoice + pratinjau total (rumus sama dengan HasLineItems di server).
import { computed } from 'vue';
import AppIcon from './AppIcon.vue';
import FormField from './FormField.vue';
import { money } from '../lib/format';

const items = defineModel('items', { type: Array, required: true });
const discount = defineModel('discount', { type: [Number, null], default: 0 });
const ppn = defineModel('ppn', { type: Boolean, default: false });

const props = defineProps({
    errors: { type: Object, default: () => ({}) },
    ppnEnabled: { type: Boolean, default: false },
    ppnRate: { type: Number, default: 0 },
});

const lineAmount = (item) => Math.round((Number(item.qty) || 0) * (Number(item.price) || 0));
const subtotal = computed(() => items.value.reduce((sum, item) => sum + lineAmount(item), 0));
const discountValue = computed(() => Math.min(Math.max(Number(discount.value) || 0, 0), subtotal.value));
const dpp = computed(() => subtotal.value - discountValue.value);
const ppnAmount = computed(() => (ppn.value && props.ppnEnabled ? Math.round((dpp.value * props.ppnRate) / 100) : 0));
const total = computed(() => dpp.value + ppnAmount.value);

const add = () => items.value.push({ description: '', qty: 1, unit: null, price: 0 });
const remove = (i) => items.value.length > 1 && items.value.splice(i, 1);
const move = (i, dir) => {
    const j = i + dir;
    if (j < 0 || j >= items.value.length) return;
    const [row] = items.value.splice(i, 1);
    items.value.splice(j, 0, row);
};
const err = (i, field) => props.errors[`items.${i}.${field}`];

defineExpose({ total });
</script>

<template>
    <div>
        <div class="space-y-3">
            <div v-for="(item, i) in items" :key="i" class="rounded-xl border border-border p-3 sm:p-4">
                <div class="flex items-start gap-2">
                    <span class="mt-2 w-5 shrink-0 text-xs font-medium text-fg-subtle tabular-nums">{{ i + 1 }}.</span>
                    <div class="grid grid-cols-1 min-w-0 flex-1 gap-3 sm:grid-cols-12">
                        <FormField v-model="item.description" type="textarea" :rows="2" placeholder="Deskripsi pekerjaan / produk" class="sm:col-span-12" :error="err(i, 'description')" />
                        <FormField v-model.number="item.qty" type="number" min="0.01" label="Jumlah" class="sm:col-span-2" :error="err(i, 'qty')" />
                        <FormField v-model="item.unit" label="Satuan" placeholder="paket, jam…" maxlength="20" class="sm:col-span-3" />
                        <FormField v-model="item.price" type="money" label="Harga satuan" class="sm:col-span-4" :error="err(i, 'price')" />
                        <div class="sm:col-span-3">
                            <span class="admin-label">Jumlah (Rp)</span>
                            <p class="flex h-9 items-center justify-end rounded-lg bg-surface px-3 text-sm font-medium tabular-nums">{{ money(lineAmount(item)) }}</p>
                        </div>
                    </div>
                    <div class="flex shrink-0 flex-col gap-1">
                        <button type="button" class="admin-icon-btn size-7" aria-label="Naikkan" :disabled="i === 0" @click="move(i, -1)"><AppIcon name="chevron-up" class="size-4" /></button>
                        <button type="button" class="admin-icon-btn size-7" aria-label="Turunkan" :disabled="i === items.length - 1" @click="move(i, 1)"><AppIcon name="chevron-down" class="size-4" /></button>
                        <button type="button" class="admin-icon-btn size-7 text-danger" aria-label="Hapus item" :disabled="items.length === 1" @click="remove(i)"><AppIcon name="trash" class="size-4" /></button>
                    </div>
                </div>
            </div>
        </div>
        <p v-if="errors.items" class="mt-2 text-[13px] text-danger">{{ errors.items }}</p>
        <button type="button" class="admin-btn admin-btn-ghost mt-3" @click="add"><AppIcon name="plus" class="size-4" /> Tambah item</button>

        <div class="mt-5 ml-auto w-full max-w-sm space-y-2 text-sm">
            <div class="flex justify-between"><span class="text-fg-muted">Subtotal</span><span class="tabular-nums">{{ money(subtotal) }}</span></div>
            <div class="flex items-center justify-between gap-3">
                <span class="text-fg-muted">Diskon</span>
                <FormField v-model="discount" type="money" class="w-44" :error="errors.discount" />
            </div>
            <label v-if="ppnEnabled" class="flex items-center justify-between gap-3">
                <span class="flex items-center gap-2 text-fg-muted"><input v-model="ppn" type="checkbox" class="size-4 accent-[var(--color-accent)]" /> PPN {{ ppnRate }}%</span>
                <span class="tabular-nums">{{ money(ppnAmount) }}</span>
            </label>
            <div class="flex justify-between border-t border-border pt-2 text-base font-semibold"><span>Total</span><span class="tabular-nums">{{ money(total) }}</span></div>
        </div>
    </div>
</template>
