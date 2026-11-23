@extends('layouts.app')

@section('content')
    @if ($preview ?? false)
        <div class="sticky top-16 z-40 border-b border-warning/30 bg-warning/15 text-center text-xs font-medium text-fg lg:top-[4.5rem]">
            <p class="container-x py-2">Mode preview — {{ $page->isPublished() ? 'halaman ini sudah publish' : 'halaman ini masih draft dan belum terlihat publik' }}.</p>
        </div>
    @endif

    @php $renderer = app(\App\Services\SectionRenderer::class); @endphp
    @forelse ($sections as $section)
        @php $html = $renderer->render($section); @endphp
        <div data-live="section-{{ $section->id }}" data-hash="{{ md5($html) }}" class="contents">{!! $html !!}</div>
    @empty
        <div class="container-x max-w-3xl py-32 text-center">
            <h1 class="heading-lg">{{ $page->title }}</h1>
        </div>
    @endforelse
@endsection
