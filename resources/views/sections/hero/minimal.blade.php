{{-- Hero · Minimal (rata kiri, tipografi besar) --}}
<x-section-shell :section="$section" :style="$style">
    @if ($content['badge'])
        <p class="eyebrow" data-reveal>{{ $content['badge'] }}</p>
    @endif

    @if ($content['title'])
        <h1 class="mt-6 max-w-5xl text-[2.75rem] leading-[1.02] font-semibold tracking-[-0.045em] text-balance sm:text-7xl lg:text-[5.5rem]" data-reveal style="--d: 80ms">
            {!! highlight_text($content['title'], $content['highlight']) !!}
        </h1>
    @endif

    <div class="mt-12 flex flex-col gap-8 border-t border-border pt-8 md:mt-16 md:flex-row md:items-end md:justify-between" data-reveal style="--d: 180ms">
        @if ($content['subtitle'])
            <p class="lead max-w-xl">{{ $content['subtitle'] }}</p>
        @endif
        <x-cta-buttons :primary="$content['primary_cta']" :secondary="$content['secondary_cta']" />
    </div>

    @if ($content['image'])
        <div class="mt-12 md:mt-16" data-reveal style="--d: 260ms">
            <x-img :path="$content['image']" :alt="$content['title']" eager sizes="100vw" class="aspect-[16/9] w-full rounded-card border border-border object-cover" />
        </div>
    @endif
</x-section-shell>
