{{-- About · Tengah --}}
@php
    $stats = array_values(array_filter($content['stats'], fn ($s) => filled($s['value'])));
    $values = array_values(array_filter($content['values'], fn ($v) => filled($v['title'])));
    $hasCta = filled($content['cta']['label']) && filled($content['cta']['url']);
@endphp
<x-section-shell :section="$section" :style="$style">
    <div class="mx-auto max-w-3xl text-center">
        @if ($content['eyebrow'])
            <p class="eyebrow" data-reveal>{{ $content['eyebrow'] }}</p>
        @endif
        @if ($content['title'])
            <h2 class="heading-lg mt-4" data-reveal style="--d: 60ms">{{ $content['title'] }}</h2>
        @endif
        @if ($content['body'])
            <div class="prose-k mt-6" data-reveal style="--d: 120ms">{!! $content['body'] !!}</div>
        @endif
        @if ($hasCta)
            <x-cta-buttons :primary="$content['cta']" size="" class="mt-8 justify-center" data-reveal style="--d: 180ms" />
        @endif
    </div>

    @if ($content['image'])
        <div class="mt-14 md:mt-16" data-reveal style="--d: 160ms">
            <x-img :path="$content['image']" :alt="$content['title']" sizes="(min-width: 1280px) 1152px, 100vw"
                   class="aspect-[16/9] w-full rounded-card border border-border object-cover" />
        </div>
    @endif

    @if ($stats)
        <dl class="mx-auto mt-14 grid max-w-4xl grid-cols-2 gap-px overflow-hidden rounded-card border border-border bg-border md:mt-16 {{ \App\Support\Grid::cols(count($stats)) }}">
            @foreach ($stats as $stat)
                <div class="flex flex-col-reverse bg-card px-6 py-8 text-center" data-reveal style="--d: {{ $loop->index * 70 }}ms">
                    <dt class="mt-2 text-sm text-fg-muted">{{ $stat['label'] }}</dt>
                    <dd class="text-4xl font-semibold tracking-tight tabular-nums">{{ $stat['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    @endif

    @if ($values)
        <div class="mt-14 grid gap-8 sm:grid-cols-2 md:mt-16 {{ \App\Support\Grid::cols(count($values), 3, 'lg') }}">
            @foreach ($values as $value)
                <div class="text-center" data-reveal style="--d: {{ $loop->index * 70 }}ms">
                    <span class="mx-auto inline-flex size-12 items-center justify-center rounded-full bg-accent-soft text-accent">
                        <x-icon :name="$value['icon']" />
                    </span>
                    <h3 class="mt-4 text-lg font-semibold tracking-tight">{{ $value['title'] }}</h3>
                    @if ($value['description'])
                        <p class="mx-auto mt-2 max-w-xs text-[15px] leading-relaxed text-fg-muted">{{ $value['description'] }}</p>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</x-section-shell>
