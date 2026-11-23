{{-- About · Split teks & gambar --}}
@php
    $stats = array_values(array_filter($content['stats'], fn ($s) => filled($s['value'])));
    $values = array_values(array_filter($content['values'], fn ($v) => filled($v['title'])));
    $hasCta = filled($content['cta']['label']) && filled($content['cta']['url']);
@endphp
<x-section-shell :section="$section" :style="$style">
    <div class="grid items-center gap-12 lg:grid-cols-12 lg:gap-16">
        <div class="{{ $content['image'] ? 'lg:col-span-6' : 'max-w-3xl lg:col-span-12' }}">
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
                <x-cta-buttons :primary="$content['cta']" size="" class="mt-8" data-reveal style="--d: 180ms" />
            @endif
        </div>

        @if ($content['image'])
            <div class="lg:col-span-6" data-reveal style="--d: 120ms">
                <x-img :path="$content['image']" :alt="$content['title']" sizes="(min-width: 1024px) 50vw, 100vw"
                       class="aspect-[4/3] w-full rounded-card border border-border object-cover lg:aspect-[4/5]" />
            </div>
        @endif
    </div>

    @if ($stats)
        <dl class="mt-16 grid grid-cols-2 gap-x-6 gap-y-10 border-t border-border pt-10 md:mt-20 {{ \App\Support\Grid::cols(count($stats)) }}">
            @foreach ($stats as $stat)
                <div class="flex flex-col-reverse" data-reveal style="--d: {{ $loop->index * 70 }}ms">
                    <dt class="mt-2 text-sm text-fg-muted">{{ $stat['label'] }}</dt>
                    <dd class="text-4xl font-semibold tracking-tight text-fg tabular-nums md:text-5xl">{{ $stat['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    @endif

    @if ($values)
        <div class="mt-16 grid gap-4 sm:grid-cols-2 md:mt-20 {{ \App\Support\Grid::cols(count($values), 3, 'lg') }}">
            @foreach ($values as $value)
                <div class="card p-6 md:p-7" data-reveal style="--d: {{ $loop->index * 70 }}ms">
                    <span class="inline-flex size-11 items-center justify-center rounded-xl bg-accent-soft text-accent">
                        <x-icon :name="$value['icon']" />
                    </span>
                    <h3 class="mt-5 text-lg font-semibold tracking-tight">{{ $value['title'] }}</h3>
                    @if ($value['description'])
                        <p class="mt-2 text-[15px] leading-relaxed text-fg-muted">{{ $value['description'] }}</p>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</x-section-shell>
