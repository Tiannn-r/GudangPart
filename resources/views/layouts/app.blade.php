<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Gudang Part')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-surface-page text-ink-primary antialiased">
@php
    $isAdminArea = request()->routeIs('admin.*') && !request()->routeIs('admin.login');
@endphp

<header class="border-b border-border-hairline bg-surface-card">
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-8">
        <div class="flex items-center gap-3">
            <a href="{{ route($isAdminArea ? 'admin.index' : 'gudang.index') }}"
               class="flex items-center gap-3 rounded-control focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30">
                <img src="{{ asset('images/gudang-part-logo.jpeg') }}"
                     alt="Logo Gudang Part"
                     class="h-11 w-11 shrink-0 rounded-control border border-border-hairline object-cover">
                <div class="leading-tight">
                    <span class="block text-card-title font-bold tracking-tight text-ink-primary">GUDANG PART</span>
                    <span class="block text-caption font-medium tracking-wider text-ink-muted uppercase">Pemantauan Part &amp; Maker</span>
                </div>
            </a>

            @if ($isAdminArea)
                <x-badge kind="status" value="info">Admin</x-badge>
            @else
                <x-badge kind="neutral">Read-Only</x-badge>
            @endif
        </div>

        @if ($isAdminArea)
            <nav class="flex flex-wrap items-center gap-1.5" aria-label="Navigasi Admin">
                <x-nav-pill :href="route('admin.index')" :active="request()->routeIs('admin.index')">
                    Dashboard
                </x-nav-pill>
                <x-nav-pill :href="route('admin.anomalies.index')" :active="request()->routeIs('admin.anomalies.*')">
                    Anomali FA
                </x-nav-pill>
                <x-nav-pill :href="route('admin.users.index')" :active="request()->routeIs('admin.users.*')">
                    User
                </x-nav-pill>
                <x-nav-pill :href="route('admin.settings.index')" :active="request()->routeIs('admin.settings.*')">
                    Pengaturan
                </x-nav-pill>
                <x-nav-pill :href="route('gudang.index')">
                    Lihat
                </x-nav-pill>
                <form method="POST" action="{{ route('admin.logout') }}" class="inline">
                    @csrf
                    <x-button type="submit" variant="danger" size="sm">
                        Keluar
                    </x-button>
                </form>
            </nav>
        @else
            <x-nav-pill :href="route('admin.index')" class="border border-border-hairline bg-surface-card shadow-soft">
                <span class="grid h-6 w-6 place-content-center rounded-pill bg-brand-50 text-brand-600" aria-hidden="true">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.118a7.5 7.5 0 0 1 15 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.5-1.632Z" />
                    </svg>
                </span>
                <span>Admin</span>
            </x-nav-pill>
        @endif
    </div>
</header>

<main class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
    @if (session('success'))
        <x-alert variant="success" class="mb-5">
            {{ session('success') }}
        </x-alert>
    @endif

    @if (session('error'))
        <x-alert variant="error" class="mb-5">
            {{ session('error') }}
        </x-alert>
    @endif

    @if ($errors->any())
        <x-alert variant="error" class="mb-5">
            <ul class="list-inside list-disc space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </x-alert>
    @endif

    @if (session('csv_errors'))
        <x-alert variant="warning" class="mb-5">
            <p class="font-medium">Catatan baris:</p>
            <ul class="mt-1 list-inside list-disc space-y-0.5 text-caption">
                @foreach (session('csv_errors') as $csvError)
                    <li>{{ $csvError }}</li>
                @endforeach
            </ul>
        </x-alert>
    @endif

    @yield('content')
</main>
</body>
</html>
