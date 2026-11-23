@props(['links' => [], 'size' => 'size-10'])
@php
    $labels = [
        'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'github' => 'GitHub', 'dribbble' => 'Dribbble',
        'behance' => 'Behance', 'x' => 'X', 'youtube' => 'YouTube', 'tiktok' => 'TikTok',
        'website' => 'Website', 'email' => 'Email',
    ];
@endphp
@if ($links)
    <ul {{ $attributes->class(['flex flex-wrap items-center gap-2']) }}>
        @foreach ($links as $network => $url)
            <li>
                <a
                    href="{{ $url }}"
                    @unless (str_starts_with($url, 'mailto:')) target="_blank" rel="noopener noreferrer" @endunless
                    class="inline-flex {{ $size }} items-center justify-center rounded-full border border-border bg-card text-fg-muted transition hover:border-border-strong hover:text-fg"
                    aria-label="{{ $labels[$network] ?? ucfirst($network) }}"
                    title="{{ $labels[$network] ?? ucfirst($network) }}"
                >
                    <x-icon :name="\App\Support\Icons::forSocial($network)" class="size-[18px]" />
                </a>
            </li>
        @endforeach
    </ul>
@endif
