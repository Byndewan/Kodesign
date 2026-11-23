@props(['section', 'style', 'containerClass' => null])
<section
    @if ($style['anchor']) id="{{ $style['anchor'] }}" @endif
    data-section="{{ $section->type }}"
    @if ($style['animate']) data-animate-scope @endif
    {{ $attributes->class(['relative isolate overflow-hidden', $style['section_class']]) }}
>
    @if ($style['background'] === 'image' && $style['background_image'])
        <div class="absolute inset-0 -z-10" aria-hidden="true">
            <x-img :path="$style['background_image']" class="size-full object-cover" sizes="100vw" />
            <div class="absolute inset-0 {{ $style['overlay_class'] }}"></div>
        </div>
    @endif

    <div class="container-x {{ $containerClass ?? $style['container_class'] }}">
        {{ $slot }}
    </div>
</section>
