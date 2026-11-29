@php
    $nav = $settings->resolved('navigation');
    $items = array_values(array_filter($nav['items'] ?? [], fn ($item) => filled($item['label']) && filled($item['url'])));
    $contact = $settings->resolved('contact');
    $socials = $settings->socialLinks();
    $footer = $settings->resolved('footer');
    // Halaman legal (Kebijakan Privasi & Syarat Layanan) — hanya yang ada & dipublikasikan.
    // Footer sudah di-cache per versi konten, jadi query ini jarang dijalankan.
    $legal = \App\Models\Page::query()->published()->whereIn('slug', ['privacy-policy', 'terms-of-service'])->pluck('slug')->all();
@endphp
<footer class="border-t border-border bg-surface">
    <div class="container-x max-w-7xl py-14 md:py-20">
        <div class="grid gap-12 md:grid-cols-12">
            <div class="md:col-span-5">
                <x-logo />
                @if ($footer['description'])
                    <p class="mt-5 max-w-sm text-[15px] leading-relaxed text-fg-muted">{{ $footer['description'] }}</p>
                @endif
                @if ($socials)
                    <x-social-links :links="$socials" class="mt-6" />
                @endif
            </div>

            @if ($items)
                <div class="md:col-span-3">
                    <h2 class="text-sm font-semibold text-fg">{{ __('site.footer.navigation') }}</h2>
                    <ul class="mt-4 space-y-3">
                        @foreach ($items as $item)
                            <li>
                                <a href="{{ nav_url($item['url']) }}" @if ($item['new_tab']) target="_blank" rel="noopener noreferrer" @endif
                                   class="text-[15px] text-fg-muted transition hover:text-fg">{{ $item['label'] }}</a>
                            </li>
                        @endforeach
                        <li>
                            <a href="{{ auth('client')->check() ? route('portal.dashboard') : route('portal.login') }}" class="text-[15px] text-fg-muted transition hover:text-fg">{{ __('site.portal.login') }}</a>
                        </li>
                    </ul>
                </div>
            @endif

            @if ($contact['email'] || $contact['phone'] || $contact['address'])
                <div class="md:col-span-4">
                    <h2 class="text-sm font-semibold text-fg">{{ __('site.footer.contact') }}</h2>
                    <ul class="mt-4 space-y-3 text-[15px] text-fg-muted">
                        @if ($contact['email'])
                            <li><a href="mailto:{{ $contact['email'] }}" class="transition hover:text-fg">{{ $contact['email'] }}</a></li>
                        @endif
                        @if ($contact['phone'])
                            <li><a href="tel:{{ preg_replace('/[^0-9+]/', '', $contact['phone']) }}" class="transition hover:text-fg">{{ $contact['phone'] }}</a></li>
                        @endif
                        @if ($contact['address'])
                            <li class="leading-relaxed">{{ $contact['address'] }}</li>
                        @endif
                    </ul>
                </div>
            @endif
        </div>

        <div class="mt-14 flex flex-col-reverse gap-4 border-t border-border pt-8 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:gap-4">
                <p class="text-sm text-fg-subtle">{{ $settings->copyright() }}</p>
                @if ($legal)
                    <nav class="flex flex-wrap gap-x-4 gap-y-1 text-sm" aria-label="Legal">
                        @if (in_array('privacy-policy', $legal, true))
                            <a href="{{ route('page', ['locale' => app()->getLocale(), 'slug' => 'privacy-policy']) }}" class="text-fg-subtle transition hover:text-fg">{{ __('site.footer.privacy') }}</a>
                        @endif
                        @if (in_array('terms-of-service', $legal, true))
                            <a href="{{ route('page', ['locale' => app()->getLocale(), 'slug' => 'terms-of-service']) }}" class="text-fg-subtle transition hover:text-fg">{{ __('site.footer.terms') }}</a>
                        @endif
                    </nav>
                @endif
            </div>
            <div class="flex items-center gap-2">
                <x-lang-switch />
                <a href="#main" class="btn-icon" aria-label="{{ __('site.back_to_top') }}">
                    <x-icon name="chevron-up" class="size-4" />
                </a>
            </div>
        </div>
    </div>
</footer>
