@php
    $area = request()->is('portal', 'portal/*') ? 'portal' : 'app';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme-default="{{ $settings->defaultMode() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="application-name" content="{{ $settings->siteName() }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    @include('partials.theme-head')
    @routes($area)
    @vite(['resources/css/app.css', 'resources/js/inertia/main.js'])
    @inertiaHead
</head>
<body class="min-h-dvh bg-surface">
    @inertia
</body>
</html>
