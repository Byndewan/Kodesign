@php
    $font = $settings->font();
    $radius = $settings->radius();
@endphp
<link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
<link id="theme-font" rel="stylesheet" href="https://fonts.bunny.net/css?family={{ $font['key'] }}:400,500,600,700&display=swap">
<style id="theme-vars">
    :root {
        --brand: {{ $settings->brandColor() }};
        --brand-fg: {{ $settings->brandForeground() }};
        --font-brand: '{{ $font['name'] }}';
        --r-card: {{ $radius['card'] }};
        --r-btn: {{ $radius['button'] }};
        --r-media: {{ $radius['media'] }};
    }
</style>
<script>
    (function () {
        var d = document.documentElement, mode = null;
        d.classList.add('js');
        try { mode = localStorage.getItem('theme'); } catch (e) {}
        if (mode !== 'light' && mode !== 'dark') {
            var def = d.getAttribute('data-theme-default') || 'system';
            mode = def === 'system'
                ? (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
                : def;
        }
        if (mode === 'dark') d.classList.add('dark');
        // Jika JS gagal dimuat, tampilkan semua konten tanpa animasi.
        setTimeout(function () { if (!window.__kodesignReady) d.classList.remove('js'); }, 2500);
    })();
</script>
<script>window.KodesignRealtime = {{ \Illuminate\Support\Js::from(\App\Realtime\Realtime::clientConfig()) }};</script>
