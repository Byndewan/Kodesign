{{-- Projects · List besar (selang-seling) --}}
<x-section-shell :section="$section" :style="$style">
    <x-section-heading :eyebrow="$content['eyebrow']" :title="$content['title']" :subtitle="$content['subtitle']" :centered="$style['centered']">
        @if ($content['show_all_link'] && ! $style['centered'] && $projects->isNotEmpty())
            <a href="{{ route('projects.index') }}" class="btn btn-secondary">
                {{ __('site.view_all') }}
                <x-icon name="arrow-right" class="size-4" />
            </a>
        @endif
    </x-section-heading>

    @if ($projects->isNotEmpty())
        <div class="mt-12 space-y-16 md:mt-16 md:space-y-24">
            @foreach ($projects as $project)
                <article class="group grid items-center gap-8 md:grid-cols-12 md:gap-12" data-reveal>
                    <a href="{{ $project->url() }}" @class(['block overflow-hidden rounded-card border border-border bg-surface md:col-span-7', 'md:order-2' => $loop->odd]) tabindex="-1" aria-hidden="true">
                        <x-img :path="$project->cover" :alt="$project->title" :placeholder="initials($project->title)" sizes="(min-width: 768px) 58vw, 100vw"
                               class="aspect-[16/10] w-full object-cover transition duration-700 group-hover:scale-[1.02]" />
                    </a>
                    <div class="md:col-span-5">
                        <div class="flex flex-wrap items-center gap-3">
                            <x-status-badge :status="$project->status" />
                            @if ($project->year)
                                <span class="text-sm text-fg-subtle">{{ $project->year }}</span>
                            @endif
                        </div>
                        <h3 class="heading-md mt-4">
                            <a href="{{ $project->url() }}" class="transition hover:text-accent">{{ $project->title }}</a>
                        </h3>
                        @if ($project->category)
                            <p class="mt-1 text-sm text-fg-subtle">{{ $project->category }}</p>
                        @endif
                        @if ($project->summary)
                            <p class="mt-4 text-[15px] leading-relaxed text-fg-muted">{{ $project->summary }}</p>
                        @endif
                        @if ($project->techList())
                            <ul class="mt-5 flex flex-wrap gap-1.5">
                                @foreach (array_slice($project->techList(), 0, 5) as $tech)
                                    <li class="rounded-md bg-surface px-2 py-0.5 text-xs font-medium text-fg-muted">{{ $tech }}</li>
                                @endforeach
                            </ul>
                        @endif
                        <a href="{{ $project->url() }}" class="mt-7 inline-flex items-center gap-2 text-sm font-semibold text-fg">
                            {{ __('site.projects.view') }}
                            <x-icon name="arrow-right" class="size-4 transition group-hover:translate-x-1" />
                        </a>
                    </div>
                </article>
            @endforeach
        </div>
    @else
        <p class="mt-12 rounded-card border border-dashed border-border-strong px-6 py-14 text-center text-fg-muted">
            {{ __('site.projects.empty') }}
        </p>
    @endif
</x-section-shell>
