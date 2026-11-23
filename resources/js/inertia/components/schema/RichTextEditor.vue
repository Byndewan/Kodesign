<script setup>
// Editor teks kaya (Tiptap). Nilai = HTML; dibersihkan lagi di server (HtmlSanitizer).
import { onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import AppIcon from '../AppIcon.vue';

const model = defineModel({ type: [String, null], default: '' });
defineProps({ placeholder: { type: String, default: '' }, invalid: Boolean });

const element = ref(null);
const active = reactive({});
let editor = null;

const refresh = () => {
    if (!editor) return;
    Object.assign(active, {
        bold: editor.isActive('bold'),
        italic: editor.isActive('italic'),
        underline: editor.isActive('underline'),
        h2: editor.isActive('heading', { level: 2 }),
        h3: editor.isActive('heading', { level: 3 }),
        bullet: editor.isActive('bulletList'),
        ordered: editor.isActive('orderedList'),
        quote: editor.isActive('blockquote'),
        link: editor.isActive('link'),
    });
};

onMounted(() => {
    editor = new Editor({
        element: element.value,
        extensions: [StarterKit.configure({ heading: { levels: [2, 3] }, link: { openOnClick: false, autolink: true, defaultProtocol: 'https' } })],
        content: model.value || '',
        editorProps: { attributes: { class: 'prose-k prose-admin min-h-40 px-4 py-3 outline-none' } },
        onUpdate: ({ editor: ed }) => (model.value = ed.isEmpty ? '' : ed.getHTML()),
        onTransaction: refresh,
    });
    refresh();
});
onBeforeUnmount(() => editor?.destroy());

// Nilai berubah dari luar (mis. pindah tab bahasa) → isi ulang editor.
watch(model, (value) => {
    if (!editor) return;
    const current = editor.isEmpty ? '' : editor.getHTML();
    if ((value || '') !== current) editor.commands.setContent(value || '', { emitUpdate: false });
});

const run = (command) => {
    if (!editor) return;
    const chain = editor.chain().focus();
    ({
        bold: () => chain.toggleBold(),
        italic: () => chain.toggleItalic(),
        underline: () => chain.toggleUnderline(),
        h2: () => chain.toggleHeading({ level: 2 }),
        h3: () => chain.toggleHeading({ level: 3 }),
        bullet: () => chain.toggleBulletList(),
        ordered: () => chain.toggleOrderedList(),
        quote: () => chain.toggleBlockquote(),
        undo: () => chain.undo(),
        redo: () => chain.redo(),
    })[command]?.().run();
};
const link = () => {
    if (!editor) return;
    const previous = editor.getAttributes('link').href ?? '';
    const url = window.prompt('URL tautan (kosongkan untuk menghapus)', previous);
    if (url === null) return;
    if (url.trim() === '') editor.chain().focus().extendMarkRange('link').unsetLink().run();
    else if (/^(https?:|mailto:|tel:|\/|#)/i.test(url.trim())) editor.chain().focus().extendMarkRange('link').setLink({ href: url.trim() }).run();
};
const tools = [
    { cmd: 'bold', label: 'B', title: 'Tebal', cls: 'font-bold' },
    { cmd: 'italic', label: 'I', title: 'Miring', cls: 'italic' },
    { cmd: 'underline', label: 'U', title: 'Garis bawah', cls: 'underline' },
    { cmd: 'h2', label: 'H2', title: 'Judul' },
    { cmd: 'h3', label: 'H3', title: 'Subjudul' },
    { cmd: 'bullet', icon: 'list', title: 'Daftar' },
    { cmd: 'ordered', label: '1.', title: 'Daftar bernomor' },
    { cmd: 'quote', icon: 'quote', title: 'Kutipan' },
];
</script>

<template>
    <div class="overflow-hidden rounded-lg border bg-bg" :class="invalid ? 'border-danger' : 'border-border-strong'">
        <div class="flex flex-wrap items-center gap-0.5 border-b border-border bg-surface/60 p-1">
            <button v-for="t in tools" :key="t.cmd" type="button" :title="t.title" :aria-pressed="!!active[t.cmd]"
                    class="inline-flex h-8 min-w-8 items-center justify-center rounded-md px-1.5 text-sm transition hover:bg-surface-2" :class="[t.cls, active[t.cmd] ? 'bg-surface-2 text-fg' : 'text-fg-muted']" @click="run(t.cmd)">
                <AppIcon v-if="t.icon" :name="t.icon" class="size-4" /><template v-else>{{ t.label }}</template>
            </button>
            <button type="button" title="Tautan" :aria-pressed="!!active.link" class="inline-flex h-8 min-w-8 items-center justify-center rounded-md hover:bg-surface-2" :class="active.link ? 'bg-surface-2 text-fg' : 'text-fg-muted'" @click="link">
                <AppIcon name="link" class="size-4" />
            </button>
            <span class="flex-1" />
            <button type="button" title="Urungkan" class="inline-flex size-8 items-center justify-center rounded-md text-fg-muted hover:bg-surface-2" @click="run('undo')"><AppIcon name="undo" class="size-4" /></button>
        </div>
        <div ref="element" :data-placeholder="placeholder" />
    </div>
</template>
