{{-- Layanan · Daftar bernomor --}}
@php
    $items = array_values(array_filter($content['items'], fn ($i) => filled($i['title'])));
@endphp
<x-section-shell :section="$section" :style="$style">
    <div class="grid gap-12 lg:grid-cols-12 lg:gap-16">
        <div class="lg:col-span-5">
            <div class="lg:sticky lg:top-28">
                <x-section-heading :eyebrow="$content['eyebrow']" :title="$content['title']" :subtitle="$content['subtitle']" />
            </div>
        </div>

        @if ($items)
            <ol class="border-t border-border lg:col-span-7">
                @foreach ($items as $item)
                    <li class="group grid grid-cols-[auto_1fr] gap-x-6 gap-y-2 border-b border-border py-7 md:gap-x-10 md:py-9" data-reveal style="--d: {{ ($loop->index % 4) * 60 }}ms">
                        <span class="pt-1 text-sm font-medium text-fg-subtle tabular-nums">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                        <div>
                            <h3 class="flex items-center gap-3 text-xl font-semibold tracking-tight md:text-2xl">
                                {{ $item['title'] }}
                                <x-icon :name="$item['icon']" class="size-5 text-accent opacity-0 transition group-hover:opacity-100" />
                            </h3>
                            @if ($item['description'])
                                <p class="mt-2 max-w-xl text-[15px] leading-relaxed text-fg-muted">{{ $item['description'] }}</p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
</x-section-shell>
