{{-- Hero · Tengah --}}
<x-section-shell :section="$section" :style="$style">
    @if (in_array($style['background'], ['default', 'muted', 'brand-soft'], true))
        <div class="bg-grid pointer-events-none absolute inset-0 -z-10 opacity-60" aria-hidden="true"></div>
    @endif

    <div @class([
        'flex flex-col',
        'mx-auto max-w-4xl items-center text-center' => $style['centered'],
        'max-w-3xl' => ! $style['centered'],
    ])>
        @if ($content['badge'])
            <span class="chip" data-reveal>
                <span class="size-1.5 rounded-full bg-accent" aria-hidden="true"></span>
                {{ $content['badge'] }}
            </span>
        @endif

        @if ($content['title'])
            <h1 class="heading-xl mt-6" data-reveal style="--d: 80ms">{!! highlight_text($content['title'], $content['highlight']) !!}</h1>
        @endif

        @if ($content['subtitle'])
            <p @class(['lead mt-6 max-w-2xl', 'mx-auto' => $style['centered']]) data-reveal style="--d: 160ms">{{ $content['subtitle'] }}</p>
        @endif

        <x-cta-buttons
            :primary="$content['primary_cta']"
            :secondary="$content['secondary_cta']"
            class="mt-9 {{ $style['centered'] ? 'justify-center' : '' }}"
            data-reveal
            style="--d: 240ms"
        />
    </div>

    @if ($content['image'])
        <div class="mt-14 md:mt-20" data-reveal style="--d: 320ms">
            <div class="overflow-hidden rounded-card border border-border bg-surface shadow-2xl shadow-black/5 dark:shadow-black/40">
                <x-img :path="$content['image']" :alt="$content['title']" eager sizes="(min-width: 1280px) 1152px, 100vw" class="w-full object-cover" />
            </div>
        </div>
    @endif
</x-section-shell>
