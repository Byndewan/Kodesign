<script setup>
import { computed, ref } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AppIcon from '../../../components/AppIcon.vue';
import EmptyState from '../../../components/EmptyState.vue';
import { dateTime, daysUntil } from '../../../lib/format';
import { confirmDialog } from '../../../lib/confirm';

const props = defineProps({ items: Array, days: Number });

const filter = ref('all');
const filters = [
    { value: 'all', label: 'Semua' },
    { value: 'client', label: 'Klien' },
    { value: 'project', label: 'Project' },
    { value: 'lead', label: 'Lead' },
];
const shown = computed(() => (filter.value === 'all' ? props.items : props.items.filter((i) => i.type === filter.value)));
const count = (type) => (type === 'all' ? props.items.length : props.items.filter((i) => i.type === type).length);
const remaining = (item) => Math.max(daysUntil(item.purge_at), 0);

const visit = { preserveScroll: true };
const restore = (item) => router.post(route('app.trash.restore', [item.type, item.id]), {}, visit);
const destroy = async (item) => {
    const ok = await confirmDialog({
        title: `Hapus permanen ${item.type_label.toLowerCase()} ini?`,
        message: 'Data tidak bisa dipulihkan lagi setelah ini (termasuk dari tempat sampah).',
        tone: 'danger',
        icon: 'trash',
        details: [{ label: item.type_label, value: item.title }],
        acknowledge: 'Saya paham data ini hilang selamanya.',
        confirmText: 'Hapus permanen',
    });
    if (ok) router.delete(route('app.trash.destroy', [item.type, item.id]), visit);
};
</script>

<template>
    <Head title="Tempat sampah" />
    <h1 class="text-2xl font-semibold tracking-tight">Tempat sampah</h1>
    <p class="mt-1 text-sm text-fg-muted">Klien, project, dan lead yang dihapus bisa dipulihkan selama {{ days }} hari. Setelah itu dihapus permanen otomatis.</p>

    <div class="mt-5 flex flex-wrap gap-1.5">
        <button v-for="f in filters" :key="f.value" type="button" :class="['admin-btn h-8 px-3 text-xs', filter === f.value ? 'admin-btn-primary' : 'admin-btn-secondary']" @click="filter = f.value">
            {{ f.label }}<span class="tabular-nums opacity-70">{{ count(f.value) }}</span>
        </button>
    </div>

    <div v-if="shown.length" class="admin-card mt-4 divide-y divide-border">
        <div v-for="item in shown" :key="`${item.type}-${item.id}`" class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded bg-surface-2 px-1.5 py-0.5 text-[11px] font-medium text-fg-muted">{{ item.type_label }}</span>
                    <p class="truncate font-medium">{{ item.title }}</p>
                </div>
                <p v-if="item.subtitle" class="mt-0.5 truncate text-xs text-fg-muted">{{ item.subtitle }}</p>
                <p class="mt-1 text-xs text-fg-subtle">
                    Dihapus {{ dateTime(item.deleted_at) }}<template v-if="item.deleted_by"> oleh {{ item.deleted_by }}</template> ·
                    <span :class="remaining(item) <= 3 ? 'font-medium text-danger' : ''">dihapus permanen {{ remaining(item) === 0 ? 'hari ini' : `dalam ${remaining(item)} hari` }}</span>
                </p>
                <p v-if="item.blocked" class="mt-1 text-xs text-warning">{{ item.blocked }}</p>
            </div>
            <div class="flex shrink-0 gap-2">
                <button type="button" class="admin-btn admin-btn-secondary h-8 text-xs" :disabled="!!item.blocked" @click="restore(item)"><AppIcon name="refresh" class="size-3.5" /> Pulihkan</button>
                <button type="button" class="admin-btn admin-btn-ghost h-8 px-2 text-danger" title="Hapus permanen" aria-label="Hapus permanen" @click="destroy(item)"><AppIcon name="trash" class="size-4" /></button>
            </div>
        </div>
    </div>
    <div v-else class="admin-card mt-4"><EmptyState icon="trash" title="Tempat sampah kosong" text="Data yang dihapus akan muncul di sini dan bisa dipulihkan." /></div>
</template>
