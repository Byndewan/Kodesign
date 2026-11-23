<script setup>
// Pendapatan vs beban per bulan: bar berkelompok (2 seri), legenda, tooltip per bulan, dan tampilan tabel.
// Warna: slot kategorikal 1 (biru) & 2 (oranye), divalidasi CVD untuk mode terang & gelap.
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { money, moneyShort } from '../lib/format';

const props = defineProps({
    data: { type: Array, required: true }, // [{ month: '2026-11', revenue, expense, profit }]
});

const showTable = ref(false);
const hover = ref(null);

// Ukuran SVG = ukuran wadah (1 unit = 1px), sehingga teks sumbu tetap terbaca di layar kecil.
const wrap = ref(null);
const W = ref(720);
let observer;
onMounted(() => {
    observer = new ResizeObserver(([entry]) => (W.value = Math.max(280, Math.round(entry.contentRect.width))));
    if (wrap.value) observer.observe(wrap.value);
});
// Wadah dibuat ulang saat berpindah dari tampilan tabel → amati elemen yang baru.
watch(wrap, (el) => {
    observer?.disconnect();
    if (el) observer?.observe(el);
});
onBeforeUnmount(() => observer?.disconnect());

const H = computed(() => (W.value < 480 ? 200 : 240));
const pad = { top: 12, right: 8, bottom: 26, left: 48 };
const plotW = computed(() => W.value - pad.left - pad.right);
const plotH = computed(() => H.value - pad.top - pad.bottom);
// Layar sempit: label bulan berselang-seling agar tidak bertumpuk.
const labelEvery = computed(() => (plotW.value / props.data.length < 34 ? 2 : 1));

const monthLabel = (m, long = false) => new Date(`${m}-01T00:00:00`).toLocaleDateString('id-ID', long ? { month: 'long', year: 'numeric' } : { month: 'short' });

// Skala "rapi": maksimum dibulatkan ke 1/2/2,5/5 × 10^n.
const max = computed(() => {
    const raw = Math.max(1, ...props.data.flatMap((d) => [d.revenue, d.expense]));
    const pow = 10 ** Math.floor(Math.log10(raw));
    const step = [1, 2, 2.5, 5, 10].find((s) => s * pow >= raw) * pow;
    return step;
});
const ticks = computed(() => [0, 0.25, 0.5, 0.75, 1].map((t) => t * max.value));
const y = (v) => pad.top + plotH.value - (Math.max(v, 0) / max.value) * plotH.value;

const band = computed(() => plotW.value / props.data.length);
const barW = computed(() => Math.max(3, Math.min(18, (band.value - 8) / 2 - 1)));
const x = (i) => pad.left + i * band.value + band.value / 2;

// Bar dengan ujung atas membulat 4px, dasar rata di garis nol.
const barPath = (x0, value, w) => {
    const top = y(value);
    const base = y(0);
    const h = base - top;
    if (h <= 0) return '';
    const r = Math.min(4, w / 2, h);
    return `M${x0},${base} V${top + r} Q${x0},${top} ${x0 + r},${top} H${x0 + w - r} Q${x0 + w},${top} ${x0 + w},${top + r} V${base} Z`;
};

const tooltip = computed(() => (hover.value === null ? null : props.data[hover.value]));
const tooltipLeft = computed(() => (hover.value === null ? 0 : (x(hover.value) / W.value) * 100));
</script>

<template>
    <div class="viz-root">
        <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-4 text-xs text-fg-muted">
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm" style="background: var(--series-1)" /> Pendapatan</span>
                <span class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm" style="background: var(--series-2)" /> Beban</span>
            </div>
            <button type="button" class="text-xs font-medium text-accent" @click="showTable = !showTable">{{ showTable ? 'Lihat grafik' : 'Lihat tabel' }}</button>
        </div>

        <div v-if="!showTable" ref="wrap" class="relative" @mouseleave="hover = null">
            <svg :viewBox="`0 0 ${W} ${H}`" :width="W" :height="H" class="block max-w-full" role="img" aria-label="Pendapatan dan beban per bulan">
                <!-- grid & sumbu: tipis dan tidak dominan -->
                <g v-for="t in ticks" :key="t">
                    <line :x1="pad.left" :x2="W - pad.right" :y1="y(t)" :y2="y(t)" class="stroke-border" :stroke-dasharray="t === 0 ? '' : '2 4'" stroke-width="1" />
                    <text :x="pad.left - 8" :y="y(t) + 4" text-anchor="end" class="fill-fg-subtle text-[11px] tabular-nums">{{ moneyShort(t) }}</text>
                </g>
                <g v-for="(d, i) in data" :key="d.month">
                    <rect v-if="hover === i" :x="pad.left + i * band" :y="pad.top" :width="band" :height="plotH" class="fill-surface" />
                    <path :d="barPath(x(i) - barW - 1, d.revenue, barW)" style="fill: var(--series-1)" />
                    <path :d="barPath(x(i) + 1, d.expense, barW)" style="fill: var(--series-2)" />
                    <text v-if="i % labelEvery === (data.length - 1) % labelEvery" :x="x(i)" :y="H - 8" text-anchor="middle" class="fill-fg-subtle text-[11px]">{{ monthLabel(d.month) }}</text>
                    <!-- area hover lebih besar dari bar -->
                    <rect :x="pad.left + i * band" :y="pad.top" :width="band" :height="plotH + pad.bottom" fill="transparent" @mouseenter="hover = i" @focus="hover = i" @click="hover = i" />
                </g>
            </svg>

            <div v-if="tooltip" class="pointer-events-none absolute top-2 z-10 w-48 -translate-x-1/2 rounded-lg border border-border bg-card p-3 text-xs shadow-lg"
                 :style="{ left: `clamp(6rem, ${tooltipLeft}%, calc(100% - 6rem))` }">
                <p class="mb-1.5 font-semibold text-fg">{{ monthLabel(tooltip.month, true) }}</p>
                <p class="flex items-center justify-between gap-2 text-fg-muted"><span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-sm" style="background: var(--series-1)" /> Pendapatan</span><span class="font-medium text-fg tabular-nums">{{ money(tooltip.revenue) }}</span></p>
                <p class="mt-1 flex items-center justify-between gap-2 text-fg-muted"><span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-sm" style="background: var(--series-2)" /> Beban</span><span class="font-medium text-fg tabular-nums">{{ money(tooltip.expense) }}</span></p>
                <p class="mt-1.5 flex justify-between border-t border-border pt-1.5 text-fg-muted"><span>Laba</span><span class="font-semibold tabular-nums" :class="tooltip.profit < 0 ? 'text-danger' : 'text-fg'">{{ money(tooltip.profit) }}</span></p>
            </div>
        </div>

        <div v-else class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-border text-left text-xs text-fg-subtle">
                        <th class="py-2 pr-3 font-medium">Bulan</th>
                        <th class="py-2 pr-3 text-right font-medium">Pendapatan</th>
                        <th class="py-2 pr-3 text-right font-medium">Beban</th>
                        <th class="py-2 text-right font-medium">Laba</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="d in data" :key="d.month" class="border-b border-border/60">
                        <td class="py-2 pr-3">{{ monthLabel(d.month, true) }}</td>
                        <td class="py-2 pr-3 text-right tabular-nums">{{ money(d.revenue) }}</td>
                        <td class="py-2 pr-3 text-right tabular-nums">{{ money(d.expense) }}</td>
                        <td class="py-2 text-right font-medium tabular-nums" :class="{ 'text-danger': d.profit < 0 }">{{ money(d.profit) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>

<style scoped>
.viz-root {
    --series-1: #2a78d6;
    --series-2: #eb6834;
}
:global(.dark) .viz-root {
    --series-1: #3987e5;
    --series-2: #d95926;
}
</style>
