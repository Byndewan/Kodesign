{{-- CTA · Panel --}}
@php
    // Panel berwarna brand, kecuali section-nya sendiri sudah brand/gelap.
    $panelTone = in_array($style['background'], ['brand', 'dark', 'image'], true) ? 'bg-card border border-border' : 'tone-brand';
@endphp
<x-section-shell :section="$section" :style="$style">
    <div class="relative isolate overflow-hidden rounded-[calc(var(--radius-card)*1.4)] px-6 py-14 sm:px-12 md:py-20 {{ $panelTone }} {{ $style['centered'] ? 'text-center' : '' }}" data-reveal>
        <div class="pointer-events-none absolute -top-24 -right-24 -z-10 size-72 rounded-full bg-accent-fg/10 blur-3xl" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -bottom-32 -left-16 -z-10 size-80 rounded-full bg-accent-fg/10 blur-3xl" aria-hidden="true"></div>

        <div @class(['max-w-2xl', 'mx-auto' => $style['centered']])>
            @if ($content['title'])
                <h2 class="heading-lg">{{ $content['title'] }}</h2>
            @endif
            @if ($content['subtitle'])
                <p class="lead mt-5">{{ $content['subtitle'] }}</p>
            @endif
        </div>

        <x-cta-buttons :primary="$content['primary_cta']" :secondary="$content['secondary_cta']" class="mt-9 {{ $style['centered'] ? 'justify-center' : '' }}" />
    </div>
</x-section-shell>
