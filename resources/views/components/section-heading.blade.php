@props(['eyebrow' => null, 'title' => null, 'subtitle' => null, 'centered' => false, 'level' => 'h2'])
@if (filled($eyebrow) || filled($title) || filled($subtitle) || $slot->isNotEmpty())
    <div {{ $attributes->class([
        'flex flex-col gap-6',
        'items-center text-center' => $centered,
        'md:flex-row md:items-end md:justify-between' => ! $centered && $slot->isNotEmpty(),
    ]) }}>
        <div @class(['max-w-2xl', 'mx-auto' => $centered])>
            @if (filled($eyebrow))
                <p class="eyebrow" data-reveal>{{ $eyebrow }}</p>
            @endif
            @if (filled($title))
                <{{ $level }} class="heading-lg mt-4" data-reveal style="--d: 60ms">{{ $title }}</{{ $level }}>
            @endif
            @if (filled($subtitle))
                <p class="lead mt-5" data-reveal style="--d: 120ms">{{ $subtitle }}</p>
            @endif
        </div>

        @if ($slot->isNotEmpty())
            <div class="shrink-0" data-reveal style="--d: 160ms">{{ $slot }}</div>
        @endif
    </div>
@endif
