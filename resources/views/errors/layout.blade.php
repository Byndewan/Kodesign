@extends('layouts.app', ['bare' => true, 'seo' => \App\Support\Seo::make(__('site.errors.'.$code.'_title'), noindex: true)])

@section('content')
    <div class="relative isolate flex min-h-dvh flex-col">
        <div class="bg-grid pointer-events-none absolute inset-0 -z-10 opacity-60" aria-hidden="true"></div>
        <div class="container-x flex h-16 max-w-7xl items-center justify-between lg:h-[4.5rem]">
            <x-logo />
            <x-theme-toggle />
        </div>
        <div class="container-x flex max-w-2xl flex-1 flex-col items-center justify-center pb-24 text-center">
            <p class="text-sm font-semibold tracking-[0.2em] text-accent tabular-nums">{{ $code }}</p>
            <h1 class="heading-lg mt-4">{{ __('site.errors.'.$code.'_title') }}</h1>
            <p class="lead mt-5">{{ __('site.errors.'.$code.'_text') }}</p>
            <a href="{{ route('home') }}" class="btn btn-primary mt-10">
                <x-icon name="arrow-left" class="size-4" />
                {{ __('site.errors.back_home') }}
            </a>
        </div>
    </div>
@endsection
