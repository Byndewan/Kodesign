@php
    $nav = $settings->resolved('navigation');
    $items = array_values(array_filter($nav['items'] ?? [], fn ($item) => filled($item['label']) && filled($item['url'])));
    $cta = $nav['cta'] ?? [];
    // Pintu masuk portal: klien yang sedang login langsung ke dashboard, lainnya ke halaman masuk.
    $clientIn = auth('client')->check();
    $portalUrl = $clientIn ? route('portal.dashboard') : route('portal.login');
    $portalLabel = $clientIn ? __('site.portal.mine') : __('site.portal.login');
@endphp
<header
    x-data="{ open: false, scrolled: false }"
    x-init="scrolled = window.scrollY > 8"
    @scroll.window.passive="scrolled = window.scrollY > 8"
    @keydown.escape.window="open = false"
    @resize.window.debounce.150ms="if (window.innerWidth >= 1024) open = false"
    class="sticky top-0 z-50 border-b bg-bg/80 backdrop-blur-xl backdrop-saturate-150 transition-colors duration-300"
    :class="scrolled || open ? 'border-border' : 'border-transparent'"
>
    <div class="container-x flex h-16 max-w-7xl items-center justify-between gap-4 lg:h-[4.5rem]">
        <x-logo class="shrink-0" />

        @if ($items)
            <nav class="hidden items-center gap-1 lg:flex" aria-label="{{ __('site.menu') }}">
                @foreach ($items as $item)
                    <a
                        href="{{ nav_url($item['url']) }}"
                        @if ($item['new_tab']) target="_blank" rel="noopener noreferrer" @endif
                        class="rounded-full px-3.5 py-2 text-sm font-medium text-fg-muted transition hover:bg-surface hover:text-fg"
                    >{{ $item['label'] }}</a>
                @endforeach
            </nav>
        @endif

        <div class="flex items-center gap-1.5 sm:gap-2">
            <x-lang-switch class="hidden sm:inline-flex" />
            <x-theme-toggle />

            <a href="{{ $portalUrl }}" class="btn btn-secondary btn-sm hidden md:inline-flex">
                <x-icon name="user" class="size-4" />
                {{ $portalLabel }}
            </a>

            @if (filled($cta['label'] ?? null) && filled($cta['url'] ?? null))
                <a href="{{ nav_url($cta['url']) }}" class="btn btn-primary btn-sm hidden md:inline-flex">
                    {{ $cta['label'] }}
                    <x-icon name="arrow-up-right" class="size-4" />
                </a>
            @endif

            <button
                type="button"
                class="btn-icon lg:hidden"
                @click="open = !open"
                :aria-expanded="open.toString()"
                aria-controls="mobile-menu"
                aria-label="{{ __('site.menu') }}"
            >
                <x-icon name="menu" x-show="!open" />
                <x-icon name="x" x-show="open" x-cloak />
            </button>
        </div>
    </div>

    <div id="mobile-menu" x-show="open" x-collapse x-cloak class="border-t border-border lg:hidden">
        <nav class="container-x flex max-w-7xl flex-col gap-1 py-4" aria-label="{{ __('site.menu') }}">
            @foreach ($items as $item)
                <a
                    href="{{ nav_url($item['url']) }}"
                    @click="open = false"
                    @if ($item['new_tab']) target="_blank" rel="noopener noreferrer" @endif
                    class="flex items-center justify-between rounded-xl px-3 py-3 text-base font-medium text-fg transition hover:bg-surface"
                >
                    {{ $item['label'] }}
                    <x-icon name="chevron-right" class="size-4 text-fg-subtle" />
                </a>
            @endforeach

            <a href="{{ $portalUrl }}" @click="open = false"
               class="flex items-center justify-between rounded-xl px-3 py-3 text-base font-medium text-fg transition hover:bg-surface">
                <span class="flex items-center gap-2"><x-icon name="user" class="size-4 text-fg-muted" /> {{ $portalLabel }}</span>
                <x-icon name="chevron-right" class="size-4 text-fg-subtle" />
            </a>

            <div class="mt-3 flex items-center justify-between gap-3 border-t border-border pt-4">
                <x-lang-switch />
                @if (filled($cta['label'] ?? null) && filled($cta['url'] ?? null))
                    <a href="{{ nav_url($cta['url']) }}" @click="open = false" class="btn btn-primary btn-sm">
                        {{ $cta['label'] }}
                    </a>
                @endif
            </div>
        </nav>
    </div>
</header>
