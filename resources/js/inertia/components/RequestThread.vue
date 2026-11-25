<script setup>
// Satu permintaan/revisi + diskusinya. Dipakai di portal klien & back-office.
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppIcon from './AppIcon.vue';
import StatusBadge from './StatusBadge.vue';
import FileList from './FileList.vue';
import { dateTime, initials, relative } from '../lib/format';

const props = defineProps({
    request: { type: Object, required: true },
    // null = diskusi ditutup (mis. project dibatalkan): riwayat tetap terlihat, form balasan disembunyikan.
    commentUrl: { type: String, default: null },
    viewer: { type: String, default: 'client' }, // client | team
    open: { type: Boolean, default: false },
    labels: { type: Object, required: true }, // { comments, placeholder, send, you, team }
});

const expanded = ref(props.open);
const form = useForm({ body: '' });

const submit = () => form.post(props.commentUrl, { preserveScroll: true, onSuccess: () => form.reset() });

const isMine = (author) => (props.viewer === 'client' ? author.type === 'client' : author.type === 'team');
</script>

<template>
    <article :id="`request-${request.id}`" class="admin-card overflow-hidden">
        <button type="button" class="flex w-full items-start gap-3 p-4 text-left hover:bg-surface/50" :aria-expanded="expanded" @click="expanded = !expanded">
            <span class="mt-0.5 inline-flex h-6 min-w-8 items-center justify-center rounded-md bg-surface-2 px-1.5 text-xs font-semibold text-fg-muted tabular-nums">#{{ request.number }}</span>
            <span class="min-w-0 flex-1">
                <span class="block font-medium">{{ request.title }}</span>
                <span class="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-fg-subtle">
                    <StatusBadge :status="request.type" :dot="false" />
                    <StatusBadge :status="request.priority" :dot="false" />
                    <span>· {{ request.author.name }} · {{ relative(request.created_at) }}</span>
                    <span v-if="request.comments.length">· <AppIcon name="message" class="inline size-3" /> {{ request.comments.length }}</span>
                </span>
            </span>
            <StatusBadge :status="request.status" />
            <AppIcon name="chevron-down" class="mt-0.5 size-4 shrink-0 text-fg-subtle transition" :class="{ 'rotate-180': expanded }" />
        </button>

        <div v-if="expanded" class="border-t border-border bg-surface/30 p-4">
            <slot name="actions" />

            <p v-if="request.description" class="text-sm leading-relaxed whitespace-pre-wrap">{{ request.description }}</p>
            <FileList v-if="request.files.length" :files="request.files" compact class="mt-3" />

            <h4 class="mt-5 text-xs font-semibold tracking-wide text-fg-subtle uppercase">{{ labels.comments }}</h4>
            <ul class="mt-3 space-y-3">
                <li v-for="comment in request.comments" :key="comment.id" class="flex gap-2.5" :class="{ 'flex-row-reverse text-right': isMine(comment.author) }">
                    <span class="inline-flex size-7 shrink-0 items-center justify-center rounded-full text-[10px] font-semibold"
                          :class="comment.author.type === 'client' ? 'bg-accent-soft text-accent' : 'bg-surface-2 text-fg'">{{ initials(comment.author.name) }}</span>
                    <div class="max-w-[85%]">
                        <div class="inline-block rounded-2xl px-3.5 py-2 text-left text-sm leading-relaxed break-words whitespace-pre-wrap"
                             :class="isMine(comment.author) ? 'bg-fg text-bg' : 'border border-border bg-card'">{{ comment.body }}</div>
                        <p class="mt-1 text-[11px] text-fg-subtle" :title="dateTime(comment.created_at)">
                            {{ isMine(comment.author) ? labels.you : comment.author.type === 'team' ? labels.team : comment.author.name }} · {{ relative(comment.created_at) }}
                        </p>
                    </div>
                </li>
            </ul>

            <form v-if="commentUrl" class="mt-4 flex items-end gap-2" @submit.prevent="submit">
                <textarea v-model="form.body" rows="2" maxlength="5000" :placeholder="labels.placeholder" class="admin-input flex-1 resize-y"
                          @keydown.enter.ctrl.prevent="submit" @keydown.enter.meta.prevent="submit" />
                <button type="submit" class="admin-btn admin-btn-primary h-10" :disabled="form.processing || !form.body.trim()">
                    <AppIcon name="send" class="size-4" /><span class="hidden sm:inline">{{ labels.send }}</span>
                </button>
            </form>
            <p v-if="form.errors.body" class="mt-1 text-xs text-danger">{{ form.errors.body }}</p>
        </div>
    </article>
</template>
