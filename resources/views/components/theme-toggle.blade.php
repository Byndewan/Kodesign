<button
    type="button"
    onclick="window.toggleTheme && window.toggleTheme()"
    {{ $attributes->merge(['class' => 'btn-icon']) }}
    aria-label="{{ __('site.toggle_theme') }}"
    title="{{ __('site.toggle_theme') }}"
>
    <x-icon name="moon" class="size-[18px] dark:hidden" />
    <x-icon name="sun" class="hidden size-[18px] dark:block" />
</button>
