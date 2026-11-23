{{-- Testimonial · Grid kartu (masonry) --}}
<x-section-shell :section="$section" :style="$style">
    <x-section-heading :eyebrow="$content['eyebrow']" :title="$content['title']" :subtitle="$content['subtitle']" :centered="$style['centered']" />

    @if ($testimonials->isNotEmpty())
        <div @class([
            'mt-12 gap-4 md:mt-16 [&>*]:mb-4 [&>*]:break-inside-avoid',
            'columns-1 md:columns-2 lg:columns-3' => $testimonials->count() >= 3,
            'columns-1 md:columns-2' => $testimonials->count() === 2,
            'mx-auto max-w-2xl' => $testimonials->count() === 1,
        ])>
            @foreach ($testimonials as $testimonial)
                <x-testimonial-card :testimonial="$testimonial" data-reveal style="--d: {{ ($loop->index % 3) * 80 }}ms" />
            @endforeach
        </div>
    @else
        <p class="mt-12 rounded-card border border-dashed border-border-strong px-6 py-14 text-center text-fg-muted">{{ __('site.testimonials.empty') }}</p>
    @endif
</x-section-shell>
