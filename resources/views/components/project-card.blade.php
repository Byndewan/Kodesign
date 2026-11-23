@props(['project', 'sizes' => '(min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw', 'eager' => false])
@php
    $tech = array_slice($project->techList(), 0, 3);
@endphp
<article {{ $attributes->class(['group relative flex flex-col']) }}>
    <div class="relative aspect-[16/11] overflow-hidden rounded-card border border-border bg-surface">
        <x-img
            :path="$project->cover"
            :alt="$project->title"
            :sizes="$sizes"
            :eager="$eager"
            :placeholder="initials($project->title)"
            class="size-full object-cover transition duration-700 ease-out group-hover:scale-[1.03]"
        />
        <div class="absolute top-3 left-3">
            <x-status-badge :status="$project->status" class="bg-card/90" />
        </div>
        <span class="absolute right-3 bottom-3 inline-flex size-10 translate-y-2 items-center justify-center rounded-full bg-card/95 text-fg opacity-0 shadow-sm transition duration-300 group-hover:translate-y-0 group-hover:opacity-100" aria-hidden="true">
            <x-icon name="arrow-up-right" class="size-4" />
        </span>
    </div>

    <div class="mt-5 flex flex-1 flex-col">
        <div class="flex items-center gap-2 text-[13px] text-fg-subtle">
            @if ($project->category)
                <span>{{ $project->category }}</span>
            @endif
            @if ($project->category && $project->year)
                <span aria-hidden="true">·</span>
            @endif
            @if ($project->year)
                <span>{{ $project->year }}</span>
            @endif
        </div>

        <h3 class="mt-1.5 text-lg font-semibold tracking-tight text-fg">
            <a href="{{ $project->url() }}" class="after:absolute after:inset-0 focus-visible:outline-none">
                {{ $project->title }}
            </a>
        </h3>

        @if ($project->summary)
            <p class="mt-2 line-clamp-2 text-[15px] leading-relaxed text-fg-muted">{{ $project->summary }}</p>
        @endif

        @if ($project->status !== \App\Enums\ProjectStatus::Done)
            <div class="mt-4">
                <div class="flex items-center justify-between text-xs font-medium text-fg-subtle">
                    <span>{{ __('site.projects.progress') }}</span>
                    <span class="tabular-nums">{{ $project->displayProgress() }}%</span>
                </div>
                <div class="mt-1.5 h-1 overflow-hidden rounded-full bg-surface-2" role="progressbar" aria-valuenow="{{ $project->displayProgress() }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('site.projects.progress') }}">
                    <div class="h-full rounded-full bg-accent" style="width: {{ $project->displayProgress() }}%"></div>
                </div>
            </div>
        @endif

        @if ($tech)
            <ul class="mt-4 flex flex-wrap gap-1.5">
                @foreach ($tech as $item)
                    <li class="rounded-md bg-surface px-2 py-0.5 text-xs font-medium text-fg-muted">{{ $item }}</li>
                @endforeach
            </ul>
        @endif
    </div>
</article>
