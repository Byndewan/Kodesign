{{-- Layanan · Kartu grid --}}
@php
    $items = array_values(array_filter($content['items'], fn ($i) => filled($i['title'])));
    $columns = (int) ($content['columns'] ?: 3);
@endphp
<x-section-shell :section="$section" :style="$style">
    <x-section-heading :eyebrow="$content['eyebrow']" :title="$content['title']" :subtitle="$content['subtitle']" :centered="$style['centered']" />

    @if ($items)
        <div class="mt-12 grid gap-4 sm:grid-cols-2 md:mt-16 {{ \App\Support\Grid::cols(count($items), $columns, 'lg') }}">
            @foreach ($items as $item)
                <div class="card group p-6 transition duration-300 hover:-translate-y-0.5 hover:border-border-strong md:p-7" data-reveal style="--d: {{ ($loop->index % 4) * 70 }}ms">
                    <span class="inline-flex size-11 items-center justify-center rounded-xl bg-accent-soft text-accent transition group-hover:bg-accent group-hover:text-accent-fg">
                        <x-icon :name="$item['icon']" />
                    </span>
                    <h3 class="mt-6 text-lg font-semibold tracking-tight">{{ $item['title'] }}</h3>
                    @if ($item['description'])
                        <p class="mt-2 text-[15px] leading-relaxed text-fg-muted">{{ $item['description'] }}</p>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</x-section-shell>
