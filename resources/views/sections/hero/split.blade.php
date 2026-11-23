{{-- Hero · Split + gambar --}}
<x-section-shell :section="$section" :style="$style">
    <div class="grid items-center gap-12 lg:grid-cols-12 lg:gap-16">
        <div class="lg:col-span-6">
            @if ($content['badge'])
                <span class="chip" data-reveal>
                    <span class="size-1.5 rounded-full bg-accent" aria-hidden="true"></span>
                    {{ $content['badge'] }}
                </span>
            @endif

            @if ($content['title'])
                <h1 class="heading-xl mt-6 lg:text-[4rem]" data-reveal style="--d: 80ms">{!! highlight_text($content['title'], $content['highlight']) !!}</h1>
            @endif

            @if ($content['subtitle'])
                <p class="lead mt-6 max-w-xl" data-reveal style="--d: 160ms">{{ $content['subtitle'] }}</p>
            @endif

            <x-cta-buttons :primary="$content['primary_cta']" :secondary="$content['secondary_cta']" class="mt-9" data-reveal style="--d: 240ms" />
        </div>

        <div class="lg:col-span-6" data-reveal style="--d: 200ms">
            <div class="relative">
                <div class="absolute -inset-4 -z-10 rounded-[calc(var(--radius-card)*1.4)] bg-accent-soft blur-2xl" aria-hidden="true"></div>
                <x-img
                    :path="$content['image']"
                    :alt="$content['title']"
                    eager
                    sizes="(min-width: 1024px) 50vw, 100vw"
                    :placeholder="$settings->siteName()"
                    class="aspect-[4/3] w-full rounded-card border border-border object-cover lg:aspect-[5/6]"
                />
            </div>
        </div>
    </div>
</x-section-shell>
