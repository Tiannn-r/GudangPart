<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Gudang Part')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Mono:wght@400;500;600&family=IBM+Plex+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
@php
    $isAdminArea = request()->routeIs('admin.*') && !request()->routeIs('admin.login');
@endphp

<header class="border-b border-slate-200 bg-white">
    <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
        <div class="flex items-center gap-2.5">
            <a href="{{ route($isAdminArea ? 'admin.index' : 'gudang.index') }}" class="flex items-center gap-2 text-slate-900">
                <span class="grid size-8 place-content-center rounded-md bg-slate-900 text-white">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="m3.3 7 8.7 5 8.7-5M12 22V12" />
                    </svg>
                </span>
                <span class="text-sm font-bold tracking-wider text-slate-900">GUDANG PART</span>
            </a>

            @if ($isAdminArea)
                <span class="rounded border border-indigo-200 bg-indigo-50 px-2 py-0.5 text-[11px] font-medium text-indigo-700">Admin</span>
            @else
                <span class="rounded border border-slate-200 bg-slate-100 px-2 py-0.5 text-[11px] font-medium text-slate-600">Read-Only</span>
            @endif
        </div>

        @if ($isAdminArea)
            <nav class="flex flex-wrap items-center gap-1" aria-label="Navigasi Admin">
                <a href="{{ route('admin.index') }}"
                   class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors {{ request()->routeIs('admin.index') ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                    Dashboard
                </a>
                <a href="{{ route('admin.anomalies.index') }}"
                   class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors {{ request()->routeIs('admin.anomalies.*') ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                    Anomali FA
                </a>
                <a href="{{ route('admin.users.index') }}"
                   class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors {{ request()->routeIs('admin.users.*') ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                    User
                </a>
                <a href="{{ route('admin.settings.index') }}"
                   class="rounded-md px-3 py-1.5 text-xs font-medium transition-colors {{ request()->routeIs('admin.settings.*') ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                    Pengaturan
                </a>
                <a href="{{ route('gudang.index') }}"
                   class="rounded-md px-2.5 py-1.5 text-xs text-slate-500 hover:bg-slate-100 hover:text-slate-800">
                    Lihat
                </a>
                <form method="POST" action="{{ route('admin.logout') }}" class="inline">
                    @csrf
                    <button type="submit" class="cursor-pointer rounded-md px-2.5 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50">
                        Keluar
                    </button>
                </form>
            </nav>
        @else
            <a href="{{ route('admin.index') }}" class="text-xs font-medium text-slate-500 hover:text-slate-800">
                Admin
            </a>
        @endif
    </div>
</header>

<main class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6">
    @if (session('success'))
        <div class="mb-4 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-900">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-2.5 text-sm text-red-900">
            {{ session('error') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-2.5 text-sm text-red-900">
            <ul class="list-inside list-disc space-y-0.5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (session('csv_errors'))
        <div class="mb-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-900">
            <p class="font-medium">Catatan baris:</p>
            <ul class="mt-1 list-inside list-disc space-y-0.5 text-xs">
                @foreach (session('csv_errors') as $csvError)
                    <li>{{ $csvError }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @yield('content')
</main>
</body>
</html>
