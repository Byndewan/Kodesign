@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Pagination" class="flex items-center justify-center gap-1.5">
        @if ($paginator->onFirstPage())
            <span class="btn-icon pointer-events-none border border-border opacity-40" aria-hidden="true"><x-icon name="chevron-left" class="size-4" /></span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="btn-icon border border-border" aria-label="{{ __('pagination.previous') }}"><x-icon name="chevron-left" class="size-4" /></a>
        @endif

        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="px-2 text-sm text-fg-subtle">{{ $element }}</span>
            @endif

            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span aria-current="page" class="inline-flex size-10 items-center justify-center rounded-full bg-fg text-sm font-semibold text-bg">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}" class="inline-flex size-10 items-center justify-center rounded-full text-sm font-medium text-fg-muted transition hover:bg-surface hover:text-fg">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="btn-icon border border-border" aria-label="{{ __('pagination.next') }}"><x-icon name="chevron-right" class="size-4" /></a>
        @else
            <span class="btn-icon pointer-events-none border border-border opacity-40" aria-hidden="true"><x-icon name="chevron-right" class="size-4" /></span>
        @endif
    </nav>
@endif
