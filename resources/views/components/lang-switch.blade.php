@php
    $current = app()->getLocale();
@endphp
<div {{ $attributes->merge(['class' => 'inline-flex items-center rounded-full border border-border bg-card p-0.5']) }} role="group" aria-label="{{ __('site.language') }}">
    @foreach (\App\Support\Locales::all() as $code => $label)
        <a
            href="{{ localized_url($code) }}"
            hreflang="{{ $code }}"
            lang="{{ $code }}"
            title="{{ $label }}"
            @if ($code === $current) aria-current="true" @endif
            class="rounded-full px-2.5 py-1 text-xs font-semibold uppercase tracking-wide transition {{ $code === $current ? 'bg-fg text-bg' : 'text-fg-muted hover:text-fg' }}"
        >{{ $code }}</a>
    @endforeach
</div>
