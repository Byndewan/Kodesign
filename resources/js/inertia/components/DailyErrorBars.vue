<script setup>
// Strip batang "kejadian error per hari" (satu seri → tanpa legenda; judul yang menamai).
// Batang tipis, ujung atas membulat, celah 2px, tooltip saat hover/fokus, dan tabel untuk pembaca layar.
import { computed, ref } from 'vue';
import { date } from '../lib/format';

const props = defineProps({ days: { type: Array, required: true } });

const max = computed(() => Math.max(1, ...props.days.map((d) => d.total)));
const total = computed(() => props.days.reduce((sum, d) => sum + d.total, 0));
const peak = computed(() => props.days.reduce((best, d) => (d.total > (best?.total ?? 0) ? d : best), null));
const active = ref(null);
const label = (d) => date(d.date, { weekday: 'short', day: 'numeric', month: 'short' });
</script>

<template>
    <div>
        <div class="flex items-baseline justify-between gap-3">
            <p class="text-sm"><span class="text-xl font-semibold tabular-nums">{{ total }}</span> <span class="text-fg-muted">kejadian</span></p>
            <p v-if="peak" class="text-xs text-fg-subtle">Tertinggi {{ peak.total }} · {{ label(peak) }}</p>
        </div>

        <div class="relative mt-3" @mouseleave="active = null">
            <!-- Garis dasar & garis bantu tipis di nilai tertinggi -->
            <div class="pointer-events-none absolute inset-x-0 top-0 border-t border-dashed border-border" aria-hidden="true" />
            <span class="pointer-events-none absolute -top-2 right-0 bg-bg pl-1 text-[10px] text-fg-subtle tabular-nums" aria-hidden="true">{{ max }}</span>
            <div class="flex h-24 items-end gap-[2px] border-b border-border-strong" aria-hidden="true">
                <button
                    v-for="(d, i) in days"
                    :key="d.date"
                    type="button"
                    tabindex="-1"
                    class="group relative flex h-full min-w-0 flex-1 cursor-default items-end justify-center"
                    @mouseenter="active = i"
                    @focus="active = i"
                >
                    <span
                        class="block w-full max-w-6 rounded-t-[4px] transition-opacity"
                        :class="[d.total ? 'bg-accent' : 'bg-border', active !== null && active !== i ? 'opacity-40' : '']"
                        :style="{ height: d.total ? `${Math.max((d.total / max) * 100, 4)}%` : '2px' }"
                    />
                </button>
            </div>
            <div
                v-if="active !== null"
                class="pointer-events-none absolute -top-9 z-10 rounded-md border border-border bg-bg px-2 py-1 text-xs whitespace-nowrap shadow-md"
                :class="active < days.length * 0.2 ? '' : active > days.length * 0.8 ? '-translate-x-full' : '-translate-x-1/2'"
                :style="{ left: `${((active + 0.5) / days.length) * 100}%` }"
            >
                <span class="text-fg-muted">{{ label(days[active]) }}</span> · <strong class="tabular-nums">{{ days[active].total }}</strong>
            </div>
            <div class="mt-1.5 flex justify-between text-[10px] text-fg-subtle" aria-hidden="true">
                <span>{{ label(days[0]) }}</span>
                <span v-if="days.length > 1">{{ label(days[days.length - 1]) }}</span>
            </div>
        </div>

        <table class="sr-only">
            <caption>Kejadian error per hari</caption>
            <thead><tr><th scope="col">Tanggal</th><th scope="col">Kejadian</th></tr></thead>
            <tbody><tr v-for="d in days" :key="d.date"><td>{{ label(d) }}</td><td>{{ d.total }}</td></tr></tbody>
        </table>
    </div>
</template>
