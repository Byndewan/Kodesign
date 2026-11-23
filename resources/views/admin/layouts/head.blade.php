<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="robots" content="noindex, nofollow">
<title>{{ isset($title) ? $title.' · ' : '' }}Admin {{ $settings->siteName() }}</title>
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
@include('partials.theme-head')
@vite(['resources/css/app.css', 'resources/js/admin.js'])
