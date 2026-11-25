{{-- Error teknis di situs publik: pesan ramah + kode referensi (dari ErrorResponder), tanpa detail teknis. --}}
@extends('layouts.app', ['bare' => true, 'seo' => \App\Support\Seo::make(__('errors.server.title'), noindex: true)])

@section('content')
    <div class="relative isolate flex min-h-dvh flex-col">
        <div class="bg-grid pointer-events-none absolute inset-0 -z-10 opacity-60" aria-hidden="true"></div>
        <div class="container-x flex h-16 max-w-7xl items-center justify-between lg:h-[4.5rem]">
            <x-logo />
            <x-theme-toggle />
        </div>
        <div class="container-x flex max-w-2xl flex-1 flex-col items-center justify-center pb-24 text-center" x-data="{ copied: false }">
            <p class="text-sm font-semibold tracking-[0.2em] text-accent tabular-nums">500</p>
            <h1 class="heading-lg mt-4">{{ __('errors.server.title') }}</h1>
            <p class="lead mt-5">{{ __('errors.server.text') }}</p>

            <p class="mt-8 text-xs font-medium tracking-wide text-fg-subtle uppercase">{{ $errorRef['labels']['code'] }}</p>
            <div class="mt-2 flex flex-wrap items-center justify-center gap-2">
                <code class="rounded-xl border border-border bg-card px-4 py-2 font-mono text-xl font-semibold tracking-wider select-all">{{ $errorRef['code'] }}</code>
                <button type="button" class="btn btn-secondary" @click="navigator.clipboard?.writeText(@js($errorRef['code'])); copied = true; setTimeout(() => copied = false, 2000)">
                    <span x-text="copied ? @js($errorRef['labels']['copied']) : @js($errorRef['labels']['copy'])">{{ $errorRef['labels']['copy'] }}</span>
                </button>
            </div>

            <div class="mt-8 flex flex-wrap justify-center gap-3">
                @if ($errorRef['whatsapp_url'])
                    <a href="{{ $errorRef['whatsapp_url'] }}" target="_blank" rel="noopener" class="btn btn-primary">
                        <x-icon name="whatsapp" class="size-4" /> {{ $errorRef['labels']['whatsapp'] }}
                    </a>
                @endif
                <a href="{{ route('home') }}" class="btn btn-secondary">
                    <x-icon name="arrow-left" class="size-4" /> {{ __('site.errors.back_home') }}
                </a>
            </div>
        </div>
    </div>
@endsection
