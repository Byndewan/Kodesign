@props(['primary' => [], 'secondary' => [], 'size' => 'btn-lg'])
@php
    $primaryOk = filled($primary['label'] ?? null) && filled($primary['url'] ?? null);
    $secondaryOk = filled($secondary['label'] ?? null) && filled($secondary['url'] ?? null);
@endphp
@if ($primaryOk || $secondaryOk)
    <div {{ $attributes->class(['flex flex-wrap items-center gap-3']) }}>
        @if ($primaryOk)
            @php $href = nav_url($primary['url']); @endphp
            <a href="{{ $href }}" class="btn btn-primary {{ $size }}" @if (is_external_url($href)) target="_blank" rel="noopener noreferrer" @endif>
                {{ $primary['label'] }}
                <x-icon name="arrow-right" class="size-4" />
            </a>
        @endif
        @if ($secondaryOk)
            @php $href = nav_url($secondary['url']); @endphp
            <a href="{{ $href }}" class="btn btn-secondary {{ $size }}" @if (is_external_url($href)) target="_blank" rel="noopener noreferrer" @endif>
                {{ $secondary['label'] }}
            </a>
        @endif
    </div>
@endif
