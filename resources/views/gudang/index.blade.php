@extends('layouts.app')

@section('title', ($activeProductLabel ? $activeProductLabel . ' - ' : '') . 'Gudang Part')

@section('content')
@php
    $partRecipes = $mainParts->mapWithKeys(function ($p) {
        return [
            $p->id => [
                'is_composite' => (bool) $p->is_composite,
                'components' => $p->componentParts->map(fn ($c) => [
                    'id' => $c->id,
                    'part_code' => $c->part_code,
                    'name' => $c->name,
                ])->values()->all(),
            ],
        ];
    })->all();

    $compositeRecipes = $mainParts
        ->filter(fn ($p) => (bool) $p->is_composite)
        ->values()
        ->map(fn ($p) => [
            'id' => $p->id,
            'part_code' => $p->part_code,
            'name' => $p->name,
            'components' => $p->componentParts->map(fn ($c) => [
                'id' => $c->id,
                'part_code' => $c->part_code,
                'name' => $c->name,
            ])->values()->all(),
        ])->all();

    $preloadedSets = [];
    if ($tab === 'sets' && $unitsBySet->isNotEmpty()) {
        foreach ($unitsBySet as $code => $setUnits) {
            $preloadedSets[$code] = [
                'set_code' => $code,
                'units' => $setUnits->map(fn ($u) => [
                    'id' => $u->id,
                    'part_code' => $u->part?->part_code,
                    'part_name' => $u->part?->name,
                    'is_composite' => (bool) $u->part?->is_composite,
                    'serial_number' => $u->serial_number,
                    'maker' => $u->maker?->name,
                    'product' => $u->allocatedProduct?->code ?? 'Gudang',
                    'status' => $u->status,
                    'last_event_at' => $u->last_event_at?->format('Y-m-d H:i'),
                    'components' => $u->components->map(fn ($c) => [
                        'part_code' => $c->componentPart?->part_code,
                        'part_name' => $c->componentPart?->name,
                        'maker' => $c->maker?->name,
                    ])->values()->all(),
                ])->values()->all(),
            ];
        }
    }

    $currentUnitIds = ($isAdmin && $units) ? $units->getCollection()->pluck('id')->values()->all() : [];
@endphp

<div x-data="gudangBoard({
    recipes: {{ \Illuminate\Support\Js::from($partRecipes) }},
    compositeRecipes: {{ \Illuminate\Support\Js::from($compositeRecipes) }},
    pageUnitIds: {{ \Illuminate\Support\Js::from($currentUnitIds) }},
    preloadedSets: {{ \Illuminate\Support\Js::from($preloadedSets) }}
})">
    {{-- Header Aksi --}}
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2.5">
            <h1 class="text-xl font-semibold tracking-tight text-slate-900">
                {{ $activeProductLabel ? 'List Part ' . $activeProductLabel : 'Semua Part & Maker' }}
            </h1>
            @if ($isAdmin)
                <span class="rounded border border-indigo-200 bg-indigo-50 px-2 py-0.5 text-xs font-medium text-indigo-700">
                    Admin
                </span>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($isAdmin)
                <button type="button"
                        @click="openModal = 'importExcel'"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 transition-colors duration-150 hover:bg-slate-50">
                    <svg class="h-4 w-4 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15V3m0 0 4 4m-4-4-4 4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" />
                    </svg>
                    Import Excel
                </button>

                <button type="button"
                        @click="openModal = 'csvMaker'"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 transition-colors duration-150 hover:bg-slate-50">
                    <svg class="h-4 w-4 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0 4-4m-4 4-4-4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" />
                    </svg>
                    CSV Maker
                </button>
            @endif

            <a href="{{ route('gudang.export-csv', $filters) }}"
               class="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 transition-colors duration-150 hover:bg-slate-50">
                <svg class="h-4 w-4 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M14 2v6h6M8 13h8M8 17h5" />
                </svg>
                Export
            </a>

            @if ($isAdmin)
                <button type="button"
                        @click="openModal = 'addPart'"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-md bg-slate-900 px-3.5 py-1.5 text-sm font-medium text-white transition-colors duration-150 hover:bg-slate-800">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14" />
                    </svg>
                    Tambah Part
                </button>
            @endif
        </div>
    </div>

    {{-- 4 Angka Ringkasan (File Cache 3 Menit) --}}
    <section class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4" aria-label="Ringkasan part">
        <div class="rounded-lg border border-slate-200 bg-white p-4">
            <p class="text-xs font-medium text-slate-500">Total Part</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ number_format($kpis['total']) }}</p>
        </div>
        <div class="rounded-lg border border-slate-200 bg-white p-4">
            <p class="text-xs font-medium text-slate-500">Tersedia</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-emerald-700">{{ number_format($kpis['tersedia']) }}</p>
        </div>
        <div class="rounded-lg border border-slate-200 bg-white p-4">
            <p class="text-xs font-medium text-slate-500">Good</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ number_format($kpis['good']) }}</p>
        </div>
        <div class="rounded-lg border border-slate-200 bg-white p-4">
            <p class="text-xs font-medium text-slate-500">Hold</p>
            <p class="mt-1 text-2xl font-semibold tabular-nums text-amber-700">{{ number_format($kpis['hold']) }}</p>
        </div>
    </section>

    {{-- 1 Baris Filter --}}
    <form method="GET" action="{{ route($boardRouteName) }}" class="mb-4 rounded-lg border border-slate-200 bg-white p-3">
        <input type="hidden" name="tab" value="{{ $tab }}">
        @if (!empty($filters['product_id']))
            <input type="hidden" name="product_id" value="{{ $filters['product_id'] }}">
        @endif
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-12">
            <div class="lg:col-span-4">
                <input type="text"
                       name="q"
                       value="{{ $filters['q'] ?? '' }}"
                       placeholder="Cari SN / Set Code..."
                       aria-label="Cari SN atau Set Code"
                       class="w-full rounded-md border border-slate-300 px-3 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:border-slate-700 focus:outline-none focus:ring-1 focus:ring-slate-700">
            </div>

            <div class="lg:col-span-2">
                <select name="maker_id"
                        aria-label="Filter Maker"
                        class="w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm text-slate-800 focus:border-slate-700 focus:outline-none focus:ring-1 focus:ring-slate-700">
                    <option value="">Semua Maker</option>
                    <option value="unassigned" @selected(($filters['maker_id'] ?? '') === 'unassigned')>Belum Ada Maker</option>
                    @foreach ($makers as $maker)
                        <option value="{{ $maker->id }}" @selected((string) ($filters['maker_id'] ?? '') === (string) $maker->id)>
                            {{ $maker->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-2">
                <select name="part_id"
                        aria-label="Filter Jenis Part"
                        class="w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm text-slate-800 focus:border-slate-700 focus:outline-none focus:ring-1 focus:ring-slate-700">
                    <option value="">Semua Part</option>
                    @foreach ($mainParts as $part)
                        <option value="{{ $part->id }}" @selected((string) ($filters['part_id'] ?? '') === (string) $part->id)>
                            Part {{ $part->part_code }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="lg:col-span-2">
                <select name="status"
                        aria-label="Filter Status"
                        class="w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm text-slate-800 focus:border-slate-700 focus:outline-none focus:ring-1 focus:ring-slate-700">
                    <option value="">Semua Status</option>
                    @foreach ($statusOptions as $st)
                        <option value="{{ $st }}" @selected(($filters['status'] ?? '') === $st)>{{ $st }}</option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-center gap-1.5 lg:col-span-2">
                <button type="submit"
                        class="flex-1 cursor-pointer rounded-md bg-slate-800 px-3 py-1.5 text-sm font-medium text-white transition-colors duration-150 hover:bg-slate-700">
                    Filter
                </button>
                <a href="{{ route($boardRouteName, array_filter(['tab' => $tab, 'product_id' => $filters['product_id'] ?? null])) }}"
                   class="rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm font-medium text-slate-600 transition-colors duration-150 hover:bg-slate-50">
                    Reset
                </a>
            </div>
        </div>
    </form>

    {{-- Tab Daftar Part / Daftar Set --}}
    <div class="mb-3 flex items-center justify-between border-b border-slate-200">
        <div class="flex gap-1">
            <a href="{{ route($boardRouteName, array_merge($filters, ['tab' => 'parts'])) }}"
               class="-mb-px border-b-2 px-4 py-2 text-sm font-medium transition-colors duration-150 {{ $tab === 'parts' ? 'border-slate-900 text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
                Daftar Part
            </a>
            <a href="{{ route($boardRouteName, array_merge($filters, ['tab' => 'sets'])) }}"
               class="-mb-px border-b-2 px-4 py-2 text-sm font-medium transition-colors duration-150 {{ $tab === 'sets' ? 'border-slate-900 text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
                Daftar Set
            </a>
        </div>
    </div>

    @if ($tab === 'parts')
        @if ($isAdmin)
            {{-- Bar Aksi Isi Maker Massal (Khusus Admin) --}}
            <div x-show="selectedIds.length > 0"
                 x-cloak
                 class="mb-3 rounded-lg border border-slate-300 bg-white p-3">
                <form method="POST" action="{{ route('admin.bulk-maker') }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <template x-for="id in selectedIds" :key="id">
                        <input type="hidden" name="unit_ids[]" :value="id">
                    </template>

                    <div class="text-sm font-medium text-slate-800">
                        <span class="tabular-nums" x-text="selectedIds.length"></span> dipilih
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-slate-500">Maker Utama</label>
                        <select name="maker_id"
                                class="mt-1 rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm text-slate-800">
                            <option value="">-- Biarkan --</option>
                            @foreach ($makers as $maker)
                                <option value="{{ $maker->id }}">{{ $maker->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    @if (!empty($compositeRecipes))
                        @foreach ($compositeRecipes as $compParent)
                            @foreach ($compParent['components'] as $subComp)
                                <div>
                                    <label class="block text-xs font-medium text-slate-500">
                                        Part {{ $subComp['part_code'] }} ({{ $compParent['part_code'] }})
                                    </label>
                                    <select name="component_makers[{{ $subComp['id'] }}]"
                                            class="mt-1 rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm text-slate-800">
                                        <option value="">-- Biarkan --</option>
                                        @foreach ($makers as $maker)
                                            <option value="{{ $maker->id }}">{{ $maker->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endforeach
                        @endforeach
                    @endif

                    <button type="submit"
                            class="cursor-pointer rounded-md bg-emerald-600 px-3.5 py-1.5 text-sm font-medium text-white transition-colors duration-150 hover:bg-emerald-700">
                        Isi Maker
                    </button>
                    <button type="button"
                            @click="selectedIds = []"
                            class="cursor-pointer rounded-md border border-slate-300 px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-50">
                        Batal
                    </button>
                </form>
            </div>
        @endif

        {{-- Tabel Daftar Part --}}
        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-medium text-slate-600">
                        <tr>
                            @if ($isAdmin)
                                <th class="w-10 px-3 py-2.5">
                                    <input type="checkbox"
                                           @change="toggleAll($event.target.checked)"
                                           :checked="selectedIds.length > 0 && selectedIds.length === pageUnitIds.length"
                                           aria-label="Pilih semua di halaman ini"
                                           class="h-4 w-4 rounded border-slate-300 text-slate-900">
                                </th>
                            @endif
                            <th class="w-32 px-3 py-2.5">Part</th>
                            <th class="w-40 px-3 py-2.5">Serial Number</th>
                            <th class="px-3 py-2.5 pr-6">Maker &amp; Penyusun</th>
                            <th class="w-28 py-2.5 pl-6 pr-3">Produk</th>
                            <th class="w-28 px-3 py-2.5">Status</th>
                            <th class="w-36 px-3 py-2.5">Set Code</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($units as $unit)
                            @php
                                $statusBadge = match ($unit->status) {
                                    'Tersedia' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'Done', 'Good' => 'bg-slate-100 text-slate-800 border-slate-200',
                                    'Hold' => 'bg-amber-50 text-amber-700 border-amber-200',
                                    'Scrap', 'Declined' => 'bg-red-50 text-red-700 border-red-200',
                                    default => 'bg-slate-50 text-slate-700 border-slate-200',
                                };
                            @endphp
                            <tr class="hover:bg-slate-50">
                                @if ($isAdmin)
                                    <td class="px-3 py-2.5">
                                        <input type="checkbox"
                                               :value="{{ $unit->id }}"
                                               x-model.number="selectedIds"
                                               aria-label="Pilih {{ $unit->serial_number }}"
                                               class="h-4 w-4 rounded border-slate-300 text-slate-900">
                                    </td>
                                @endif
                                <td class="whitespace-nowrap px-3 py-2.5 font-medium text-slate-900">
                                    Part {{ $unit->part?->part_code }}
                                    <span class="block text-xs font-normal text-slate-500">{{ $unit->part?->name }}</span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs text-slate-800 tabular-nums">
                                    {{ $unit->serial_number }}
                                </td>
                                <td class="px-3 py-2.5 pr-5">
                                    @php
                                        $hasComponents = $unit->part?->is_composite && $unit->components->isNotEmpty();
                                    @endphp
                                    <div class="flex flex-wrap items-center gap-2">
                                        @if ($unit->maker)
                                            <span class="font-medium text-slate-800">{{ $unit->maker->name }}</span>
                                        @else
                                            <span class="text-xs text-slate-400">Belum ada maker</span>
                                        @endif

                                        @if ($hasComponents)
                                            <button type="button"
                                                    @click="toggleUnit({{ $unit->id }})"
                                                    :aria-expanded="!!expandedUnits[{{ $unit->id }}]"
                                                    class="inline-flex cursor-pointer items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 text-xs font-medium text-slate-700 transition-colors hover:bg-slate-100">
                                                <span>{{ $unit->components->count() }} Penyusun</span>
                                                <svg class="h-3 w-3 text-slate-500 transition-transform duration-150"
                                                     :class="expandedUnits[{{ $unit->id }}] ? 'rotate-180' : ''"
                                                     viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                                    <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 0 1 1.06.02L10 11.168l3.71-3.938a.75.75 0 1 1 1.08 1.04l-4.25 4.5a.75.75 0 0 1-1.08 0l-4.25-4.5a.75.75 0 0 1 .02-1.06Z" clip-rule="evenodd" />
                                                </svg>
                                            </button>
                                        @endif
                                    </div>
                                </td>
                                <td class="whitespace-nowrap py-2.5 pl-6 pr-3 text-slate-700">
                                    {{ $unit->allocatedProduct?->code ?? 'Gudang' }}
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5">
                                    <span class="inline-flex rounded border px-2 py-0.5 text-xs font-medium {{ $statusBadge }}">
                                        {{ $unit->status }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs text-slate-700 tabular-nums">
                                    @if ($unit->set_code)
                                        <button type="button"
                                                data-set-code="{{ $unit->set_code }}"
                                                @click="openSetDetail($el.dataset.setCode)"
                                                class="cursor-pointer text-slate-800 underline decoration-slate-300 hover:decoration-slate-700">
                                            {{ $unit->set_code }}
                                        </button>
                                    @else
                                        <span class="text-slate-300">-</span>
                                    @endif
                                </td>
                            </tr>
                            @if ($hasComponents)
                                <tr x-show="!!expandedUnits[{{ $unit->id }}]" x-cloak class="bg-[#F8FAFC]">
                                    @if ($isAdmin)
                                        <td class="border-t border-slate-200"></td>
                                    @endif
                                    <td class="border-t border-slate-200"></td>
                                    <td class="border-t border-slate-200"></td>
                                    <td colspan="4" class="border-t border-slate-200 px-3 py-2.5">
                                        <div class="flex items-start gap-2">
                                            <span class="shrink-0 pt-0.5 text-xs font-medium text-slate-500">Penyusun:</span>
                                            <div class="grid w-fit grid-cols-2 gap-1.5 sm:grid-cols-4">
                                                @foreach ($unit->components as $comp)
                                                    <span class="inline-flex items-center gap-1 whitespace-nowrap rounded border border-slate-200 bg-white px-2 py-0.5 text-xs">
                                                        <span class="font-semibold text-slate-800">Part {{ $comp->componentPart?->part_code }}:</span>
                                                        <span class="text-slate-600">{{ $comp->maker?->name ?? '-' }}</span>
                                                    </span>
                                                @endforeach
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        @empty
                            <tr>
                                <td colspan="{{ $isAdmin ? 7 : 6 }}" class="px-4 py-8 text-center text-sm text-slate-500">
                                    Belum ada data part sesuai filter.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($units->hasPages())
                <div class="border-t border-slate-200 bg-white px-4 py-3">
                    {{ $units->links() }}
                </div>
            @endif
        </div>
    @else
        {{-- Tab Daftar Set --}}
        <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-medium text-slate-600">
                        <tr>
                            <th class="px-3 py-2.5">Set Code</th>
                            <th class="px-3 py-2.5">Komposisi Part</th>
                            <th class="px-3 py-2.5">Maker Terkait</th>
                            <th class="px-3 py-2.5">Produk</th>
                            <th class="px-3 py-2.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 bg-white">
                        @forelse ($sets as $setRow)
                            @php
                                $setUnits = $unitsBySet->get($setRow->set_code, collect());
                                $productCodes = $setUnits->map(fn ($u) => $u->allocatedProduct?->code ?? 'Gudang')->unique()->implode(', ');
                                $allMakerNames = collect();
                                foreach ($setUnits as $u) {
                                    if ($u->maker) {
                                        $allMakerNames->push($u->maker->name);
                                    }
                                    foreach ($u->components as $c) {
                                        if ($c->maker) {
                                            $allMakerNames->push($c->maker->name);
                                        }
                                    }
                                }
                                $uniqueMakers = $allMakerNames->unique()->values();
                            @endphp
                            <tr class="cursor-pointer hover:bg-slate-50"
                                data-set-code="{{ $setRow->set_code }}"
                                @click="openSetDetail($el.dataset.setCode)">
                                <td class="whitespace-nowrap px-3 py-2.5 font-mono text-xs font-medium text-slate-900 tabular-nums">
                                    {{ $setRow->set_code }}
                                </td>
                                <td class="px-3 py-2.5 pr-5">
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($setUnits as $u)
                                            <span class="inline-flex items-center rounded border border-slate-200 bg-slate-50 px-2 py-0.5 text-xs text-slate-700">
                                                P{{ $u->part?->part_code }}: {{ $u->serial_number }} ({{ $u->status }})
                                            </span>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="px-3 py-2.5 text-xs text-slate-700">
                                    {{ $uniqueMakers->isNotEmpty() ? $uniqueMakers->implode(', ') : 'Belum ada maker' }}
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-slate-700">
                                    {{ $productCodes ?: 'Gudang' }}
                                </td>
                                <td class="whitespace-nowrap px-3 py-2.5 text-right">
                                    <button type="button"
                                            data-set-code="{{ $setRow->set_code }}"
                                            @click.stop="openSetDetail($el.dataset.setCode)"
                                            class="cursor-pointer rounded border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100">
                                        Lihat Set
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-8 text-center text-sm text-slate-500">
                                    Belum ada set rakitan sesuai filter.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($sets->hasPages())
                <div class="border-t border-slate-200 bg-white px-4 py-3">
                    {{ $sets->links() }}
                </div>
            @endif
        </div>
    @endif

    @if ($isAdmin)
        {{-- Modal: Tambah Part Baru --}}
        <div x-show="openModal === 'addPart'"
             x-cloak
             class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4">
            <div @click.outside="openModal = null" class="w-full max-w-lg rounded-lg border border-slate-200 bg-white p-5">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-base font-semibold text-slate-900">Tambah Unit Part</h2>
                    <button type="button" @click="openModal = null" class="cursor-pointer text-slate-400 hover:text-slate-700" aria-label="Tutup">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <form method="POST" action="{{ route('admin.units.store') }}" class="space-y-3">
                    @csrf
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Jenis Part</label>
                            <select name="part_id"
                                    x-model="newUnitPartId"
                                    required
                                    class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
                                <option value="">-- Pilih Part --</option>
                                @foreach ($mainParts as $part)
                                    <option value="{{ $part->id }}">Part {{ $part->part_code }} - {{ $part->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-slate-700">Serial Number</label>
                            <input type="text"
                                   name="serial_number"
                                   required
                                   placeholder="SN unit"
                                   class="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-sm">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-medium text-slate-700">Maker Utama</label>
                            <select name="maker_id" class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
                                <option value="">-- Belum Ada Maker --</option>
                                @foreach ($makers as $maker)
                                    <option value="{{ $maker->id }}">{{ $maker->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-slate-700">Alokasi Produk</label>
                            <select name="allocated_product_id" class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
                                <option value="">Gudang</option>
                                @foreach ($products as $product)
                                    <option value="{{ $product->id }}">{{ $product->code }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <template x-if="selectedComponents.length > 0">
                        <div class="rounded-md border border-slate-200 bg-slate-50 p-3">
                            <p class="mb-2 text-xs font-semibold text-slate-700">Maker Komponen Penyusun</p>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                <template x-for="comp in selectedComponents" :key="comp.id">
                                    <div>
                                        <label class="block text-xs text-slate-600" x-text="'Part ' + comp.part_code + ' - ' + comp.name"></label>
                                        <select :name="'component_makers[' + comp.id + ']'"
                                                class="mt-1 w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
                                            <option value="">-- Belum Ada --</option>
                                            @foreach ($makers as $maker)
                                                <option value="{{ $maker->id }}">{{ $maker->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </template>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="openModal = null" class="cursor-pointer rounded-md border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">
                            Batal
                        </button>
                        <button type="submit" class="cursor-pointer rounded-md bg-slate-900 px-4 py-1.5 text-sm font-medium text-white hover:bg-slate-800">
                            Simpan
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Modal: Import Data Part (Excel .xlsx / .csv Terstandar) --}}
        <div x-show="openModal === 'importExcel'"
             x-cloak
             class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4">
            <div @click.outside="openModal = null" class="w-full max-w-xl rounded-lg border border-slate-200 bg-white p-5">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-base font-semibold text-slate-900">Import Part (Excel / CSV)</h2>
                    <button type="button" @click="openModal = null" class="cursor-pointer text-slate-400 hover:text-slate-700" aria-label="Tutup">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="space-y-4">
                    <div class="rounded-md border border-slate-200 bg-slate-50 p-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <p class="text-xs font-semibold text-slate-800">1. Template Standar Excel (.xlsx)</p>
                                <p class="text-xs text-slate-500">Berisi contoh isian &amp; sheet Panduan_Standar.</p>
                            </div>
                            <a href="{{ route('admin.import.template') }}"
                               class="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-800 hover:bg-slate-100">
                                Unduh Template
                            </a>
                        </div>
                        <div class="mt-2.5 flex flex-wrap gap-1 border-t border-slate-200 pt-2 font-mono text-[11px] text-slate-600">
                            <span class="rounded bg-white px-1.5 py-0.5 border border-slate-200">part_code*</span>
                            <span class="rounded bg-white px-1.5 py-0.5 border border-slate-200">serial_number*</span>
                            <span class="rounded bg-white px-1.5 py-0.5 border border-slate-200">maker_name</span>
                            @foreach ($compositeRecipes as $compParent)
                                @foreach ($compParent['components'] as $subComp)
                                    <span class="rounded bg-white px-1.5 py-0.5 border border-slate-200">comp_{{ $subComp['part_code'] }}_maker</span>
                                @endforeach
                            @endforeach
                            <span class="rounded bg-white px-1.5 py-0.5 border border-slate-200">product_code</span>
                            <span class="rounded bg-white px-1.5 py-0.5 border border-slate-200">status</span>
                            <span class="rounded bg-white px-1.5 py-0.5 border border-slate-200">set_code</span>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('admin.import.store') }}" enctype="multipart/form-data" class="space-y-3 rounded-md border border-slate-200 p-3">
                        @csrf
                        <p class="text-xs font-semibold text-slate-800">2. Upload File (.xlsx / .csv)</p>
                        <input type="file"
                               name="import_file"
                               accept=".xlsx,.csv,.txt"
                               required
                               class="block w-full text-sm text-slate-700">

                        <div class="flex flex-wrap gap-4 text-xs text-slate-700">
                            <label class="inline-flex items-center gap-1.5">
                                <input type="hidden" name="update_existing" value="0">
                                <input type="checkbox" name="update_existing" value="1" checked class="rounded border-slate-300">
                                Perbarui jika SN sudah ada
                            </label>
                            <label class="inline-flex items-center gap-1.5">
                                <input type="hidden" name="auto_create_maker" value="0">
                                <input type="checkbox" name="auto_create_maker" value="1" checked class="rounded border-slate-300">
                                Buat maker baru otomatis
                            </label>
                        </div>

                        <div class="flex justify-end gap-2">
                            <button type="button" @click="openModal = null" class="cursor-pointer rounded-md border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">
                                Batal
                            </button>
                            <button type="submit" class="cursor-pointer rounded-md bg-emerald-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-emerald-700">
                                Import
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Modal: CSV Isi Maker --}}
        <div x-show="openModal === 'csvMaker'"
             x-cloak
             class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4">
            <div @click.outside="openModal = null" class="w-full max-w-lg rounded-lg border border-slate-200 bg-white p-5">
                <div class="mb-4 flex items-center justify-between">
                    <h2 class="text-base font-semibold text-slate-900">CSV Isi Maker</h2>
                    <button type="button" @click="openModal = null" class="cursor-pointer text-slate-400 hover:text-slate-700" aria-label="Tutup">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="space-y-4">
                    <form method="GET" action="{{ route('admin.maker-csv.download') }}" class="rounded-md border border-slate-200 bg-slate-50 p-3">
                        <p class="mb-2 text-xs font-semibold text-slate-700">1. Unduh Unit Belum Ada Maker</p>
                        <div class="flex items-center gap-2">
                            <select name="part_code" class="flex-1 rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-sm">
                                <option value="">Semua Part</option>
                                @foreach ($mainParts as $part)
                                    <option value="{{ $part->part_code }}">Part {{ $part->part_code }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="cursor-pointer rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-800 hover:bg-slate-100">
                                Unduh CSV
                            </button>
                        </div>
                    </form>

                    <form method="POST" action="{{ route('admin.maker-csv.upload') }}" enctype="multipart/form-data" class="space-y-3 rounded-md border border-slate-200 p-3">
                        @csrf
                        <p class="text-xs font-semibold text-slate-700">2. Upload CSV Maker</p>
                        <input type="file" name="csv_file" accept=".csv,.txt" required class="block w-full text-sm text-slate-700">

                        <div class="flex flex-wrap gap-4 text-xs text-slate-700">
                            <label class="inline-flex items-center gap-1.5">
                                <input type="hidden" name="only_empty_maker" value="0">
                                <input type="checkbox" name="only_empty_maker" value="1" checked class="rounded border-slate-300">
                                Hanya isi yang kosong
                            </label>
                            <label class="inline-flex items-center gap-1.5">
                                <input type="hidden" name="auto_create_maker" value="0">
                                <input type="checkbox" name="auto_create_maker" value="1" class="rounded border-slate-300">
                                Buat maker baru otomatis
                            </label>
                        </div>

                        <div class="flex justify-end gap-2">
                            <button type="button" @click="openModal = null" class="cursor-pointer rounded-md border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50">
                                Batal
                            </button>
                            <button type="submit" class="cursor-pointer rounded-md bg-emerald-600 px-4 py-1.5 text-sm font-medium text-white hover:bg-emerald-700">
                                Import
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal: Detail 1 Set Rakitan --}}
    <div x-show="openModal === 'setDetail'"
         x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4">
        <div @click.outside="openModal = null" class="w-full max-w-2xl rounded-lg border border-slate-200 bg-white p-5">
            <div class="mb-4 flex items-center justify-between">
                <div>
                    <p class="text-xs font-medium text-slate-500">Detail Set</p>
                    <h2 class="font-mono text-base font-semibold text-slate-900" x-text="activeSet.set_code"></h2>
                </div>
                <button type="button" @click="openModal = null" class="cursor-pointer text-slate-400 hover:text-slate-700" aria-label="Tutup">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <div x-show="setLoading" class="py-6 text-center text-sm text-slate-500">Memuat data set...</div>

            <div x-show="!setLoading" class="space-y-2.5">
                <template x-for="unit in activeSet.units" :key="unit.id">
                    <div class="rounded-md border border-slate-200 p-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="text-sm font-semibold text-slate-900" x-text="'Part ' + unit.part_code + ' · ' + unit.part_name"></span>
                                <span class="ml-2 font-mono text-xs text-slate-600" x-text="unit.serial_number"></span>
                            </div>
                            <span class="rounded border border-slate-200 bg-slate-50 px-2 py-0.5 text-xs font-medium text-slate-700" x-text="unit.status"></span>
                        </div>
                        <div class="mt-1.5 text-xs text-slate-600">
                            Maker: <span class="font-medium text-slate-800" x-text="unit.maker || 'Belum ada maker'"></span>
                            <span class="mx-2 text-slate-300">|</span>
                            Produk: <span class="font-medium text-slate-800" x-text="unit.product"></span>
                        </div>
                        <template x-if="unit.components && unit.components.length > 0">
                            <div class="mt-2 flex flex-wrap gap-1.5 border-t border-slate-100 pt-2">
                                <template x-for="comp in unit.components" :key="comp.part_code">
                                    <span class="rounded border border-slate-200 bg-slate-50 px-2 py-0.5 text-xs text-slate-700"
                                          x-text="'Part ' + comp.part_code + ': ' + (comp.maker || 'Belum ada maker')"></span>
                                </template>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>

<script>
    function gudangBoard(config) {
        return {
            recipes: config.recipes || {},
            compositeRecipes: config.compositeRecipes || [],
            pageUnitIds: config.pageUnitIds || [],
            preloadedSets: config.preloadedSets || {},
            selectedIds: [],
            expandedUnits: {},
            openModal: null,
            newUnitPartId: '',
            setLoading: false,
            activeSet: { set_code: '', units: [] },

            toggleUnit(unitId) {
                this.expandedUnits[unitId] = !this.expandedUnits[unitId];
            },

            get selectedComponents() {
                if (!this.newUnitPartId || !this.recipes[this.newUnitPartId]) {
                    return [];
                }
                const r = this.recipes[this.newUnitPartId];
                return r.is_composite ? (r.components || []) : [];
            },

            toggleAll(checked) {
                this.selectedIds = checked ? [...this.pageUnitIds] : [];
            },

            async openSetDetail(setCode) {
                this.openModal = 'setDetail';
                if (this.preloadedSets[setCode]) {
                    this.activeSet = this.preloadedSets[setCode];
                    this.setLoading = false;
                    return;
                }
                this.setLoading = true;
                this.activeSet = { set_code: setCode, units: [] };
                try {
                    const res = await fetch('/sets/' + encodeURIComponent(setCode), {
                        headers: { 'Accept': 'application/json' }
                    });
                    if (res.ok) {
                        this.activeSet = await res.json();
                    }
                } finally {
                    this.setLoading = false;
                }
            }
        };
    }
</script>
@endsection
