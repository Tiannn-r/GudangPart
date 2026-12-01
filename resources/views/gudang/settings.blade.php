@extends('layouts.app')

@section('title', 'Pengaturan - Gudang Part')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <h1 class="text-xl font-semibold tracking-tight text-slate-900">Pengaturan Master</h1>
        <a href="{{ route('gudang.index') }}"
           class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
            Kembali
        </a>
    </div>

    @if (session('new_token_plain'))
        <div class="rounded-lg border border-emerald-300 bg-emerald-50 p-4">
            <p class="text-sm font-semibold text-emerald-900">
                Token API baru untuk {{ session('new_token_product') }} (salin sekarang):
            </p>
            <code class="mt-2 block select-all rounded border border-emerald-200 bg-white px-3 py-2 font-mono text-xs text-slate-900">
                {{ session('new_token_plain') }}
            </code>
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {{-- 1. Daftar Maker --}}
        <section class="rounded-lg border border-slate-200 bg-white p-4">
            <h2 class="mb-3 text-base font-semibold text-slate-900">Daftar Maker</h2>

            <form method="POST" action="{{ route('settings.makers.store') }}" class="mb-4 flex gap-2">
                @csrf
                <input type="text"
                       name="name"
                       required
                       placeholder="Nama maker"
                       class="flex-1 rounded-md border border-slate-300 px-3 py-1.5 text-sm">
                <input type="text"
                       name="notes"
                       placeholder="Catatan"
                       class="w-36 rounded-md border border-slate-300 px-3 py-1.5 text-sm">
                <button type="submit" class="cursor-pointer rounded-md bg-slate-900 px-3.5 py-1.5 text-sm font-medium text-white hover:bg-slate-800">
                    Tambah
                </button>
            </form>

            <div class="divide-y divide-slate-200 border-t border-slate-200">
                @forelse ($makers as $maker)
                    <div class="flex items-center justify-between gap-2 py-2.5 text-sm">
                        <form method="POST" action="{{ route('settings.makers.update', $maker) }}" class="flex flex-1 items-center gap-2">
                            @csrf
                            @method('PUT')
                            <input type="text" name="name" value="{{ $maker->name }}" required
                                   class="w-40 rounded border border-slate-200 px-2 py-1 text-sm text-slate-900">
                            <input type="text" name="notes" value="{{ $maker->notes }}" placeholder="Catatan"
                                   class="flex-1 rounded border border-slate-200 px-2 py-1 text-xs text-slate-600">
                            <span class="text-xs tabular-nums text-slate-400">{{ $maker->part_units_count }} unit</span>
                            <button type="submit" class="cursor-pointer rounded border border-slate-300 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                Simpan
                            </button>
                        </form>
                        <form method="POST" action="{{ route('settings.makers.destroy', $maker) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="cursor-pointer rounded border border-red-200 px-2 py-1 text-xs font-medium text-red-600 hover:bg-red-50">
                                Hapus
                            </button>
                        </form>
                    </div>
                @empty
                    <p class="py-4 text-sm text-slate-500">Belum ada maker.</p>
                @endforelse
            </div>
        </section>

        {{-- 2. Produk & API Token --}}
        <section class="rounded-lg border border-slate-200 bg-white p-4">
            <h2 class="mb-3 text-base font-semibold text-slate-900">Produk &amp; Token API</h2>

            <form method="POST" action="{{ route('settings.products.store') }}" class="mb-4 flex gap-2">
                @csrf
                <input type="text"
                       name="code"
                       required
                       placeholder="Kode (S01)"
                       class="w-28 rounded-md border border-slate-300 px-3 py-1.5 text-sm uppercase">
                <input type="text"
                       name="name"
                       required
                       placeholder="Nama produk"
                       class="flex-1 rounded-md border border-slate-300 px-3 py-1.5 text-sm">
                <button type="submit" class="cursor-pointer rounded-md bg-slate-900 px-3.5 py-1.5 text-sm font-medium text-white hover:bg-slate-800">
                    Tambah
                </button>
            </form>

            <div class="space-y-3 border-t border-slate-200 pt-3">
                @foreach ($products as $product)
                    <div class="rounded-md border border-slate-200 p-3">
                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="font-semibold text-slate-900">{{ $product->code }}</span>
                                <span class="ml-1.5 text-sm text-slate-600">{{ $product->name }}</span>
                                <span class="ml-2 text-xs tabular-nums text-slate-400">({{ $product->part_units_count }} unit)</span>
                            </div>

                            <form method="POST" action="{{ route('settings.products.tokens.store', $product) }}" class="flex items-center gap-1.5">
                                @csrf
                                <input type="text" name="token_name" placeholder="Nama token"
                                       class="w-28 rounded border border-slate-300 px-2 py-1 text-xs">
                                <button type="submit" class="cursor-pointer rounded bg-emerald-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-emerald-700">
                                    Buat Token
                                </button>
                            </form>
                        </div>

                        @if ($product->tokens->isNotEmpty())
                            <div class="space-y-1 border-t border-slate-100 pt-2">
                                @foreach ($product->tokens as $token)
                                    <div class="flex items-center justify-between text-xs text-slate-600">
                                        <span>
                                            {{ $token->name }}
                                            <span class="text-slate-400">· dibuat {{ $token->created_at?->format('d/m/y H:i') }}</span>
                                        </span>
                                        <form method="POST" action="{{ route('settings.products.tokens.destroy', [$product, $token->id]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="cursor-pointer text-red-600 hover:underline">Cabut</button>
                                        </form>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    </div>

    {{-- 3. Katalog Part & Resep Gabungan --}}
    <section class="rounded-lg border border-slate-200 bg-white p-4" x-data="{ newIsComposite: false }">
        <h2 class="mb-3 text-base font-semibold text-slate-900">Katalog Part &amp; Resep Gabungan</h2>

        <form method="POST" action="{{ route('settings.parts.store') }}" class="mb-4 rounded-md border border-slate-200 bg-slate-50 p-3">
            @csrf
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-12">
                <div class="sm:col-span-2">
                    <input type="text" name="part_code" required placeholder="Kode (15)"
                           class="w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
                </div>
                <div class="sm:col-span-4">
                    <input type="text" name="name" required placeholder="Nama part"
                           class="w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
                </div>
                <div class="sm:col-span-2">
                    <select name="role" class="w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
                        <option value="main">main</option>
                        <option value="component">component</option>
                    </select>
                </div>
                <div class="flex items-center sm:col-span-2">
                    <label class="inline-flex items-center gap-1.5 text-sm text-slate-700">
                        <input type="checkbox" name="is_composite" value="1" x-model="newIsComposite" class="rounded border-slate-300">
                        Gabungan
                    </label>
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" class="w-full cursor-pointer rounded-md bg-slate-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-slate-800">
                        Tambah Part
                    </button>
                </div>
            </div>

            <div x-show="newIsComposite" x-cloak class="mt-3 flex flex-wrap items-center gap-3 border-t border-slate-200 pt-2.5 text-xs">
                <span class="font-medium text-slate-600">Komponen penyusun:</span>
                @foreach ($componentOptions as $opt)
                    <label class="inline-flex items-center gap-1 text-slate-700">
                        <input type="checkbox" name="component_ids[]" value="{{ $opt->id }}" class="rounded border-slate-300">
                        Part {{ $opt->part_code }} ({{ $opt->name }})
                    </label>
                @endforeach
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-xs font-medium text-slate-600">
                    <tr>
                        <th class="px-3 py-2">Kode</th>
                        <th class="px-3 py-2">Nama Part</th>
                        <th class="px-3 py-2">Peran</th>
                        <th class="px-3 py-2">Gabungan</th>
                        <th class="px-3 py-2">Penyusun</th>
                        <th class="px-3 py-2 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @foreach ($parts as $part)
                        @php
                            $selectedCompIds = $part->componentParts->pluck('id')->all();
                        @endphp
                        <tr>
                            <td colspan="6" class="p-0">
                                <form method="POST" action="{{ route('settings.parts.update', $part) }}"
                                      class="grid grid-cols-12 items-center gap-2 px-3 py-2">
                                    @csrf
                                    @method('PUT')
                                    <div class="col-span-2">
                                        <input type="text" name="part_code" value="{{ $part->part_code }}" required
                                               class="w-full rounded border border-slate-200 px-2 py-1 text-sm font-medium">
                                    </div>
                                    <div class="col-span-3">
                                        <input type="text" name="name" value="{{ $part->name }}" required
                                               class="w-full rounded border border-slate-200 px-2 py-1 text-sm">
                                    </div>
                                    <div class="col-span-2">
                                        <select name="role" class="w-full rounded border border-slate-200 bg-white px-2 py-1 text-xs">
                                            <option value="main" @selected($part->role === 'main')>main</option>
                                            <option value="component" @selected($part->role === 'component')>component</option>
                                        </select>
                                    </div>
                                    <div class="col-span-1">
                                        <input type="hidden" name="is_composite" value="0">
                                        <input type="checkbox" name="is_composite" value="1" @checked($part->is_composite)
                                               aria-label="Part gabungan" class="rounded border-slate-300">
                                    </div>
                                    <div class="col-span-3 flex flex-wrap gap-2 text-xs">
                                        @if ($part->role === 'main')
                                            @foreach ($componentOptions->where('id', '!=', $part->id) as $opt)
                                                <label class="inline-flex items-center gap-1 text-slate-600">
                                                    <input type="checkbox" name="component_ids[]" value="{{ $opt->id }}"
                                                           @checked(in_array($opt->id, $selectedCompIds, true))
                                                           class="rounded border-slate-300">
                                                    P{{ $opt->part_code }}
                                                </label>
                                            @endforeach
                                        @else
                                            <span class="text-slate-400">-</span>
                                        @endif
                                    </div>
                                    <div class="col-span-1 text-right">
                                        <button type="submit" class="cursor-pointer rounded border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                            Simpan
                                        </button>
                                    </div>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
