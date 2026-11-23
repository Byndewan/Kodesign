<!DOCTYPE html>
<html lang="id" data-theme-default="{{ $settings->defaultMode() }}">
<head>
    @include('admin.layouts.head', ['title' => 'Masuk'])
</head>
<body class="relative isolate flex min-h-dvh items-center justify-center bg-surface px-4 py-12">
    <div class="bg-grid pointer-events-none absolute inset-0 -z-10 opacity-70" aria-hidden="true"></div>

    <div class="w-full max-w-sm">
        <div class="mb-8 flex justify-center">
            <x-logo :href="route('home')" />
        </div>

        <div class="admin-card p-6 shadow-sm sm:p-8">
            <h1 class="text-xl font-semibold tracking-tight">Masuk ke admin</h1>
            <p class="mt-1 text-sm text-fg-muted">Kelola konten situs {{ $settings->siteName() }}.</p>

            <form method="POST" action="{{ route('admin.login.store') }}" class="mt-6 space-y-4" x-data="{ busy: false }" @submit="busy = true">
                @csrf
                <div>
                    <label for="email" class="admin-label">Email</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                           @class(['admin-input', 'admin-input-error' => $errors->has('email')])>
                    @error('email')
                        <p class="mt-1.5 text-[13px] text-danger">{{ $message }}</p>
                    @enderror
                </div>
                <div>
                    <label for="password" class="admin-label">Password</label>
                    <input id="password" type="password" name="password" required autocomplete="current-password"
                           @class(['admin-input', 'admin-input-error' => $errors->has('password')])>
                    @error('password')
                        <p class="mt-1.5 text-[13px] text-danger">{{ $message }}</p>
                    @enderror
                </div>
                <label class="flex items-center gap-2 text-sm text-fg-muted">
                    <input type="checkbox" name="remember" value="1" class="size-4 rounded border-border-strong accent-[var(--color-accent)]">
                    Ingat saya
                </label>
                <button type="submit" class="admin-btn admin-btn-primary h-10 w-full" :disabled="busy">
                    <span x-show="!busy">Masuk</span>
                    <span x-show="busy" x-cloak>Memproses…</span>
                </button>
            </form>
        </div>

        <div class="mt-6 flex items-center justify-center gap-3 text-sm text-fg-subtle">
            <a href="{{ route('home') }}" class="hover:text-fg">← Kembali ke situs</a>
            <x-theme-toggle class="!size-8" />
        </div>
    </div>
</body>
</html>
