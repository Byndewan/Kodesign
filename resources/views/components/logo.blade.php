@props(['href' => null, 'size' => 'h-8'])
@php
    $light = $settings->logoUrl();
    $dark = $settings->logoUrl(true);
    $name = $settings->siteName();
    $href ??= route('home');
@endphp
<a href="{{ $href }}" {{ $attributes->merge(['class' => 'inline-flex items-center']) }} aria-label="{{ $name }}">
    @if ($light)
        <img src="{{ $light }}" alt="{{ $name }}" class="{{ $size }} w-auto {{ $dark && $dark !== $light ? 'dark:hidden' : '' }}">
        @if ($dark && $dark !== $light)
            <img src="{{ $dark }}" alt="{{ $name }}" class="hidden {{ $size }} w-auto dark:block">
        @endif
    @else
        <span class="text-xl font-bold tracking-[-0.04em] text-fg">{{ $name }}<span class="text-accent">.</span></span>
    @endif
</a>
