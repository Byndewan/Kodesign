@extends('layouts.app')

@section('content')
    <div class="container-x flex min-h-[60vh] max-w-2xl flex-col items-center justify-center py-24 text-center">
        <span class="chip"><span class="size-1.5 rounded-full bg-accent dot-pulse text-accent"></span>{{ $settings->siteName() }}</span>
        <h1 class="heading-xl mt-6">{{ __('site.empty_site.title') }}</h1>
        <p class="lead mt-5">{{ __('site.empty_site.text') }}</p>
    </div>
@endsection
