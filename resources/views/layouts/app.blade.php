<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme-default="{{ $settings->defaultMode() }}" @if ($bare ?? false) data-live="off" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.seo', ['seo' => $seo ?? \App\Support\Seo::make()])
    <meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#0b0b0d" media="(prefers-color-scheme: dark)">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    @include('partials.theme-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @unless ($bare ?? false)
        {{-- Prefetch halaman saat link di-hover / disentuh → perpindahan halaman terasa instan. --}}
        <script type="speculationrules">
            {"prefetch": [{"source": "document", "eagerness": "moderate", "where": {"and": [
                {"href_matches": "/*"},
                {"not": {"href_matches": ["/admin", "/admin/*", "/app", "/app/*", "/portal", "/portal/*", "/chat/*", "/realtime/*", "/broadcasting/*", "/sitemap.xml"]}},
                {"not": {"selector_matches": "[target=_blank], [hreflang], [download], [data-no-prefetch]"}}
            ]}}]}
        </script>
    @endunless
    @stack('head')
</head>
<body class="flex min-h-dvh flex-col">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[100] focus:rounded-full focus:bg-accent focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-accent-fg">
        {{ __('site.skip_to_content') }}
    </a>

    {{--
        Region [data-live] + data-hash dipakai live update: saat konten berubah di admin,
        browser mengambil ulang halaman ini dan hanya mengganti region yang hash-nya berbeda.
    --}}
    {{-- Header & footer di-cache per halaman + bahasa (berisi link ganti bahasa ke halaman yang sama). --}}
    @php $__cache = \App\Support\ContentCache::instance(); @endphp
    @unless ($bare ?? false)
        @php $__header = $__cache->rememberForPage('header', fn () => view('partials.header')->render()); @endphp
        <div data-live="header" data-hash="{{ md5($__header) }}" class="contents">{!! $__header !!}</div>
    @endunless

    @php $__main = $__env->yieldContent('content'); @endphp
    <main id="main" class="flex-1" data-live="main" data-hash="{{ md5($__main) }}">{!! $__main !!}</main>

    @unless ($bare ?? false)
        @php $__footer = $__cache->rememberForPage('footer', fn () => view('partials.footer')->render()); @endphp
        <div data-live="footer" data-hash="{{ md5($__footer) }}" class="contents">{!! $__footer !!}</div>

        @include('partials.chat-widget')
    @endunless

    @stack('scripts')
</body>
</html>
