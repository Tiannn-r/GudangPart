@extends('layouts.app')

@section('title', 'Pengaturan - Gudang Part')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-page-title text-ink-primary">Pengaturan Master</h1>
        <x-button variant="secondary" size="sm" :href="route('admin.index')">
            Kembali
        </x-button>
    </div>

    @if (session('new_token_plain'))
        <x-alert variant="success">
            <p class="text-label font-semibold">
                Token API baru untuk {{ session('new_token_product') }}:
            </p>
            <code class="mt-2 block select-all rounded-control border border-success-200 bg-surface-card px-3.5 py-2.5 font-mono text-caption text-ink-primary">
                {{ session('new_token_plain') }}
            </code>
        </x-alert>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        {{-- 1. Daftar Maker --}}
        <x-card>
            <x-section-header title="Daftar Maker" tone="brand" class="mb-4">
                <x-slot:icon>
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.118a7.5 7.5 0 0 1 15 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.5-1.632Z" />
                    </svg>
                </x-slot:icon>
            </x-section-header>

            <form method="POST" action="{{ route('admin.settings.makers.store') }}" class="mb-4 flex flex-wrap gap-2">
                @csrf
                <div class="min-w-40 flex-1">
                    <x-input size="sm" type="text" name="name" required placeholder="Nama maker (Abdul)" />
                </div>
                <div class="w-32">
                    <x-input size="sm" type="text" name="notes" placeholder="Bagian" />
                </div>
                <x-button type="submit" variant="primary" size="sm">Tambah</x-button>
            </form>

            <div class="divide-y divide-border-hairline border-t border-border-hairline">
                @forelse ($makers as $maker)
                    <div class="flex flex-wrap items-center justify-between gap-2 py-2.5">
                        <form method="POST" action="{{ route('admin.settings.makers.update', $maker) }}" class="flex flex-1 flex-wrap items-center gap-2">
                            @csrf
                            @method('PUT')
                            <div class="w-36">
                                <x-input size="sm" type="text" name="name" :value="$maker->name" required />
                            </div>
                            <div class="min-w-28 flex-1">
                                <x-input size="sm" type="text" name="notes" :value="$maker->notes" placeholder="Bagian" />
                            </div>
                            <span class="px-1 text-caption font-medium tabular-nums text-ink-muted">{{ $maker->part_units_count }}</span>
                            <x-button type="submit" variant="secondary" size="sm">Simpan</x-button>
                        </form>
                        <form method="POST" action="{{ route('admin.settings.makers.destroy', $maker) }}">
                            @csrf
                            @method('DELETE')
                            <x-button type="submit" variant="danger" size="sm">Hapus</x-button>
                        </form>
                    </div>
                @empty
                    <p class="py-4 text-body text-ink-secondary">Belum ada maker.</p>
                @endforelse
            </div>
        </x-card>

        {{-- 2. Produk & Token API --}}
        <x-card>
            <x-section-header title="Produk & Token API" tone="info" class="mb-4">
                <x-slot:icon>
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 0 1 3 3m3 0a6 6 0 0 1-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1 1 21.75 8.25Z" />
                    </svg>
                </x-slot:icon>
            </x-section-header>

            <form method="POST" action="{{ route('admin.settings.products.store') }}" class="mb-4 grid grid-cols-1 gap-2 sm:grid-cols-12">
                @csrf
                <div class="sm:col-span-2">
                    <x-input size="sm" type="text" name="code" required placeholder="Kode" class="uppercase" />
                </div>
                <div class="sm:col-span-4">
                    <x-input size="sm" type="text" name="name" required placeholder="Nama produk" />
                </div>
                <div class="sm:col-span-3">
                    <x-select size="sm" name="sync_mode">
                        @foreach ($syncModes as $mode)
                            <option value="{{ $mode->value }}">{{ $mode->value }}</option>
                        @endforeach
                    </x-select>
                </div>
                <div class="sm:col-span-2">
                    <x-input size="sm" type="text" name="fa_connection" placeholder="fa_conn" />
                </div>
                <div class="sm:col-span-1">
                    <x-button type="submit" variant="primary" size="sm" class="w-full" aria-label="Tambah Produk">+</x-button>
                </div>
            </form>

            <div class="space-y-3 border-t border-border-hairline pt-4">
                @foreach ($products as $product)
                    <form id="product-update-{{ $product->id }}" method="POST" action="{{ route('admin.settings.products.update', $product) }}">
                        @csrf
                        @method('PUT')
                    </form>
                    <form id="product-delete-{{ $product->id }}" method="POST" action="{{ route('admin.settings.products.destroy', $product) }}">
                        @csrf
                        @method('DELETE')
                    </form>

                    <div class="space-y-3 rounded-control border border-border-hairline bg-surface-page p-3.5">
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-12">
                            <div class="sm:col-span-2">
                                <x-input size="sm" type="text" form="product-update-{{ $product->id }}" name="code" :value="$product->code" required class="uppercase font-semibold" aria-label="Kode {{ $product->code }}" />
                            </div>
                            <div class="sm:col-span-5">
                                <x-input size="sm" type="text" form="product-update-{{ $product->id }}" name="name" :value="$product->name" required aria-label="Nama {{ $product->code }}" />
                            </div>
                            <div class="sm:col-span-3">
                                <x-select size="sm" form="product-update-{{ $product->id }}" name="sync_mode" aria-label="Mode Sync {{ $product->code }}">
                                    @foreach ($syncModes as $mode)
                                        <option value="{{ $mode->value }}" @selected($product->sync_mode === $mode)>{{ $mode->value }}</option>
                                    @endforeach
                                </x-select>
                            </div>
                            <div class="sm:col-span-2">
                                <x-input size="sm" type="text" form="product-update-{{ $product->id }}" name="fa_connection" :value="$product->fa_connection" placeholder="fa_conn" aria-label="Koneksi FA {{ $product->code }}" />
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-caption text-ink-secondary">
                                Unit: <strong class="font-semibold tabular-nums text-ink-primary">{{ number_format($product->part_units_count) }}</strong>
                            </span>
                            <div class="inline-flex items-center gap-2">
                                <x-button type="submit" variant="secondary" size="sm" form="product-update-{{ $product->id }}">Simpan</x-button>
                                <x-button type="submit" variant="danger" size="sm" form="product-delete-{{ $product->id }}">Hapus</x-button>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-end gap-2 border-t border-border-hairline pt-2.5">
                            <form method="POST" action="{{ route('admin.settings.products.tokens.store', $product) }}" class="flex items-center gap-2">
                                @csrf
                                <div class="w-36">
                                    <x-input size="sm" type="text" name="token_name" placeholder="Nama token" />
                                </div>
                                <x-button type="submit" variant="primary" size="sm">Buat Token</x-button>
                            </form>
                        </div>

                        @if ($product->tokens->isNotEmpty())
                            <div class="space-y-1.5 border-t border-border-hairline pt-2.5">
                                @foreach ($product->tokens as $token)
                                    <div class="flex items-center justify-between text-caption text-ink-secondary">
                                        <span>{{ $token->name }} <span class="text-ink-muted">· {{ $token->created_at?->format('d/m/y H:i') }}</span></span>
                                        <form method="POST" action="{{ route('admin.settings.products.tokens.destroy', [$product, $token->id]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="cursor-pointer rounded px-1.5 py-0.5 font-medium text-danger-700 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30">Cabut</button>
                                        </form>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-card>
    </div>

    {{-- 3. Katalog Part & Resep Gabungan --}}
    <x-card x-data="{ newIsComposite: false, newProductId: '{{ $products->first()?->id ?? '' }}' }">
        <x-section-header title="Katalog Part & Resep Gabungan" tone="success" class="mb-4">
            <x-slot:icon>
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6.429 9.75 2.25 12l4.179 2.25m0-4.5 5.571 3 5.571-3m-11.142 0L2.25 7.5 12 2.25l9.75 5.25-4.179 2.25m0 0L21.75 12l-4.179 2.25m0 0 4.179 2.25L12 21.75 2.25 16.5l4.179-2.25m11.142 0-5.571 3-5.571-3" />
                </svg>
            </x-slot:icon>
        </x-section-header>

        <form method="POST" action="{{ route('admin.settings.parts.store') }}" class="mb-5 rounded-control border border-border-hairline bg-surface-page p-4">
            @csrf
            <div class="grid grid-cols-1 items-center gap-2.5 sm:grid-cols-12">
                <div class="sm:col-span-2">
                    <x-select size="sm" name="product_id" x-model="newProductId">
                        @foreach ($products as $prod)
                            <option value="{{ $prod->id }}">{{ $prod->code }}</option>
                        @endforeach
                    </x-select>
                </div>
                <div class="sm:col-span-2">
                    <x-input size="sm" type="text" name="code" required placeholder="Kode (15)" />
                </div>
                <div class="sm:col-span-3">
                    <x-input size="sm" type="text" name="name" required placeholder="Nama part" />
                </div>
                <div class="sm:col-span-2">
                    <x-select size="sm" name="role">
                        <option value="main">main</option>
                        <option value="component">component</option>
                    </x-select>
                </div>
                <div class="flex items-center sm:col-span-1">
                    <label class="inline-flex cursor-pointer items-center gap-1.5 text-caption font-medium text-ink-primary">
                        <input type="checkbox" name="is_composite" value="1" x-model="newIsComposite" class="h-4 w-4 rounded border-border-strong text-brand-600 focus:ring-brand-600/30">
                        <span>Gabung</span>
                    </label>
                </div>
                <div class="sm:col-span-2">
                    <x-button type="submit" variant="primary" size="sm" class="w-full">Tambah</x-button>
                </div>
            </div>

            <div x-show="newIsComposite" x-cloak class="mt-3 flex flex-wrap items-center gap-3 border-t border-border-hairline pt-3 text-caption">
                <span class="font-medium text-ink-secondary">Penyusun:</span>
                @foreach ($componentOptions as $opt)
                    <label x-show="String(newProductId) === '{{ $opt->product_id }}'"
                           x-cloak
                           class="inline-flex cursor-pointer items-center gap-1.5 text-ink-primary">
                        <input type="checkbox"
                               name="component_ids[]"
                               value="{{ $opt->id }}"
                               :disabled="String(newProductId) !== '{{ $opt->product_id }}'"
                               class="h-4 w-4 rounded border-border-strong text-brand-600 focus:ring-brand-600/30">
                        <span>Part {{ $opt->code }}</span>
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

        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Produk</th>
                    <th class="px-4 py-3">Kode</th>
                    <th class="px-4 py-3">Nama Part</th>
                    <th class="px-4 py-3">Peran</th>
                    <th class="px-4 py-3 text-center">Gabung</th>
                    <th class="px-4 py-3">Penyusun</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </x-slot:head>

            @foreach ($parts as $part)
                @php
                    $selectedCompIds = $part->componentParts->pluck('id')->all();
                    $formId = 'part-form-' . $part->id;
                @endphp
                <tr x-data="{ role: '{{ $part->role }}', isComposite: {{ $part->is_composite ? 'true' : 'false' }} }" class="transition-colors hover:bg-surface-page">
                    <td class="whitespace-nowrap px-4 py-3 text-label font-semibold text-ink-primary">{{ $part->product?->code }}</td>
                    <td class="w-24 px-4 py-3">
                        <x-input size="sm" type="text" form="{{ $formId }}" name="code" :value="$part->code" required class="font-medium" />
                    </td>
                    <td class="px-4 py-3">
                        <x-input size="sm" type="text" form="{{ $formId }}" name="name" :value="$part->name" required />
                    </td>
                    <td class="w-36 px-4 py-3">
                        <x-select size="sm" form="{{ $formId }}" name="role" x-model="role">
                            <option value="main">main</option>
                            <option value="component">component</option>
                        </x-select>
                    </td>
                    <td class="px-4 py-3 text-center">
                        <input type="hidden" form="{{ $formId }}" name="is_composite" value="0">
                        <input type="checkbox" form="{{ $formId }}" name="is_composite" value="1" x-model="isComposite" :disabled="role !== 'main'" class="h-4 w-4 rounded border-border-strong text-brand-600 focus:ring-brand-600/30">
                    </td>
                    <td class="px-4 py-3">
                        <div x-show="role === 'main' && isComposite" x-cloak class="flex flex-wrap gap-2.5">
                            @foreach ($componentOptions->where('product_id', $part->product_id)->where('id', '!=', $part->id) as $opt)
                                <label class="inline-flex cursor-pointer items-center gap-1.5 text-caption text-ink-primary">
                                    <input type="checkbox" form="{{ $formId }}" name="component_ids[]" value="{{ $opt->id }}" @checked(in_array($opt->id, $selectedCompIds, true)) class="h-4 w-4 rounded border-border-strong text-brand-600 focus:ring-brand-600/30">
                                    <span>Part {{ $opt->code }}</span>
                                </label>
                            @endforeach
                        </div>
                        <span x-show="role !== 'main' || !isComposite" class="text-caption text-ink-muted">-</span>
                    </td>
                    <td class="whitespace-nowrap px-4 py-3 text-right">
                        <x-button type="submit" variant="secondary" size="sm" form="{{ $formId }}">Simpan</x-button>
                    </td>
                </tr>
            @endforeach
        </x-table>
    </x-card>
</div>
@endsection
