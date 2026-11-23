{{-- Testimonial · Spotlight (satu per satu) --}}
<x-section-shell :section="$section" :style="$style">
    <x-section-heading :eyebrow="$content['eyebrow']" :title="$content['title']" :subtitle="$content['subtitle']" centered />

    @if ($testimonials->isNotEmpty())
        <div
            x-data="spotlight({{ $testimonials->count() }})"
            x-init="start()"
            @mouseenter="stop()" @mouseleave="start()" @focusin="stop()"
            class="mx-auto mt-12 max-w-3xl text-center md:mt-16"
            data-reveal
            aria-roledescription="carousel"
        >
            <x-icon name="quote" class="mx-auto size-9 text-accent opacity-80" stroke="1.25" />

            <div class="relative mt-6 grid">
                @foreach ($testimonials as $testimonial)
                    <figure
                        class="col-start-1 row-start-1 transition-opacity duration-500"
                        :class="index === {{ $loop->index }} ? 'opacity-100' : 'pointer-events-none opacity-0'"
                        @unless ($loop->first) x-cloak @endunless
                        :aria-hidden="(index !== {{ $loop->index }}).toString()"
                        aria-roledescription="slide"
                    >
                        <blockquote class="text-xl leading-relaxed font-medium tracking-tight text-balance text-fg md:text-[1.75rem] md:leading-[1.45]">
                            <p>“{{ $testimonial->quote }}”</p>
                        </blockquote>
                        <figcaption class="mt-8">
                            <p class="font-semibold text-fg">{{ $testimonial->name }}</p>
                            @if ($testimonial->byline())
                                <p class="mt-0.5 text-sm text-fg-subtle">{{ $testimonial->byline() }}</p>
                            @endif
                        </figcaption>
                    </figure>
                @endforeach
            </div>

            @if ($testimonials->count() > 1)
                <div class="mt-10 flex items-center justify-center gap-4">
                    <button type="button" class="btn-icon border border-border" @click="prev()" aria-label="{{ __('site.testimonials.previous') }}">
                        <x-icon name="arrow-left" class="size-4" />
                    </button>
                    <div class="flex items-center -space-x-2">
                        @foreach ($testimonials as $testimonial)
                            <button type="button" @click="go({{ $loop->index }})"
                                    class="relative rounded-full ring-2 ring-bg transition"
                                    :class="index === {{ $loop->index }} ? 'z-10 scale-110 opacity-100' : 'opacity-50 hover:opacity-80'"
                                    aria-label="{{ $testimonial->name }}">
                                <x-img :path="$testimonial->avatar" :alt="$testimonial->name" :placeholder="initials($testimonial->name)" sizes="40px"
                                       class="size-10 rounded-full object-cover [&>span]:text-xs" />
                            </button>
                        @endforeach
                    </div>
                    <button type="button" class="btn-icon border border-border" @click="next()" aria-label="{{ __('site.testimonials.next') }}">
                        <x-icon name="arrow-right" class="size-4" />
                    </button>
                </div>
            @endif
        </div>
    @else
        <p class="mx-auto mt-12 max-w-2xl rounded-card border border-dashed border-border-strong px-6 py-14 text-center text-fg-muted">{{ __('site.testimonials.empty') }}</p>
    @endif
</x-section-shell>
