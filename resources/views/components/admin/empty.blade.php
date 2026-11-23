@props(['icon' => 'inbox', 'title', 'text' => null])
<div {{ $attributes->merge(['class' => 'admin-card flex flex-col items-center px-6 py-14 text-center']) }}>
    <span class="inline-flex size-12 items-center justify-center rounded-full bg-surface text-fg-subtle">
        <x-icon :name="$icon" />
    </span>
    <p class="mt-4 font-medium">{{ $title }}</p>
    @if ($text)
        <p class="mt-1 max-w-sm text-sm text-fg-muted">{{ $text }}</p>
    @endif
    @if ($slot->isNotEmpty())
        <div class="mt-5">{{ $slot }}</div>
    @endif
</div>
