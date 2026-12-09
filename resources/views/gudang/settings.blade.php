@extends('layouts.app')

@section('title', 'Pengaturan - Gudang Part')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <h1 class="text-lg font-semibold text-slate-900">Pengaturan Master</h1>
        <a href="{{ route('admin.index') }}"
           class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">
            Kembali
        </a>
    </div>

    @if (session('new_token_plain'))
        <div class="rounded-lg border border-emerald-300 bg-emerald-50 p-4">
            <p class="text-xs font-semibold text-emerald-900">
                Token API baru untuk {{ session('new_token_product') }}:
            </p>
            <code class="mt-1.5 block select-all rounded border border-emerald-200 bg-white px-3 py-2 font-mono text-xs text-slate-900">
                {{ session('new_token_plain') }}
            </code>
        </div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {{-- 1. Daftar Maker --}}
        <section class="rounded-lg border border-slate-200 bg-white p-4">
            <h2 class="mb-3 text-sm font-semibold text-slate-900">Daftar Maker</h2>

            <form method="POST" action="{{ route('admin.settings.makers.store') }}" class="mb-4 flex gap-2">
                @csrf
                <input type="text" name="name" required placeholder="Nama maker (Abdul)" class="flex-1 rounded-md border border-slate-300 px-3 py-1.5 text-xs">
                <input type="text" name="notes" placeholder="Bagian" class="w-32 rounded-md border border-slate-300 px-3 py-1.5 text-xs">
                <button type="submit" class="cursor-pointer rounded-md bg-slate-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-800">Tambah</button>
            </form>

            <div class="divide-y divide-slate-200 border-t border-slate-200">
                @forelse ($makers as $maker)
                    <div class="flex items-center justify-between gap-2 py-2 text-xs">
                        <form method="POST" action="{{ route('admin.settings.makers.update', $maker) }}" class="flex flex-1 items-center gap-2">
                            @csrf
                            @method('PUT')
                            <input type="text" name="name" value="{{ $maker->name }}" required class="w-36 rounded border border-slate-200 px-2 py-1 text-slate-900">
                            <input type="text" name="notes" value="{{ $maker->notes }}" placeholder="Bagian" class="flex-1 rounded border border-slate-200 px-2 py-1 text-slate-600">
                            <span class="tabular-nums text-slate-400">{{ $maker->part_units_count }}</span>
                            <button type="submit" class="cursor-pointer rounded border border-slate-300 px-2 py-1 font-medium text-slate-700 hover:bg-slate-50">Simpan</button>
                        </form>
                        <form method="POST" action="{{ route('admin.settings.makers.destroy', $maker) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="cursor-pointer rounded border border-red-200 px-2 py-1 font-medium text-red-600 hover:bg-red-50">Hapus</button>
                        </form>
                    </div>
                @empty
                    <p class="py-4 text-xs text-slate-500">Belum ada maker.</p>
                @endforelse
            </div>
        </section>

        {{-- 2. Produk & Token API --}}
        <section class="rounded-lg border border-slate-200 bg-white p-4">
            <h2 class="mb-3 text-sm font-semibold text-slate-900">Produk &amp; Token API</h2>

            <form method="POST" action="{{ route('admin.settings.products.store') }}" class="mb-4 grid grid-cols-1 gap-2 sm:grid-cols-12">
                @csrf
                <input type="text" name="code" required placeholder="Kode" class="sm:col-span-2 rounded-md border border-slate-300 px-2.5 py-1.5 text-xs uppercase">
                <input type="text" name="name" required placeholder="Nama produk" class="sm:col-span-4 rounded-md border border-slate-300 px-2.5 py-1.5 text-xs">
                <select name="sync_mode" class="sm:col-span-3 rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs">
                    @foreach ($syncModes as $mode)
                        <option value="{{ $mode->value }}">{{ $mode->value }}</option>
                    @endforeach
                </select>
                <input type="text" name="fa_connection" placeholder="fa_conn" class="sm:col-span-2 rounded-md border border-slate-300 px-2 py-1.5 text-xs">
                <button type="submit" class="sm:col-span-1 cursor-pointer rounded-md bg-slate-900 px-2 py-1.5 text-xs font-medium text-white hover:bg-slate-800">+</button>
            </form>

            <div class="space-y-3 border-t border-slate-200 pt-3">
                @foreach ($products as $product)
                    <div class="rounded-md border border-slate-200 p-3">
                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                            <div class="text-xs">
                                <span class="font-semibold text-slate-900">{{ $product->code }}</span>
                                <span class="ml-1 text-slate-600">{{ $product->name }}</span>
                                <span class="ml-1.5 rounded border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-[10px] font-medium text-slate-700">{{ $product->sync_mode->value }}</span>
                            </div>

                            <form method="POST" action="{{ route('admin.settings.products.tokens.store', $product) }}" class="flex items-center gap-1.5">
                                @csrf
                                <input type="text" name="token_name" placeholder="Nama token" class="w-24 rounded border border-slate-300 px-2 py-1 text-xs">
                                <button type="submit" class="cursor-pointer rounded bg-emerald-600 px-2.5 py-1 text-xs font-medium text-white hover:bg-emerald-700">Buat Token</button>
                            </form>
                        </div>

                        @if ($product->tokens->isNotEmpty())
                            <div class="space-y-1 border-t border-slate-100 pt-2">
                                @foreach ($product->tokens as $token)
                                    <div class="flex items-center justify-between text-xs text-slate-600">
                                        <span>{{ $token->name }} <span class="text-slate-400">· {{ $token->created_at?->format('d/m/y H:i') }}</span></span>
                                        <form method="POST" action="{{ route('admin.settings.products.tokens.destroy', [$product, $token->id]) }}">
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
        <h2 class="mb-3 text-sm font-semibold text-slate-900">Katalog Part &amp; Resep Gabungan</h2>

        <form method="POST" action="{{ route('admin.settings.parts.store') }}" class="mb-4 rounded-md border border-slate-200 bg-slate-50 p-3">
            @csrf
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-12">
                <div class="sm:col-span-2">
                    <select name="product_id" class="w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                        @foreach ($products as $prod)
                            <option value="{{ $prod->id }}">{{ $prod->code }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <input type="text" name="code" required placeholder="Kode (15)" class="w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                </div>
                <div class="sm:col-span-3">
                    <input type="text" name="name" required placeholder="Nama part" class="w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                </div>
                <div class="sm:col-span-2">
                    <select name="role" class="w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                        <option value="main">main</option>
                        <option value="component">component</option>
                    </select>
                </div>
                <div class="flex items-center sm:col-span-1">
                    <label class="inline-flex items-center gap-1 text-xs text-slate-700">
                        <input type="checkbox" name="is_composite" value="1" x-model="newIsComposite" class="rounded border-slate-300">
                        Gabung
                    </label>
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" class="w-full cursor-pointer rounded-md bg-slate-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-800">Tambah</button>
                </div>
            </div>

            <div x-show="newIsComposite" x-cloak class="mt-3 flex flex-wrap items-center gap-3 border-t border-slate-200 pt-2.5 text-xs">
                <span class="font-medium text-slate-600">Penyusun:</span>
                @foreach ($componentOptions as $opt)
                    <label class="inline-flex items-center gap-1 text-slate-700">
                        <input type="checkbox" name="component_ids[]" value="{{ $opt->id }}" class="rounded border-slate-300">
                        {{ $opt->product?->code }} Part {{ $opt->code }}
                    </label>
                @endforeach
            </div>
        </form>

        @foreach ($parts as $part)
            <form id="part-form-{{ $part->id }}" method="POST" action="{{ route('admin.settings.parts.update', $part) }}">
                @csrf
                @method('PUT')
            </form>
        @endforeach

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                <thead class="bg-slate-50 font-medium text-slate-600">
                    <tr>
                        <th class="w-20 px-3 py-2.5">Produk</th>
                        <th class="w-20 px-3 py-2.5">Kode</th>
                        <th class="min-w-[160px] px-3 py-2.5">Nama Part</th>
                        <th class="w-28 px-3 py-2.5">Peran</th>
                        <th class="w-20 px-3 py-2.5 text-center">Gabung</th>
                        <th class="min-w-[200px] px-3 py-2.5">Penyusun</th>
                        <th class="w-20 px-3 py-2.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 bg-white">
                    @foreach ($parts as $part)
                        @php
                            $selectedCompIds = $part->componentParts->pluck('id')->all();
                            $formId = 'part-form-' . $part->id;
                        @endphp
                        <tr x-data="{ role: '{{ $part->role }}', isComposite: {{ $part->is_composite ? 'true' : 'false' }} }" class="hover:bg-slate-50">
                            <td class="px-3 py-2 font-semibold text-slate-700">{{ $part->product?->code }}</td>
                            <td class="px-3 py-2">
                                <input type="text" form="{{ $formId }}" name="code" value="{{ $part->code }}" required class="w-full rounded border border-slate-200 px-2 py-1 font-medium">
                            </td>
                            <td class="px-3 py-2">
                                <input type="text" form="{{ $formId }}" name="name" value="{{ $part->name }}" required class="w-full rounded border border-slate-200 px-2 py-1">
                            </td>
                            <td class="px-3 py-2">
                                <select form="{{ $formId }}" name="role" x-model="role" class="w-full rounded border border-slate-200 bg-white px-2 py-1">
                                    <option value="main">main</option>
                                    <option value="component">component</option>
                                </select>
                            </td>
                            <td class="px-3 py-2 text-center">
                                <input type="hidden" form="{{ $formId }}" name="is_composite" value="0">
                                <input type="checkbox" form="{{ $formId }}" name="is_composite" value="1" x-model="isComposite" :disabled="role !== 'main'" class="rounded border-slate-300">
                            </td>
                            <td class="px-3 py-2">
                                <div x-show="role === 'main' && isComposite" x-cloak class="flex flex-wrap gap-2">
                                    @foreach ($componentOptions->where('product_id', $part->product_id)->where('id', '!=', $part->id) as $opt)
                                        <label class="inline-flex cursor-pointer items-center gap-1 text-slate-700">
                                            <input type="checkbox" form="{{ $formId }}" name="component_ids[]" value="{{ $opt->id }}" @checked(in_array($opt->id, $selectedCompIds, true)) class="rounded border-slate-300">
                                            <span>Part {{ $opt->code }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                <span x-show="role !== 'main' || !isComposite" class="text-slate-400">-</span>
                            </td>
                            <td class="px-3 py-2 text-right">
                                <button type="submit" form="{{ $formId }}" class="cursor-pointer rounded border border-slate-300 bg-white px-2.5 py-1 font-medium text-slate-700 hover:bg-slate-100">Simpan</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
