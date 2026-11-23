@extends('layouts.app')

@section('content')
    <section class="border-b border-border">
        <div class="container-x max-w-6xl pt-16 pb-12 md:pt-24 md:pb-16">
            <p class="eyebrow">{{ __('site.projects.eyebrow') }}</p>
            <h1 class="heading-xl mt-5 max-w-3xl">{{ __('site.projects.heading') }}</h1>
            <p class="lead mt-6 max-w-2xl">{{ __('site.projects.description') }}</p>

            <nav class="scrollbar-none -mx-5 mt-10 flex gap-2 overflow-x-auto px-5 sm:mx-0 sm:px-0" aria-label="{{ __('site.projects.status') }}">
                @php
                    $tabs = ['' => [__('site.projects.all'), $total]];
                    foreach (\App\Enums\ProjectStatus::cases() as $case) {
                        $tabs[$case->value] = [$case->label(), $counts[$case->value] ?? 0];
                    }
                @endphp
                @foreach ($tabs as $value => [$label, $count])
                    @php $active = ($status?->value ?? '') === $value; @endphp
                    <a href="{{ route('projects.index', $value === '' ? [] : ['status' => $value]) }}"
                       @if ($active) aria-current="page" @endif
                       class="inline-flex shrink-0 items-center gap-2 rounded-full border px-4 py-2 text-sm font-medium transition {{ $active ? 'border-fg bg-fg text-bg' : 'border-border text-fg-muted hover:border-border-strong hover:text-fg' }}">
                        {{ $label }}
                        <span class="text-xs tabular-nums opacity-60">{{ $count }}</span>
                    </a>
                @endforeach
            </nav>
        </div>
    </section>

    <section class="container-x max-w-6xl py-14 md:py-20">
        @if ($projects->isNotEmpty())
            <div class="grid gap-x-6 gap-y-14 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($projects as $project)
                    <x-project-card :project="$project" :eager="$loop->index < 3" />
                @endforeach
            </div>

            @if ($projects->hasPages())
                <div class="mt-16">{{ $projects->links() }}</div>
            @endif
        @else
            <div class="rounded-card border border-dashed border-border-strong px-6 py-20 text-center">
                <x-icon name="folder" class="mx-auto size-8 text-fg-subtle" />
                <p class="mt-4 text-fg-muted">{{ __('site.projects.empty') }}</p>
                @if ($status)
                    <a href="{{ route('projects.index') }}" class="btn btn-secondary btn-sm mt-6">{{ __('site.projects.all') }}</a>
                @endif
            </div>
        @endif
    </section>
@endsection
