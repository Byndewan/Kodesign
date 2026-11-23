{{-- Founder · Profil detail (selang-seling) --}}
<x-section-shell :section="$section" :style="$style">
    <x-section-heading :eyebrow="$content['eyebrow']" :title="$content['title']" :subtitle="$content['subtitle']" :centered="$style['centered']" />

    @if ($founders->isNotEmpty())
        <div class="mt-12 space-y-16 md:mt-20 md:space-y-24">
            @foreach ($founders as $founder)
                <article class="grid items-center gap-8 md:grid-cols-12 md:gap-14" data-reveal>
                    <div @class(['md:col-span-5', 'md:order-2' => $loop->odd])>
                        <x-img :path="$founder->photo" :alt="$founder->name" :placeholder="initials($founder->name)" sizes="(min-width: 768px) 40vw, 100vw"
                               class="aspect-[4/5] w-full rounded-card border border-border object-cover [&>span]:text-6xl" />
                    </div>
                    <div class="md:col-span-7">
                        @if ($founder->role)
                            <p class="eyebrow">{{ $founder->role }}</p>
                        @endif
                        <h3 class="heading-lg mt-3">{{ $founder->name }}</h3>
                        @if ($founder->quote)
                            <blockquote class="mt-6 border-l-2 border-accent pl-5 text-lg leading-relaxed font-medium text-fg md:text-xl">
                                “{{ $founder->quote }}”
                            </blockquote>
                        @endif
                        @if ($founder->bio)
                            <p class="mt-6 text-[15px] leading-relaxed whitespace-pre-line text-fg-muted md:text-base">{{ $founder->bio }}</p>
                        @endif
                        @if ($founder->socialLinks())
                            <x-social-links :links="$founder->socialLinks()" class="mt-7" />
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    @else
        <p class="mt-12 rounded-card border border-dashed border-border-strong px-6 py-14 text-center text-fg-muted">{{ __('site.founders.empty') }}</p>
    @endif
</x-section-shell>
