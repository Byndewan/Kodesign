@props([
    'path' => null,
    'alt' => '',
    'sizes' => '100vw',
    'eager' => false,
    'placeholder' => null,
])
@php
    $images = app(\App\Services\ImageService::class);
    [$width, $height] = $path ? $images->dimensions($path) : [null, null];
    // File hilang / belum ada → tampilkan placeholder, bukan gambar rusak.
    $url = $width ? upload_url($path) : null;
    $srcset = $url ? $images->srcset($path) : null;
@endphp
@if ($url)
    <img
        src="{{ $url }}"
        @if ($srcset) srcset="{{ $srcset }}" sizes="{{ $sizes }}" @endif
        alt="{{ $alt }}"
        width="{{ $width }}"
        height="{{ $height }}"
        loading="{{ $eager ? 'eager' : 'lazy' }}"
        @if ($eager) fetchpriority="high" @endif
        decoding="async"
        {{ $attributes }}
    >
@else
    <div {{ $attributes->class(['img-placeholder']) }} @if ($alt) role="img" aria-label="{{ $alt }}" @else aria-hidden="true" @endif>
        @if ($placeholder)
            <span>{{ $placeholder }}</span>
        @else
            <x-icon name="image" class="size-8 opacity-50" />
        @endif
    </div>
@endif
