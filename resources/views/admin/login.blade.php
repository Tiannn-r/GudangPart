<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk Admin - Gudang Part</title>
    <link rel="icon" type="image/jpeg" href="{{ asset('images/gudang-part-logo.jpeg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen items-center justify-center bg-surface-page px-4 py-8 text-ink-primary antialiased">
    <x-card class="w-full max-w-sm">
        <div class="mb-6 flex items-center gap-3">
            <img src="{{ asset('images/gudang-part-logo.jpeg') }}"
                 alt="Logo Gudang Part"
                 class="h-11 w-11 shrink-0 rounded-control border border-border-hairline object-cover">
            <div>
                <h1 class="text-card-title text-ink-primary">Admin Gudang Part</h1>
                <p class="text-caption text-ink-secondary">Masuk untuk mengelola data</p>
            </div>
        </div>

        @if ($errors->any())
            <x-alert variant="error" class="mb-4">
                {{ $errors->first() }}
            </x-alert>
        @endif

        <form method="POST" action="{{ route('admin.login.post') }}" class="space-y-4">
            @csrf
            <div>
                <label for="email" class="mb-1.5 block text-label text-ink-primary">Email</label>
                <x-input id="email"
                         type="email"
                         name="email"
                         :value="old('email')"
                         required
                         autofocus
                         placeholder="admin@gmail.com" />
                @error('email')
                    <p class="mt-1 text-caption text-danger-700">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="mb-1.5 block text-label text-ink-primary">Kata Sandi</label>
                <x-input id="password"
                         type="password"
                         name="password"
                         required />
                @error('password')
                    <p class="mt-1 text-caption text-danger-700">{{ $message }}</p>
                @enderror
            </div>

            <label class="inline-flex cursor-pointer items-center gap-2 text-caption text-ink-secondary">
                <input type="checkbox"
                       name="remember"
                       value="1"
                       class="h-4 w-4 rounded border-border-strong text-brand-600 focus:ring-brand-600/30">
                <span>Ingat sesi</span>
            </label>

            <x-button type="submit" variant="primary" class="w-full">
                <span>Masuk</span>
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                </svg>
            </x-button>
        </form>

        <div class="mt-5 border-t border-border-hairline pt-4 text-center">
            <a href="{{ route('gudang.index') }}"
               class="text-caption font-medium text-ink-secondary hover:text-brand-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30">
                Kembali ke pemantauan
            </a>
        </div>
    </x-card>
</body>
</html>
