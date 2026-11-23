@props(['testimonial'])
<figure {{ $attributes->class(['card flex flex-col p-6 md:p-7']) }}>
    @if ($testimonial->rating)
        <div class="flex gap-0.5 text-warning" role="img" aria-label="{{ __('site.testimonials.rating', ['rating' => $testimonial->rating]) }}">
            @for ($i = 1; $i <= 5; $i++)
                <x-icon name="star" class="size-4 {{ $i <= $testimonial->rating ? 'fill-current' : 'opacity-25' }}" />
            @endfor
        </div>
    @endif

    <blockquote class="mt-4 flex-1 text-[15px] leading-relaxed text-fg first:mt-0">
        <p>“{{ $testimonial->quote }}”</p>
    </blockquote>

    <figcaption class="mt-6 flex items-center gap-3 border-t border-border pt-5">
        <x-img :path="$testimonial->avatar" :alt="$testimonial->name" :placeholder="initials($testimonial->name)" sizes="40px"
               class="size-10 shrink-0 rounded-full object-cover [&>span]:text-xs" />
        <div class="min-w-0">
            <p class="truncate text-sm font-semibold text-fg">{{ $testimonial->name }}</p>
            @if ($testimonial->byline())
                <p class="truncate text-[13px] text-fg-subtle">{{ $testimonial->byline() }}</p>
            @endif
        </div>
    </figcaption>
</figure>
