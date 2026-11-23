{{-- Statistik --}}
@php
    $items = array_values(array_filter($content['items'], fn ($i) => filled($i['value'])));
@endphp
<x-section-shell :section="$section" :style="$style">
    <x-section-heading :eyebrow="$content['eyebrow']" :title="$content['title']" :centered="$style['centered']" class="mb-12 md:mb-14" />

    @if ($items)
        <dl class="grid grid-cols-2 gap-px overflow-hidden rounded-card border border-border bg-border {{ \App\Support\Grid::cols(count($items), 4, 'lg') }}">
            @foreach ($items as $item)
                <div class="flex flex-col-reverse justify-end bg-card p-6 md:p-8 {{ $style['centered'] ? 'text-center' : '' }}" data-reveal style="--d: {{ $loop->index * 70 }}ms">
                    @if ($item['description'])
                        <p class="mt-2 text-sm leading-relaxed text-fg-subtle">{{ $item['description'] }}</p>
                    @endif
                    <dt class="mt-3 text-[15px] font-medium text-fg-muted">{{ $item['label'] }}</dt>
                    <dd class="text-4xl font-semibold tracking-[-0.03em] tabular-nums md:text-5xl">{{ $item['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    @endif
</x-section-shell>
