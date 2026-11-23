<script setup>
// Upload gambar ke disk uploads (POST /app/cms/uploads) → nilai = path. Mode multiple = galeri.
import { computed, ref } from 'vue';
import AppIcon from '../AppIcon.vue';
import { uploadUrl } from './schema.js';

const model = defineModel({ default: null });
const props = defineProps({ multiple: Boolean, max: { type: Number, default: 24 } });

const input = ref(null);
const busy = ref(false);
const error = ref('');
const items = computed(() => (props.multiple ? (Array.isArray(model.value) ? model.value : []) : model.value ? [model.value] : []));
const canAdd = computed(() => (props.multiple ? items.value.length < props.max : !model.value));

async function upload(file) {
    const body = new FormData();
    body.append('file', file);
    const response = await fetch(route('admin.uploads.store'), {
        method: 'POST',
        body,
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.errors?.file?.[0] ?? data.message ?? 'Upload gagal.');
    return data.path;
}

async function pick(event) {
    const files = Array.from(event.target.files ?? []);
    event.target.value = '';
    if (!files.length) return;
    busy.value = true;
    error.value = '';
    try {
        if (props.multiple) {
            const room = props.max - items.value.length;
            const paths = [];
            for (const file of files.slice(0, room)) paths.push(await upload(file));
            model.value = [...items.value, ...paths];
        } else {
            model.value = await upload(files[0]);
        }
    } catch (e) {
        error.value = e.message;
    } finally {
        busy.value = false;
    }
}

const remove = (i) => (props.multiple ? (model.value = items.value.filter((_, j) => j !== i)) : (model.value = null));
const move = (i, dir) => {
    const list = [...items.value];
    const j = i + dir;
    if (j < 0 || j >= list.length) return;
    [list[i], list[j]] = [list[j], list[i]];
    model.value = list;
};
</script>

<template>
    <div>
        <div class="flex flex-wrap gap-3">
            <figure v-for="(path, i) in items" :key="path" class="group relative overflow-hidden rounded-lg border border-border bg-surface" :class="multiple ? 'size-28' : 'h-36 w-full max-w-xs'">
                <img :src="uploadUrl(path)" alt="" class="size-full object-cover" loading="lazy" />
                <div class="absolute inset-x-0 bottom-0 flex justify-end gap-1 bg-gradient-to-t from-black/60 p-1.5 opacity-100 transition sm:opacity-0 sm:group-hover:opacity-100">
                    <template v-if="multiple">
                        <button type="button" class="rounded bg-black/50 p-1 text-white" aria-label="Geser kiri" :disabled="i === 0" @click="move(i, -1)"><AppIcon name="chevron-left" class="size-3.5" /></button>
                        <button type="button" class="rounded bg-black/50 p-1 text-white" aria-label="Geser kanan" :disabled="i === items.length - 1" @click="move(i, 1)"><AppIcon name="chevron-right" class="size-3.5" /></button>
                    </template>
                    <button v-else type="button" class="rounded bg-black/50 px-2 py-1 text-xs text-white" @click="input.click()">Ganti</button>
                    <button type="button" class="rounded bg-black/50 p-1 text-white" aria-label="Hapus gambar" @click="remove(i)"><AppIcon name="trash" class="size-3.5" /></button>
                </div>
            </figure>
            <button v-if="canAdd" type="button" :disabled="busy" class="flex flex-col items-center justify-center gap-1 rounded-lg border border-dashed border-border-strong text-xs text-fg-muted transition hover:border-accent hover:text-fg"
                    :class="multiple ? 'size-28' : 'h-28 w-full max-w-xs'" @click="input.click()">
                <AppIcon :name="busy ? 'refresh' : 'upload'" class="size-5" :class="{ 'animate-spin': busy }" />
                {{ busy ? 'Mengunggah…' : multiple ? 'Tambah gambar' : 'Pilih gambar' }}
            </button>
        </div>
        <input ref="input" type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="hidden" :multiple="multiple" @change="pick" />
        <p v-if="error" class="mt-1.5 text-[13px] text-danger">{{ error }}</p>
    </div>
</template>
