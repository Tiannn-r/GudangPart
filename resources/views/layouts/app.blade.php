<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Gudang Part')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        [x-cloak] { display: none !important; }
    </style>
</head>
<body class="min-h-screen bg-slate-50 text-slate-900 antialiased">
@php
    $isAdminArea = request()->routeIs('admin.*') && !request()->routeIs('admin.login');
    $boardRoute = $isAdminArea ? 'admin.index' : 'gudang.index';
    $onBoard = $isAdminArea ? request()->routeIs('admin.index') : request()->routeIs('gudang.index');
    $currentProductFilter = (string) request()->query('product_id', '');
    $productsList = $sidebarProducts ?? collect();
@endphp

<div class="flex min-h-screen w-full"
     x-data="{
        open: localStorage.getItem('gudang_sidebar_open') !== 'false',
        mobileOpen: false,
        toggle() {
            this.open = !this.open;
            localStorage.setItem('gudang_sidebar_open', this.open);
        }
     }">

    {{-- Backdrop Mobile --}}
    <div x-show="mobileOpen"
         x-cloak
         @click="mobileOpen = false"
         class="fixed inset-0 z-30 bg-slate-900/40 md:hidden"></div>

    {{-- Retracting Sidebar (gaya hover.dev) --}}
    <aside :class="[
                open ? 'w-60' : 'w-16',
                mobileOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0'
           ]"
           class="fixed inset-y-0 left-0 z-40 flex h-screen shrink-0 flex-col justify-between border-r border-slate-200 bg-white p-2 transition-all duration-300 ease-in-out md:sticky md:top-0">

        <div class="overflow-y-auto overflow-x-hidden">
            {{-- Header Brand --}}
            <div class="mb-3 border-b border-slate-200 pb-3">
                <a href="{{ route($boardRoute) }}"
                   class="flex cursor-pointer items-center justify-between rounded-md p-1.5 transition-colors hover:bg-slate-100">
                    <div class="flex items-center gap-2.5">
                        <div class="grid size-9 shrink-0 place-content-center rounded-md bg-indigo-600 text-white">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="m3.3 7 8.7 5 8.7-5M12 22V12" />
                            </svg>
                        </div>
                        <div x-show="open" x-transition.opacity.duration.200ms class="whitespace-nowrap">
                            <span class="block text-sm font-semibold text-slate-900">Gudang Part</span>
                            <span class="block text-[11px] text-slate-500">{{ $isAdminArea ? 'Panel Admin' : 'Pantau Stok' }}</span>
                        </div>
                    </div>
                </a>
            </div>

            {{-- Navigasi Utama --}}
            <nav class="space-y-1" aria-label="Sidebar navigasi">
                <a href="{{ route($boardRoute) }}"
                   title="Semua Part"
                   class="relative flex h-10 w-full items-center rounded-md transition-colors {{ ($onBoard && $currentProductFilter === '') ? 'bg-indigo-50 text-indigo-800' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <div class="grid h-full w-10 shrink-0 place-content-center">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <rect width="7" height="7" x="3" y="3" rx="1" />
                            <rect width="7" height="7" x="14" y="3" rx="1" />
                            <rect width="7" height="7" x="14" y="14" rx="1" />
                            <rect width="7" height="7" x="3" y="14" rx="1" />
                        </svg>
                    </div>
                    <span x-show="open" x-transition.opacity.duration.200ms class="whitespace-nowrap text-xs font-medium">
                        Semua Part
                    </span>
                </a>

                <a href="{{ route($boardRoute, ['product_id' => 'gudang']) }}"
                   title="Stok Gudang"
                   class="relative flex h-10 w-full items-center rounded-md transition-colors {{ ($onBoard && $currentProductFilter === 'gudang') ? 'bg-indigo-50 text-indigo-800' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                    <div class="grid h-full w-10 shrink-0 place-content-center">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 9l9-6 9 6v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 22V12h6v10" />
                        </svg>
                    </div>
                    <span x-show="open" x-transition.opacity.duration.200ms class="whitespace-nowrap text-xs font-medium">
                        Stok Gudang
                    </span>
                </a>

                {{-- Daftar Part per Produk (P9, S01, dst.) --}}
                <div class="pt-3">
                    <p x-show="open" x-transition.opacity class="px-3 pb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                        Produk
                    </p>
                    <div class="space-y-1">
                        @foreach ($productsList as $prod)
                            @php
                                $isProdActive = $onBoard && $currentProductFilter === (string) $prod->id;
                            @endphp
                            <a href="{{ route($boardRoute, ['product_id' => $prod->id]) }}"
                               title="List Part {{ $prod->code }}"
                               class="relative flex h-10 w-full items-center rounded-md transition-colors {{ $isProdActive ? 'bg-indigo-50 text-indigo-800' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                                <div class="grid h-full w-10 shrink-0 place-content-center">
                                    <span class="inline-flex min-w-[26px] items-center justify-center rounded border px-1 py-0.5 text-[10px] font-bold tracking-tight {{ $isProdActive ? 'border-indigo-300 bg-white text-indigo-700' : 'border-slate-200 bg-slate-50 text-slate-700' }}">
                                        {{ $prod->code }}
                                    </span>
                                </div>
                                <span x-show="open" x-transition.opacity.duration.200ms class="truncate whitespace-nowrap text-xs font-medium">
                                    List Part {{ $prod->code }}
                                </span>
                            </a>
                        @endforeach
                    </div>
                </div>

                @if ($isAdminArea)
                    {{-- Menu Khusus Admin (Hanya muncul di /admin) --}}
                    <div class="mt-3 border-t border-slate-200 pt-3">
                        <p x-show="open" x-transition.opacity class="px-3 pb-1 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                            Admin
                        </p>
                        <div class="space-y-1">
                            <a href="{{ route('admin.users.index') }}"
                               title="User"
                               class="relative flex h-10 w-full items-center rounded-md transition-colors {{ request()->routeIs('admin.users.*') ? 'bg-indigo-50 text-indigo-800' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                                <div class="grid h-full w-10 shrink-0 place-content-center">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                                        <circle cx="9" cy="7" r="4" />
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75" />
                                    </svg>
                                </div>
                                <span x-show="open" x-transition.opacity.duration.200ms class="whitespace-nowrap text-xs font-medium">
                                    User
                                </span>
                            </a>

                            <a href="{{ route('admin.settings.index') }}"
                               title="Pengaturan"
                               class="relative flex h-10 w-full items-center rounded-md transition-colors {{ request()->routeIs('admin.settings.*') ? 'bg-indigo-50 text-indigo-800' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                                <div class="grid h-full w-10 shrink-0 place-content-center">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z" />
                                        <circle cx="12" cy="12" r="3" />
                                    </svg>
                                </div>
                                <span x-show="open" x-transition.opacity.duration.200ms class="whitespace-nowrap text-xs font-medium">
                                    Pengaturan
                                </span>
                            </a>

                            <a href="{{ route('gudang.index') }}"
                               title="Tampilan Utama"
                               class="relative flex h-10 w-full items-center rounded-md text-slate-600 transition-colors hover:bg-slate-100 hover:text-slate-900">
                                <div class="grid h-full w-10 shrink-0 place-content-center">
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14 21 3" />
                                    </svg>
                                </div>
                                <span x-show="open" x-transition.opacity.duration.200ms class="whitespace-nowrap text-xs font-medium">
                                    Tampilan Utama
                                </span>
                            </a>
                        </div>
                    </div>
                @endif
            </nav>
        </div>

        {{-- Bawah Sidebar: Logout (Admin) + Toggle Retract --}}
        <div class="space-y-1 border-t border-slate-200 pt-2">
            @if ($isAdminArea && auth()->check())
                <form method="POST" action="{{ route('admin.logout') }}">
                    @csrf
                    <button type="submit"
                            title="Keluar"
                            class="flex h-10 w-full cursor-pointer items-center rounded-md text-red-600 transition-colors hover:bg-red-50">
                        <div class="grid h-full w-10 shrink-0 place-content-center">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9" />
                            </svg>
                        </div>
                        <span x-show="open" x-transition.opacity.duration.200ms class="whitespace-nowrap text-xs font-medium">
                            Keluar
                        </span>
                    </button>
                </form>
            @endif

            <button type="button"
                    @click="toggle()"
                    class="hidden h-10 w-full cursor-pointer items-center rounded-md text-slate-600 transition-colors hover:bg-slate-100 hover:text-slate-900 md:flex">
                <div class="grid h-full w-10 shrink-0 place-content-center">
                    <svg class="h-4 w-4 transition-transform duration-300"
                         :class="open ? '' : 'rotate-180'"
                         viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m11 17-5-5 5-5M18 17l-5-5 5-5" />
                    </svg>
                </div>
                <span x-show="open" x-transition.opacity.duration.200ms class="whitespace-nowrap text-xs font-medium">
                    Sembunyikan
                </span>
            </button>
        </div>
    </aside>

    {{-- Konten Utama --}}
    <div class="flex min-w-0 flex-1 flex-col">
        {{-- Bar Atas Mobile --}}
        <header class="flex items-center justify-between border-b border-slate-200 bg-white px-4 py-2.5 md:hidden">
            <button type="button"
                    @click="mobileOpen = true"
                    aria-label="Buka menu"
                    class="inline-flex cursor-pointer items-center gap-2 rounded-md border border-slate-200 px-2.5 py-1.5 text-sm font-medium text-slate-700">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
                <span>Menu</span>
            </button>
            <span class="text-sm font-semibold text-slate-900">Gudang Part</span>
        </header>

        <main class="mx-auto w-full max-w-7xl flex-1 px-4 py-6 sm:px-6">
            @if (session('success'))
                <div class="mb-4 flex items-center justify-between rounded-md border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-900">
                    <span>{{ session('success') }}</span>
                </div>
            @endif

            @if (session('error'))
                <div class="mb-4 flex items-center justify-between rounded-md border border-red-200 bg-red-50 px-4 py-2.5 text-sm text-red-900">
                    <span>{{ session('error') }}</span>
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
                    <p class="font-medium">Catatan baris CSV:</p>
                    <ul class="mt-1 list-inside list-disc space-y-0.5 text-xs">
                        @foreach (session('csv_errors') as $csvError)
                            <li>{{ $csvError }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
