@php
    $ogLocales = ['id' => 'id_ID', 'en' => 'en_US'];
    $defaultLocale = \App\Support\Locales::default();
@endphp
<title>{{ $seo['title'] }}</title>
@if ($seo['description'])
    <meta name="description" content="{{ $seo['description'] }}">
@endif
<link rel="canonical" href="{{ $seo['canonical'] }}">
@if ($seo['noindex'])
    <meta name="robots" content="noindex, nofollow">
@else
    @foreach ($seo['alternates'] as $code => $url)
        <link rel="alternate" hreflang="{{ $code }}" href="{{ $url }}">
    @endforeach
    @isset($seo['alternates'][$defaultLocale])
        <link rel="alternate" hreflang="x-default" href="{{ $seo['alternates'][$defaultLocale] }}">
    @endisset
@endif

<meta property="og:type" content="{{ $seo['type'] }}">
<meta property="og:site_name" content="{{ $seo['site_name'] }}">
<meta property="og:title" content="{{ $seo['title'] }}">
@if ($seo['description'])
    <meta property="og:description" content="{{ $seo['description'] }}">
@endif
<meta property="og:url" content="{{ $seo['canonical'] }}">
<meta property="og:locale" content="{{ $ogLocales[app()->getLocale()] ?? app()->getLocale() }}">
@if ($seo['image'])
    <meta property="og:image" content="{{ $seo['image'] }}">
    <meta name="twitter:image" content="{{ $seo['image'] }}">
@endif
<meta name="twitter:card" content="{{ $seo['image'] ? 'summary_large_image' : 'summary' }}">
<meta name="twitter:title" content="{{ $seo['title'] }}">

<script type="application/ld+json">{!! json_encode(array_filter([
    '@context' => 'https://schema.org',
    '@type' => 'Organization',
    'name' => $seo['site_name'],
    'url' => route('home'),
    'logo' => $settings->logoUrl(),
    'email' => $settings->get('contact.email') ?: null,
    'sameAs' => array_values($settings->socialLinks()) ?: null,
]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
