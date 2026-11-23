@extends('layouts.app', ['bare' => true])

@push('head')
    {{-- Link di dalam preview dibuka di tab baru agar editor tidak tertimpa. --}}
    <base target="_blank">
@endpush

@section('content')
    {!! app(\App\Services\SectionRenderer::class)->render($section) !!}
@endsection
