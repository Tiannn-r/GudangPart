<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Gudang Part')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 text-slate-900 antialiased min-h-screen">
    <header class="bg-white border-b border-slate-200 sticky top-0 z-30">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 h-14 flex items-center justify-between gap-4">
            <div class="flex items-center gap-4 overflow-x-auto">
                <a href="{{ route('dashboard') }}" class="font-semibold text-slate-900 tracking-tight flex items-center gap-2 shrink-0">
                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-md bg-slate-900 text-white text-xs font-bold">GP</span>
                    <span>Gudang Part</span>
                </a>
                <nav class="flex items-center gap-1 text-xs sm:text-sm whitespace-nowrap">
                    <a href="{{ route('dashboard') }}"
                       class="px-2.5 py-1.5 rounded-md font-medium {{ request()->routeIs('dashboard', 'sets.*') ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                        Dashboard
                    </a>
                    <a href="{{ route('admin.incoming-batches.index') }}"
                       class="px-2.5 py-1.5 rounded-md font-medium {{ request()->routeIs('admin.incoming-batches.*') ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                        Input Stok
                    </a>
                    <a href="{{ route('admin.bulk-maker.index') }}"
                       class="px-2.5 py-1.5 rounded-md font-medium {{ request()->routeIs('admin.bulk-maker.*') ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                        Bulk Maker
                    </a>
                    <a href="{{ route('admin.makers.index') }}"
                       class="px-2.5 py-1.5 rounded-md font-medium {{ request()->routeIs('admin.makers.*') ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                        Maker
                    </a>
                    <a href="{{ route('admin.shifts.index') }}"
                       class="px-2.5 py-1.5 rounded-md font-medium {{ request()->routeIs('admin.shifts.*') ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                        Shift
                    </a>
                    <a href="{{ route('admin.parts.index') }}"
                       class="px-2.5 py-1.5 rounded-md font-medium {{ request()->routeIs('admin.parts.*') ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                        Katalog Part
                    </a>
                    <a href="{{ route('admin.products.index') }}"
                       class="px-2.5 py-1.5 rounded-md font-medium {{ request()->routeIs('admin.products.*') ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-slate-100' }}">
                        Produk &amp; API
                    </a>
                </nav>
            </div>
            <div class="hidden md:block text-xs text-slate-400 shrink-0">
                WIB · {{ now()->format('d M Y H:i') }}
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 py-6 space-y-5">
        @if (session('success'))
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800">
                {{ session('success') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-2.5 text-sm text-red-700">
                <ul class="list-disc pl-4 space-y-0.5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
