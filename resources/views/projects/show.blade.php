@extends('layouts.app')

@php
    $gallery = $project->galleryList();
    $tech = $project->techList();
    $dateFormat = fn ($date) => $date?->translatedFormat('M Y');
    $timeline = $project->started_at
        ? $dateFormat($project->started_at).' – '.($project->finished_at ? $dateFormat($project->finished_at) : __('site.projects.present'))
        : null;
    $meta = array_filter([
        __('site.projects.client') => $project->client,
        __('site.projects.category') => $project->category,
        __('site.projects.year') => $project->year,
        __('site.projects.timeline') => $timeline,
    ]);
@endphp

@section('content')
    <article>
        <header class="container-x max-w-6xl pt-10 md:pt-16">
            <a href="{{ route('projects.index') }}" class="inline-flex items-center gap-2 text-sm font-medium text-fg-muted transition hover:text-fg">
                <x-icon name="arrow-left" class="size-4" />
                {{ __('site.projects.back') }}
            </a>

            <div class="mt-10 grid gap-10 lg:grid-cols-12 lg:items-end">
                <div class="lg:col-span-8">
                    <x-status-badge :status="$project->status" />
                    <h1 class="heading-xl mt-5">{{ $project->title }}</h1>
                    @if ($project->summary)
                        <p class="lead mt-6 max-w-2xl">{{ $project->summary }}</p>
                    @endif
                </div>

                <div class="flex flex-wrap gap-3 lg:col-span-4 lg:justify-end">
                    @if ($project->live_url)
                        <a href="{{ $project->live_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-primary">
                            {{ __('site.projects.visit') }}
                            <x-icon name="arrow-up-right" class="size-4" />
                        </a>
                    @endif
                    @if ($project->repo_url)
                        <a href="{{ $project->repo_url }}" target="_blank" rel="noopener noreferrer" class="btn btn-secondary">
                            <x-icon name="github" class="size-4" />
                            {{ __('site.projects.repository') }}
                        </a>
                    @endif
                </div>
            </div>

            @php $cells = count($meta) + 1; @endphp
            <dl class="mt-12 grid grid-cols-2 gap-px overflow-hidden rounded-card border border-border bg-border {{ \App\Support\Grid::cols($cells) }}">
                @foreach ($meta as $label => $value)
                    <div class="bg-card px-5 py-4">
                        <dt class="text-xs font-medium text-fg-subtle">{{ $label }}</dt>
                        <dd class="mt-1 text-sm font-semibold text-fg">{{ $value }}</dd>
                    </div>
                @endforeach
                <div class="bg-card px-5 py-4 {{ $cells % 2 === 1 ? 'col-span-2 md:col-span-1' : '' }}">
                    <dt class="flex items-center justify-between text-xs font-medium text-fg-subtle">
                        <span>{{ __('site.projects.progress') }}</span>
                        <span class="tabular-nums">{{ $project->displayProgress() }}%</span>
                    </dt>
                    <dd class="mt-2.5">
                        <div class="h-1.5 overflow-hidden rounded-full bg-surface-2" role="progressbar" aria-valuenow="{{ $project->displayProgress() }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('site.projects.progress') }}">
                            <div class="h-full rounded-full {{ $project->status === \App\Enums\ProjectStatus::Done ? 'bg-success' : 'bg-accent' }}" style="width: {{ $project->displayProgress() }}%"></div>
                        </div>
                        <span class="mt-2 block text-xs text-fg-muted">{{ __('site.status_long.'.$project->status->value) }}</span>
                    </dd>
                </div>
            </dl>
        </header>

        <div class="container-x max-w-6xl mt-10 md:mt-14">
            <div class="overflow-hidden rounded-card border border-border bg-surface">
                <x-img :path="$project->cover" :alt="$project->title" eager :placeholder="initials($project->title)" sizes="(min-width: 1280px) 1152px, 100vw"
                       class="aspect-[16/9] w-full object-cover [&>span]:text-6xl" />
            </div>
        </div>

        <div class="container-x max-w-6xl py-16 md:py-24">
            <div class="grid gap-12 lg:grid-cols-12 lg:gap-16">
                <div class="lg:col-span-8">
                    @if ($project->description)
                        <h2 class="heading-md">{{ __('site.projects.overview') }}</h2>
                        <div class="prose-k mt-6">{!! $project->description !!}</div>
                    @endif
                </div>

                @if ($tech)
                    <aside class="lg:col-span-4">
                        <div class="lg:sticky lg:top-28">
                            <h2 class="text-sm font-semibold text-fg">{{ __('site.projects.tech') }}</h2>
                            <ul class="mt-4 flex flex-wrap gap-2">
                                @foreach ($tech as $item)
                                    <li class="chip text-[13px]">{{ $item }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </aside>
                @endif
            </div>

            @if ($gallery)
                <section class="mt-20" x-data="lightbox(@js(array_map('upload_url', $gallery)))" @keydown.escape.window="close()"
                         @keydown.arrow-right.window="open && next()" @keydown.arrow-left.window="open && prev()">
                    <h2 class="heading-md">{{ __('site.projects.gallery') }}</h2>
                    <div class="mt-8 grid gap-4 sm:grid-cols-2">
                        @foreach ($gallery as $image)
                            <button type="button" @click="show({{ $loop->index }})"
                                    class="group block overflow-hidden rounded-card border border-border bg-surface {{ $loop->first && count($gallery) % 2 === 1 ? 'sm:col-span-2' : '' }}">
                                <x-img :path="$image" :alt="$project->title.' — '.$loop->iteration" sizes="(min-width: 640px) 50vw, 100vw"
                                       class="aspect-[16/10] w-full object-cover transition duration-700 group-hover:scale-[1.02]" />
                            </button>
                        @endforeach
                    </div>

                    <div x-show="open" x-cloak x-transition.opacity class="fixed inset-0 z-[90] flex items-center justify-center bg-black/90 p-4" @click.self="close()" role="dialog" aria-modal="true">
                        <button type="button" class="absolute top-4 right-4 inline-flex size-11 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20" @click="close()" aria-label="{{ __('site.close_menu') }}">
                            <x-icon name="x" />
                        </button>
                        <img :src="images[index]" alt="" class="max-h-[85vh] max-w-full rounded-lg object-contain">
                        <template x-if="images.length > 1">
                            <div>
                                <button type="button" class="absolute top-1/2 left-4 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20" @click="prev()" aria-label="{{ __('site.testimonials.previous') }}">
                                    <x-icon name="chevron-left" />
                                </button>
                                <button type="button" class="absolute top-1/2 right-4 inline-flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 text-white hover:bg-white/20" @click="next()" aria-label="{{ __('site.testimonials.next') }}">
                                    <x-icon name="chevron-right" />
                                </button>
                            </div>
                        </template>
                    </div>
                </section>
            @endif

            @if ($project->testimonials->isNotEmpty())
                <section class="mt-20">
                    <h2 class="heading-md">{{ __('site.projects.testimonials') }}</h2>
                    <div class="mt-8 grid gap-4 md:grid-cols-2">
                        @foreach ($project->testimonials as $testimonial)
                            <x-testimonial-card :testimonial="$testimonial" />
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    </article>

    @if ($related->isNotEmpty())
        <section class="border-t border-border bg-surface">
            <div class="container-x max-w-6xl py-16 md:py-24">
                <div class="flex items-end justify-between gap-6">
                    <h2 class="heading-lg">{{ __('site.projects.related') }}</h2>
                    <a href="{{ route('projects.index') }}" class="btn btn-secondary hidden sm:inline-flex">
                        {{ __('site.view_all') }}
                        <x-icon name="arrow-right" class="size-4" />
                    </a>
                </div>
                <div class="mt-10 grid gap-x-6 gap-y-12 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($related as $item)
                        <x-project-card :project="$item" />
                    @endforeach
                </div>
            </div>
        </section>
    @endif
@endsection
