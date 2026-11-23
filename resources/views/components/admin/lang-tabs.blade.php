{{-- Dipakai di dalam x-data="adminForm": mengganti bahasa field yang sedang diedit. --}}
<div {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 rounded-lg border border-border bg-card p-0.5']) }} role="group" aria-label="Bahasa konten">
    <span class="hidden items-center gap-1.5 px-2 text-xs text-fg-subtle sm:inline-flex">
        <x-icon name="languages" class="size-3.5" />
        Bahasa
    </span>
    @foreach (\App\Support\Locales::all() as $code => $label)
        <button type="button" @click="lang = '{{ $code }}'"
                class="rounded-md px-2.5 py-1 text-xs font-semibold tracking-wide uppercase transition"
                :class="lang === '{{ $code }}' ? 'bg-fg text-bg' : 'text-fg-muted hover:text-fg'"
                title="Edit konten {{ $label }}">{{ $code }}</button>
    @endforeach
</div>
