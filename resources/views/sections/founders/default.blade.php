{{-- Founder · Kartu --}}
@php
    $count = $founders->count();
    $grid = match (true) {
        $count === 1 => 'mx-auto max-w-sm',
        $count === 2 => 'mx-auto max-w-4xl sm:grid-cols-2',
        $count === 4 => 'sm:grid-cols-2 lg:grid-cols-4',
        default => 'sm:grid-cols-2 lg:grid-cols-3',
    };
@endphp
<x-section-shell :section="$section" :style="$style">
    <x-section-heading :eyebrow="$content['eyebrow']" :title="$content['title']" :subtitle="$content['subtitle']" :centered="$style['centered']" />

    @if ($count)
        <div class="mt-12 grid gap-x-6 gap-y-12 md:mt-16 {{ $grid }}">
            @foreach ($founders as $founder)
                <article class="group" data-reveal style="--d: {{ ($loop->index % 3) * 80 }}ms">
                    <div class="overflow-hidden rounded-card border border-border bg-surface">
                        <x-img :path="$founder->photo" :alt="$founder->name" :placeholder="initials($founder->name)"
                               sizes="(min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw"
                               class="aspect-[4/5] w-full object-cover grayscale-[15%] transition duration-700 group-hover:scale-[1.02] group-hover:grayscale-0 [&>span]:text-5xl" />
                    </div>
                    <div class="mt-5">
                        <h3 class="text-lg font-semibold tracking-tight">{{ $founder->name }}</h3>
                        @if ($founder->role)
                            <p class="mt-0.5 text-sm font-medium text-accent">{{ $founder->role }}</p>
                        @endif
                        @if ($founder->bio)
                            <p class="mt-3 line-clamp-4 text-[15px] leading-relaxed text-fg-muted">{{ $founder->bio }}</p>
                        @endif
                        @if ($founder->socialLinks())
                            <x-social-links :links="$founder->socialLinks()" size="size-9" class="mt-4" />
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    @else
        <p class="mt-12 rounded-card border border-dashed border-border-strong px-6 py-14 text-center text-fg-muted">{{ __('site.founders.empty') }}</p>
    @endif
</x-section-shell>
