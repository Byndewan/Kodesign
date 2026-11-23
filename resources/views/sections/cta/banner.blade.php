{{-- CTA · Banner penuh (cocok dengan latar Brand / Gelap / Gambar) --}}
<x-section-shell :section="$section" :style="$style">
    <div @class([
        'flex flex-col gap-8',
        'items-center text-center' => $style['centered'],
        'md:flex-row md:items-end md:justify-between' => ! $style['centered'],
    ]) data-reveal>
        <div @class(['max-w-2xl', 'mx-auto' => $style['centered']])>
            @if ($content['title'])
                <h2 class="heading-lg">{{ $content['title'] }}</h2>
            @endif
            @if ($content['subtitle'])
                <p class="lead mt-5">{{ $content['subtitle'] }}</p>
            @endif
        </div>
        <x-cta-buttons :primary="$content['primary_cta']" :secondary="$content['secondary_cta']" class="{{ $style['centered'] ? 'justify-center' : 'shrink-0' }}" />
    </div>
</x-section-shell>
