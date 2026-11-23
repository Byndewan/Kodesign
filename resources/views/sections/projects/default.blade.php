{{-- Projects · Grid kartu dengan filter status --}}
@php
    $columns = (int) ($content['columns'] ?: 3);
    $gridClass = $columns === 2 ? 'sm:grid-cols-2' : 'sm:grid-cols-2 lg:grid-cols-3';
    $sizes = $columns === 2 ? '(min-width: 640px) 50vw, 100vw' : '(min-width: 1024px) 33vw, (min-width: 640px) 50vw, 100vw';
@endphp
<x-section-shell :section="$section" :style="$style">
    <div x-data="projectFilter">
        <x-section-heading :eyebrow="$content['eyebrow']" :title="$content['title']" :subtitle="$content['subtitle']" :centered="$style['centered']">
            @if ($content['show_all_link'] && ! $style['centered'] && $projects->isNotEmpty())
                <a href="{{ route('projects.index') }}" class="btn btn-secondary">
                    {{ __('site.view_all') }}
                    <x-icon name="arrow-right" class="size-4" />
                </a>
            @endif
        </x-section-heading>

        @if ($showFilter)
            <div @class(['mt-10 flex', 'justify-center' => $style['centered']]) x-cloak>
                <div class="scrollbar-none -mx-5 flex gap-2 overflow-x-auto px-5 sm:mx-0 sm:px-0" role="tablist" aria-label="{{ __('site.projects.status') }}">
                    <button type="button" role="tab" @click="set('all')" :aria-selected="(active === 'all').toString()"
                            :class="active === 'all' ? 'bg-fg text-bg border-fg' : 'border-border text-fg-muted hover:text-fg hover:border-border-strong'"
                            class="inline-flex shrink-0 items-center gap-2 rounded-full border px-4 py-2 text-sm font-medium transition">
                        {{ __('site.projects.all') }}
                        <span class="text-xs opacity-60 tabular-nums">{{ $projects->count() }}</span>
                    </button>
                    @foreach ($filters as $value => $filter)
                        <button type="button" role="tab" @click="set('{{ $value }}')" :aria-selected="(active === '{{ $value }}').toString()"
                                :class="active === '{{ $value }}' ? 'bg-fg text-bg border-fg' : 'border-border text-fg-muted hover:text-fg hover:border-border-strong'"
                                class="inline-flex shrink-0 items-center gap-2 rounded-full border px-4 py-2 text-sm font-medium transition">
                            {{ $filter['label'] }}
                            <span class="text-xs opacity-60 tabular-nums">{{ $filter['count'] }}</span>
                        </button>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($projects->isNotEmpty())
            <div class="mt-10 grid gap-x-6 gap-y-12 md:mt-12 {{ $gridClass }}">
                @foreach ($projects as $project)
                    <div x-show="shows('{{ $project->status->value }}')"
                         x-transition:enter="transition duration-300 ease-out" x-transition:enter-start="opacity-0 translate-y-2"
                         data-reveal style="--d: {{ ($loop->index % 3) * 80 }}ms">
                        <x-project-card :project="$project" :sizes="$sizes" />
                    </div>
                @endforeach
            </div>
        @else
            <p class="mt-12 rounded-card border border-dashed border-border-strong px-6 py-14 text-center text-fg-muted">
                {{ __('site.projects.empty') }}
            </p>
        @endif

        @if ($content['show_all_link'] && ($style['centered']) && $projects->isNotEmpty())
            <div class="mt-12 flex justify-center">
                <a href="{{ route('projects.index') }}" class="btn btn-secondary">
                    {{ __('site.view_all') }}
                    <x-icon name="arrow-right" class="size-4" />
                </a>
            </div>
        @endif
    </div>
</x-section-shell>
