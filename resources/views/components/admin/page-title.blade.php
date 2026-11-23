@props(['title', 'description' => null])
<div class="min-w-0">
    <h1 class="truncate text-xl font-semibold tracking-tight sm:text-2xl">{{ $title }}</h1>
    @if ($description)
        <p class="mt-1 text-sm text-fg-muted">{{ $description }}</p>
    @endif
</div>
