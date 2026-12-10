<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Gudang Part')</title>
    <link rel="icon" type="image/jpeg" href="{{ asset('images/gudang-part-logo.jpeg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-surface-page text-ink-primary antialiased">
@php
    $isAdminArea = request()->routeIs('admin.*') && !request()->routeIs('admin.login');
@endphp

@if ($isAdminArea)
    <div x-data="{ sidebarOpen: false }"
         @keydown.escape.window="sidebarOpen = false"
         class="flex min-h-screen flex-col lg:flex-row">
        {{-- Mobile Top Bar --}}
        <header class="flex items-center justify-between border-b border-border-hairline bg-surface-card px-4 py-3 lg:hidden">
            <a href="{{ route('admin.index') }}" class="flex items-center gap-2.5">
                <img src="{{ asset('images/gudang-part-logo.jpeg') }}"
                     alt="Logo Gudang Part"
                     class="h-10 w-10 shrink-0 rounded-control border border-border-hairline object-cover">
                <div class="leading-tight">
                    <span class="block text-label font-bold tracking-tight text-ink-primary">GUDANG PART</span>
                    <span class="block text-caption font-medium tracking-wider text-ink-muted uppercase">Admin</span>
                </div>
            </a>

            <button type="button"
                    @click="sidebarOpen = true"
                    class="grid h-10 w-10 cursor-pointer place-content-center rounded-pill border border-border-hairline bg-surface-card text-ink-primary hover:bg-surface-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30"
                    aria-label="Buka Menu">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5" />
                </svg>
            </button>
        </header>

        {{-- Mobile Backdrop --}}
        <div x-show="sidebarOpen"
             x-cloak
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             @click="sidebarOpen = false"
             class="fixed inset-0 z-40 bg-ink-primary/40 backdrop-blur-sm lg:hidden"
             aria-hidden="true"></div>

        {{-- Left Sidebar (Final Assembly Style) --}}
        <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
               class="fixed inset-y-0 left-0 z-50 flex w-72 shrink-0 flex-col justify-between border-r border-border-hairline bg-surface-card p-4 transition-transform duration-200 lg:sticky lg:top-0 lg:h-screen lg:overflow-y-auto">
            <div class="space-y-4">
                {{-- Brand Header --}}
                <div class="flex items-center justify-between gap-2 px-1 py-1">
                    <a href="{{ route('admin.index') }}" class="flex items-center gap-3 rounded-control focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30">
                        <img src="{{ asset('images/gudang-part-logo.jpeg') }}"
                             alt="Logo Gudang Part"
                             class="h-11 w-11 shrink-0 rounded-control border border-border-hairline object-cover">
                        <div class="leading-tight">
                            <span class="block text-card-title font-bold tracking-tight text-ink-primary">GUDANG PART</span>
                            <span class="block text-caption font-medium tracking-wider text-ink-muted uppercase">Pemantauan Part</span>
                        </div>
                    </a>

                    <button type="button"
                            @click="sidebarOpen = false"
                            class="grid h-9 w-9 cursor-pointer place-content-center rounded-pill text-ink-muted hover:bg-surface-muted hover:text-ink-primary lg:hidden"
                            aria-label="Tutup Menu">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <nav class="space-y-3" aria-label="Navigasi Admin">
                    {{-- Group 1: Operasional --}}
                    <div class="rounded-card border border-border-hairline bg-surface-page p-3">
                        <div class="mb-2 flex items-center gap-2 px-1">
                            <span class="grid h-6 w-6 place-content-center rounded-control bg-brand-50 text-brand-600" aria-hidden="true">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z" />
                                </svg>
                            </span>
                            <span class="text-caption font-semibold tracking-wider text-ink-secondary uppercase">Operasional</span>
                        </div>
                        <div class="space-y-1">
                            <x-nav-pill variant="sidebar" class="w-full" :href="route('admin.index')" :active="request()->routeIs('admin.index')">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z" />
                                </svg>
                                <span>Dashboard</span>
                            </x-nav-pill>
                            <x-nav-pill variant="sidebar" class="w-full" :href="route('admin.anomalies.index')" :active="request()->routeIs('admin.anomalies.*')">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0 3.75h.008v.008H12v-.008ZM10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z" />
                                </svg>
                                <span>Anomali FA</span>
                            </x-nav-pill>
                            <x-nav-pill variant="sidebar" class="w-full" :href="route('gudang.index')">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                                </svg>
                                <span>Lihat</span>
                            </x-nav-pill>
                        </div>
                    </div>

                    {{-- Group 2: Administrator --}}
                    <div class="rounded-card border border-border-hairline bg-surface-page p-3">
                        <div class="mb-2 flex items-center gap-2 px-1">
                            <span class="grid h-6 w-6 place-content-center rounded-control bg-info-50 text-info-700" aria-hidden="true">
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z" />
                                </svg>
                            </span>
                            <span class="text-caption font-semibold tracking-wider text-ink-secondary uppercase">Administrator</span>
                        </div>
                        <div class="space-y-1">
                            <x-nav-pill variant="sidebar" class="w-full" :href="route('admin.users.index')" :active="request()->routeIs('admin.users.*')">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" />
                                </svg>
                                <span>User</span>
                            </x-nav-pill>
                            <x-nav-pill variant="sidebar" class="w-full" :href="route('admin.settings.index')" :active="request()->routeIs('admin.settings.*')">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                </svg>
                                <span>Pengaturan</span>
                            </x-nav-pill>
                        </div>
                    </div>
                </nav>
            </div>

            {{-- Bottom User Card & Keluar --}}
            <div class="mt-6 space-y-2.5 border-t border-border-hairline pt-4">
                <div class="flex items-center gap-3 rounded-card border border-border-hairline bg-surface-page p-3">
                    <span class="grid h-9 w-9 shrink-0 place-content-center rounded-pill bg-brand-50 text-brand-600" aria-hidden="true">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.118a7.5 7.5 0 0 1 15 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.5-1.632Z" />
                        </svg>
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-label font-semibold text-ink-primary">{{ auth()->user()?->name ?? 'Admin' }}</p>
                        <x-badge kind="status" value="info" class="mt-0.5">Admin</x-badge>
                    </div>
                </div>

                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <x-button type="submit" variant="danger" size="sm" class="w-full">
                        <svg class="h-4 w-4 text-danger-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9" />
                        </svg>
                        <span>Keluar</span>
                    </x-button>
                </form>
            </div>
        </aside>

        <main class="min-w-0 flex-1">
            <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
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
            </div>
        </main>
    </div>
@else
    <header class="border-b border-border-hairline bg-surface-card">
        <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6 lg:px-8">
            <div class="flex items-center gap-3">
                <a href="{{ route('gudang.index') }}"
                   class="flex items-center gap-3 rounded-control focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30">
                    <img src="{{ asset('images/gudang-part-logo.jpeg') }}"
                         alt="Logo Gudang Part"
                         class="h-11 w-11 shrink-0 rounded-control border border-border-hairline object-cover">
                    <div class="leading-tight">
                        <span class="block text-card-title font-bold tracking-tight text-ink-primary">GUDANG PART</span>
                        <span class="block text-caption font-medium tracking-wider text-ink-muted uppercase">Pemantauan Part &amp; Maker</span>
                    </div>
                </a>

                <x-badge kind="neutral">Read-Only</x-badge>
            </div>

            <x-nav-pill :href="route('admin.index')" class="border border-border-hairline bg-surface-card shadow-soft">
                <span class="grid h-6 w-6 place-content-center rounded-pill bg-brand-50 text-brand-600" aria-hidden="true">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.118a7.5 7.5 0 0 1 15 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.5-1.632Z" />
                    </svg>
                </span>
                <span>Admin</span>
            </x-nav-pill>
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
@endif
</body>
</html>
