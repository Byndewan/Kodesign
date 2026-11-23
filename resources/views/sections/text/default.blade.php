{{-- Teks bebas --}}
<x-section-shell :section="$section" :style="$style">
    <x-section-heading :eyebrow="$content['eyebrow']" :title="$content['title']" :centered="$style['centered']" />

    @if ($content['body'])
        <div @class(['prose-k', 'mt-8' => filled($content['title']) || filled($content['eyebrow']), 'mx-auto text-center' => $style['centered']]) data-reveal style="--d: 120ms">
            {!! $content['body'] !!}
        </div>
    @endif
</x-section-shell>
