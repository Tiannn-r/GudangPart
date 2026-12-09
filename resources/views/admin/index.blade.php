@extends('layouts.app')

@section('title', 'Admin Dashboard - Gudang Part')

@section('content')
@php
    $partRecipes = $mainParts->mapWithKeys(fn ($p) => [
        $p->id => [
            'is_composite' => (bool) $p->is_composite,
            'components' => $p->componentParts->map(fn ($c) => [
                'id' => $c->id,
                'code' => $c->code,
                'name' => $c->name,
            ])->values()->all(),
        ],
    ])->all();

    $compositeRecipes = $mainParts
        ->filter(fn ($p) => (bool) $p->is_composite)
        ->values()
        ->map(fn ($p) => [
            'id' => $p->id,
            'code' => $p->code,
            'name' => $p->name,
            'components' => $p->componentParts->map(fn ($c) => [
                'id' => $c->id,
                'code' => $c->code,
                'name' => $c->name,
            ])->values()->all(),
        ])->all();

    $pageUnitIds = $units->getCollection()->pluck('id')->values()->all();
@endphp

<div x-data="adminBoard({
    recipes: {{ \Illuminate\Support\Js::from($partRecipes) }},
    pageUnitIds: {{ \Illuminate\Support\Js::from($pageUnitIds) }}
})">
    {{-- Top 3 Operational Summary Cards --}}
    <section class="mb-5 grid grid-cols-1 gap-3 md:grid-cols-3" aria-label="Ringkasan Operasional Admin">
        {{-- Card 1: Belum Ada Maker --}}
        <div class="flex items-center justify-between rounded-lg border border-slate-200 bg-white p-4">
            <div>
                <p class="text-xs font-medium text-slate-500">Belum Ada Maker</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums text-slate-900">{{ number_format($missingMakerCount) }}</p>
            </div>
            <a href="{{ route('admin.maker.export', array_filter(['product_id' => $filters['product_id']])) }}"
               class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-800 hover:bg-slate-50">
                Export Excel
            </a>
        </div>

        {{-- Card 2: Sinkronisasi FA Terakhir --}}
        <div class="flex items-center justify-between rounded-lg border border-slate-200 bg-white p-4">
            <div>
                <p class="text-xs font-medium text-slate-500">Sinkronisasi FA Terakhir</p>
                @if ($lastSyncRun)
                    <p class="mt-1 text-sm font-semibold text-slate-900">
                        {{ $lastSyncRun->finished_at?->timezone('Asia/Jakarta')->format('d/m H:i') ?? '-' }} WIB
                        <span class="ml-1 text-xs font-normal text-slate-500">({{ $lastSyncRun->mode }}, {{ $lastSyncRun->duration_ms }}ms)</span>
                    </p>
                    <p class="text-xs {{ $lastSyncRun->status === 'success' ? 'text-emerald-700' : 'text-red-600' }}">
                        {{ $lastSyncRun->status }}
                    </p>
                @else
                    <p class="mt-1 text-sm text-slate-400">Belum ada riwayat sync</p>
                @endif
            </div>

            <form method="POST" action="{{ route('admin.refresh-fa') }}">
                @csrf
                <input type="hidden" name="product_id" value="{{ $filters['product_id'] }}">
                <button type="submit" class="cursor-pointer rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-800 hover:bg-slate-50">
                    Perbarui Data
                </button>
            </form>
        </div>

        {{-- Card 3: Anomali FA --}}
        <a href="{{ route('admin.anomalies.index') }}"
           class="flex items-center justify-between rounded-lg border p-4 transition-colors {{ $unresolvedAnomalyCount > 0 ? 'border-red-300 bg-red-50 hover:bg-red-100' : 'border-slate-200 bg-white hover:bg-slate-50' }}">
            <div>
                <p class="text-xs font-medium {{ $unresolvedAnomalyCount > 0 ? 'text-red-700' : 'text-slate-500' }}">Anomali FA</p>
                <p class="mt-1 text-2xl font-semibold tabular-nums {{ $unresolvedAnomalyCount > 0 ? 'text-red-800' : 'text-slate-900' }}">
                    {{ number_format($unresolvedAnomalyCount) }}
                </p>
            </div>
            <span class="rounded border px-2.5 py-1 text-xs font-medium {{ $unresolvedAnomalyCount > 0 ? 'border-red-300 bg-white text-red-700' : 'border-slate-200 bg-slate-50 text-slate-600' }}">
                Lihat
            </span>
        </a>
    </section>

    {{-- Header Aksi Admin --}}
    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <h1 class="text-lg font-semibold text-slate-900">Kelola Part &amp; Maker</h1>
        <div class="flex flex-wrap gap-2">
            <button type="button"
                    @click="openModal = 'importMaker'"
                    class="cursor-pointer rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-800 hover:bg-slate-50">
                Import Maker
            </button>
            <button type="button"
                    @click="openModal = 'importPart'"
                    class="cursor-pointer rounded-md border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-800 hover:bg-slate-50">
                Import Part
            </button>
            <button type="button"
                    @click="openModal = 'addPart'"
                    class="cursor-pointer rounded-md bg-slate-900 px-3.5 py-1.5 text-xs font-medium text-white hover:bg-slate-800">
                Tambah Part
            </button>
        </div>
    </div>

    {{-- Filter Admin --}}
    <form method="GET" action="{{ route('admin.index') }}" class="mb-4 rounded-lg border border-slate-200 bg-white p-3">
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-12">
            <div class="lg:col-span-4">
                <input type="text"
                       name="q"
                       value="{{ $filters['q'] }}"
                       placeholder="Cari SN, Set, WO, Maker..."
                       class="w-full rounded-md border border-slate-300 px-3 py-1.5 text-xs">
            </div>
            <div class="lg:col-span-2">
                <select name="product_id" class="w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                    <option value="">Semua Produk</option>
                    @foreach ($products as $prod)
                        <option value="{{ $prod->id }}" @selected((string) $filters['product_id'] === (string) $prod->id)>{{ $prod->code }}</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-2">
                <select name="maker_id" class="w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                    <option value="">Semua Maker</option>
                    <option value="unassigned" @selected($filters['maker_id'] === 'unassigned')>Belum Ada Maker</option>
                    @foreach ($makers as $maker)
                        <option value="{{ $maker->id }}" @selected((string) $filters['maker_id'] === (string) $maker->id)>{{ $maker->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="lg:col-span-2">
                <select name="tahap" class="w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                    <option value="">Semua Tahap</option>
                    @foreach ($stages as $st)
                        <option value="{{ $st->value }}" @selected($filters['tahap'] === $st->value)>{{ $st->value }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex gap-1.5 lg:col-span-2">
                <button type="submit" class="flex-1 cursor-pointer rounded-md bg-slate-800 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-700">
                    Cari
                </button>
                <a href="{{ route('admin.index') }}" class="rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs text-slate-600 hover:bg-slate-50">
                    Reset
                </a>
            </div>
        </div>
    </form>

    {{-- Bar Isi Maker Massal --}}
    <div x-show="selectedIds.length > 0" x-cloak class="mb-3 rounded-lg border border-slate-300 bg-white p-3">
        <form method="POST" action="{{ route('admin.bulk-maker') }}" class="flex flex-wrap items-end gap-3">
            @csrf
            <template x-for="id in selectedIds" :key="id">
                <input type="hidden" name="unit_ids[]" :value="id">
            </template>

            <span class="text-xs font-semibold text-slate-800"><span x-text="selectedIds.length"></span> dipilih</span>

            <div>
                <label class="block text-[11px] text-slate-500">Maker Utama</label>
                <select name="maker_id" class="mt-0.5 rounded border border-slate-300 bg-white px-2.5 py-1 text-xs">
                    <option value="">-- Biarkan --</option>
                    @foreach ($makers as $maker)
                        <option value="{{ $maker->id }}">{{ $maker->name }}</option>
                    @endforeach
                </select>
            </div>

            @foreach ($compositeRecipes as $parent)
                @foreach ($parent['components'] as $subComp)
                    <div>
                        <label class="block text-[11px] text-slate-500">Part {{ $subComp['code'] }} ({{ $parent['code'] }})</label>
                        <select name="component_makers[{{ $subComp['id'] }}]" class="mt-0.5 rounded border border-slate-300 bg-white px-2.5 py-1 text-xs">
                            <option value="">-- Biarkan --</option>
                            @foreach ($makers as $maker)
                                <option value="{{ $maker->id }}">{{ $maker->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endforeach
            @endforeach

            <button type="submit" class="cursor-pointer rounded bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-700">
                Isi Maker
            </button>
            <button type="button" @click="selectedIds = []" class="cursor-pointer rounded border border-slate-300 px-3 py-1.5 text-xs text-slate-600">
                Batal
            </button>
        </form>
    </div>

    {{-- Tabel Unit Admin --}}
    <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                <thead class="bg-slate-50 font-medium text-slate-600">
                    <tr>
                        <th class="w-8 px-3 py-2.5">
                            <input type="checkbox"
                                   @change="toggleAll($event.target.checked)"
                                   :checked="selectedIds.length > 0 && selectedIds.length === pageUnitIds.length"
                                   aria-label="Pilih semua"
                                   class="rounded border-slate-300">
                        </th>
                        <th class="px-3 py-2.5">Produk &amp; Part</th>
                        <th class="px-3 py-2.5">SN</th>
                        <th class="px-3 py-2.5">Maker</th>
                        <th class="px-3 py-2.5">Set</th>
                        <th class="px-3 py-2.5">WO</th>
                        <th class="px-3 py-2.5">Tahap</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 bg-white">
                    @forelse ($units as $unit)
                        @php
                            $setSeq = null;
                            if (!empty($unit->set_code)) {
                                $setSeq = str_contains($unit->set_code, '#')
                                    ? last(explode('#', $unit->set_code))
                                    : $unit->set_code;
                            }
                        @endphp
                        <tr class="cursor-pointer hover:bg-slate-50" @click="openUnitDetail({{ $unit->id }})">
                            <td class="px-3 py-2.5" @click.stop>
                                <input type="checkbox" :value="{{ $unit->id }}" x-model.number="selectedIds" class="rounded border-slate-300">
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 font-medium text-slate-900">
                                {{ $unit->product?->code }} · Part {{ $unit->part?->code }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 font-mono font-medium text-slate-900 underline decoration-slate-300">
                                {{ $unit->sn }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5">
                                @if ($unit->maker)
                                    <span class="font-medium text-slate-800">{{ $unit->maker->name }}</span>
                                @else
                                    <span class="text-slate-400">Belum ada</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 font-mono text-[11px] tabular-nums text-slate-700">
                                {{ $setSeq ?? '-' }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 font-mono text-[11px] text-slate-600">
                                {{ $unit->wo_number ?? '-' }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5">
                                @if ($unit->tahap)
                                    <span class="inline-flex rounded border px-1.5 py-0.5 text-[11px] font-medium {{ $unit->tahap->badgeClasses() }}">
                                        {{ $unit->tahap->value }}
                                    </span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-slate-500">Belum ada data unit.</td>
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

    {{-- Modal: Import Maker (.xlsx / .csv) --}}
    <div x-show="openModal === 'importMaker'" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4">
        <div @click.outside="openModal = null" class="w-full max-w-lg rounded-lg border border-slate-200 bg-white p-5">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-base font-semibold text-slate-900">Import Maker</h2>
                <button type="button" @click="openModal = null" class="cursor-pointer text-slate-400 hover:text-slate-700" aria-label="Tutup">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <form method="POST" action="{{ route('admin.maker.import') }}" enctype="multipart/form-data" class="space-y-3" x-data="{ fileName: '' }">
                @csrf
                <label class="flex cursor-pointer flex-col items-center justify-center gap-1.5 rounded-lg border-2 border-dashed border-slate-300 bg-slate-50 px-4 py-5 text-center transition-colors hover:border-slate-400 hover:bg-slate-100">
                    <svg class="h-6 w-6 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15V3m0 0 4 4m-4-4-4 4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" />
                    </svg>
                    <span class="rounded border border-slate-300 bg-white px-3 py-1 text-xs font-medium text-slate-800">
                        Pilih File (.xlsx / .csv)
                    </span>
                    <span class="text-xs text-slate-500" x-text="fileName || 'Belum ada file dipilih'"></span>
                    <input type="file"
                           name="maker_file"
                           accept=".xlsx,.csv,.txt"
                           required
                           @change="fileName = $event.target.files[0]?.name || ''"
                           class="sr-only">
                </label>
                <label class="inline-flex items-center gap-2 text-xs text-slate-700">
                    <input type="hidden" name="allow_overwrite" value="0">
                    <input type="checkbox" name="allow_overwrite" value="1" class="rounded border-slate-300">
                    Timpa maker yang sudah terisi (default: hanya isi yang kosong)
                </label>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="openModal = null" class="cursor-pointer rounded border border-slate-300 px-3 py-1.5 text-xs">Batal</button>
                    <button type="submit" class="cursor-pointer rounded bg-emerald-600 px-4 py-1.5 text-xs font-medium text-white hover:bg-emerald-700">Import</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal: Import Part (.xlsx / .csv) --}}
    <div x-show="openModal === 'importPart'" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4">
        <div @click.outside="openModal = null" class="w-full max-w-lg rounded-lg border border-slate-200 bg-white p-5">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-base font-semibold text-slate-900">Import Part</h2>
                <button type="button" @click="openModal = null" class="cursor-pointer text-slate-400 hover:text-slate-700" aria-label="Tutup">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="mb-3 flex items-center justify-between rounded border border-slate-200 bg-slate-50 p-3 text-xs">
                <span class="font-medium text-slate-700">Template Standar Excel (.xlsx)</span>
                <a href="{{ route('admin.import.template') }}" class="rounded border border-slate-300 bg-white px-2.5 py-1 font-medium text-slate-800 hover:bg-slate-100">Unduh</a>
            </div>
            <form method="POST" action="{{ route('admin.import.store') }}" enctype="multipart/form-data" class="space-y-3" x-data="{ fileName: '' }">
                @csrf
                <label class="flex cursor-pointer flex-col items-center justify-center gap-1.5 rounded-lg border-2 border-dashed border-slate-300 bg-slate-50 px-4 py-5 text-center transition-colors hover:border-slate-400 hover:bg-slate-100">
                    <svg class="h-6 w-6 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15V3m0 0 4 4m-4-4-4 4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" />
                    </svg>
                    <span class="rounded border border-slate-300 bg-white px-3 py-1 text-xs font-medium text-slate-800">
                        Pilih File (.xlsx / .csv)
                    </span>
                    <span class="text-xs text-slate-500" x-text="fileName || 'Belum ada file dipilih'"></span>
                    <input type="file"
                           name="import_file"
                           accept=".xlsx,.csv,.txt"
                           required
                           @change="fileName = $event.target.files[0]?.name || ''"
                           class="sr-only">
                </label>
                <div class="flex flex-wrap gap-4 text-xs text-slate-700">
                    <label class="inline-flex items-center gap-1.5">
                        <input type="hidden" name="update_existing" value="0">
                        <input type="checkbox" name="update_existing" value="1" checked class="rounded border-slate-300">
                        Perbarui jika SN ada
                    </label>
                    <label class="inline-flex items-center gap-1.5">
                        <input type="hidden" name="auto_create_maker" value="0">
                        <input type="checkbox" name="auto_create_maker" value="1" checked class="rounded border-slate-300">
                        Buat maker baru otomatis
                    </label>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="openModal = null" class="cursor-pointer rounded border border-slate-300 px-3 py-1.5 text-xs">Batal</button>
                    <button type="submit" class="cursor-pointer rounded bg-emerald-600 px-4 py-1.5 text-xs font-medium text-white hover:bg-emerald-700">Import</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal: Tambah Unit Part --}}
    <div x-show="openModal === 'addPart'" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4">
        <div @click.outside="openModal = null" class="w-full max-w-lg rounded-lg border border-slate-200 bg-white p-5">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-base font-semibold text-slate-900">Tambah Part</h2>
                <button type="button" @click="openModal = null" class="cursor-pointer text-slate-400 hover:text-slate-700" aria-label="Tutup">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <form method="POST" action="{{ route('admin.units.store') }}" class="space-y-3">
                @csrf
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Jenis Part</label>
                        <select name="part_id" x-model="newUnitPartId" required class="mt-1 w-full rounded border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                            <option value="">-- Pilih Part --</option>
                            @foreach ($mainParts as $part)
                                <option value="{{ $part->id }}">{{ $part->product?->code }} · Part {{ $part->code }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">SN</label>
                        <input type="text" name="sn" required class="mt-1 w-full rounded border border-slate-300 px-2.5 py-1.5 text-xs">
                    </div>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Maker</label>
                        <select name="maker_id" class="mt-1 w-full rounded border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                            <option value="">-- Belum Ada --</option>
                            @foreach ($makers as $maker)
                                <option value="{{ $maker->id }}">{{ $maker->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">Tahap</label>
                        <select name="tahap" class="mt-1 w-full rounded border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
                            @foreach ($stages as $st)
                                <option value="{{ $st->value }}">{{ $st->value }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-700">WO</label>
                        <input type="text" name="wo_number" class="mt-1 w-full rounded border border-slate-300 px-2.5 py-1.5 text-xs">
                    </div>
                </div>

                <template x-if="selectedComponents.length > 0">
                    <div class="rounded border border-slate-200 bg-slate-50 p-3">
                        <p class="mb-2 text-xs font-semibold text-slate-700">Maker Penyusun</p>
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <template x-for="comp in selectedComponents" :key="comp.id">
                                <div>
                                    <label class="block text-xs text-slate-600" x-text="'Part ' + comp.code"></label>
                                    <select :name="'component_makers[' + comp.id + ']'" class="mt-1 w-full rounded border border-slate-300 bg-white px-2 py-1 text-xs">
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
                    <button type="button" @click="openModal = null" class="cursor-pointer rounded border border-slate-300 px-3 py-1.5 text-xs">Batal</button>
                    <button type="submit" class="cursor-pointer rounded bg-slate-900 px-4 py-1.5 text-xs font-medium text-white hover:bg-slate-800">Simpan</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Card Detail SN (sama seperti di halaman utama: center + backdrop blur) --}}
    <div x-show="unitModalOpen"
         x-cloak
         @click.self="unitModalOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/40 p-4 backdrop-blur-sm">
        <div class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-lg border border-slate-200 bg-white p-5 shadow-xl">
            <div class="mb-4 flex items-start justify-between">
                <div>
                    <p class="text-xs font-medium text-slate-500" x-text="unitDetail ? (unitDetail.unit.product_code + ' · Part ' + unitDetail.unit.part_code) : ''"></p>
                    <h3 class="font-mono text-lg font-semibold text-slate-900" x-text="unitDetail ? unitDetail.unit.sn : 'Memuat...'"></h3>
                </div>
                <button type="button" @click="unitModalOpen = false" class="cursor-pointer text-slate-400 hover:text-slate-700" aria-label="Tutup Kartu">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <div x-show="unitLoading" class="py-6 text-center text-xs text-slate-500">Memuat detail unit...</div>

            <template x-if="!unitLoading && unitDetail">
                <div class="space-y-4">
                    <div class="grid grid-cols-2 gap-3 rounded-md border border-slate-200 bg-slate-50 p-3 text-xs sm:grid-cols-4">
                        <div>
                            <span class="block text-slate-500">Maker</span>
                            <span class="font-semibold text-slate-900" x-text="unitDetail.unit.maker || 'Belum ada'"></span>
                        </div>
                        <div>
                            <span class="block text-slate-500">Set</span>
                            <span class="font-mono font-medium text-slate-900" x-text="unitDetail.unit.set_sequence || '-'"></span>
                        </div>
                        <div>
                            <span class="block text-slate-500">WO</span>
                            <span class="font-mono font-medium text-slate-900" x-text="unitDetail.unit.wo_number || '-'"></span>
                        </div>
                        <div>
                            <span class="block text-slate-500">Tahap</span>
                            <span class="inline-flex rounded border px-1.5 py-0.5 text-[11px] font-medium"
                                  :class="unitDetail.unit.tahap_classes"
                                  x-text="unitDetail.unit.tahap"></span>
                        </div>
                    </div>

                    <template x-if="unitDetail.unit.components && unitDetail.unit.components.length > 0">
                        <div>
                            <h4 class="mb-2 text-xs font-semibold text-slate-700">Penyusun</h4>
                            <div class="flex flex-wrap gap-1.5">
                                <template x-for="comp in unitDetail.unit.components" :key="comp.code">
                                    <span class="inline-flex items-center gap-1 rounded border border-slate-200 bg-slate-50 px-2 py-1 text-xs">
                                        <span class="font-semibold text-slate-800" x-text="'Part ' + comp.code + ':'"></span>
                                        <span class="text-slate-600" x-text="comp.maker || '-'"></span>
                                    </span>
                                </template>
                            </div>
                        </div>
                    </template>

                    <template x-if="unitDetail.paired_units.length > 0">
                        <div>
                            <h4 class="mb-2 text-xs font-semibold text-slate-700">Pasangan Set</h4>
                            <div class="space-y-1.5">
                                <template x-for="p in unitDetail.paired_units" :key="p.id">
                                    <button type="button"
                                            @click="openUnitDetail(p.id)"
                                            class="flex w-full cursor-pointer flex-wrap items-center justify-between gap-2 rounded border border-slate-200 px-3 py-2 text-left text-xs hover:bg-slate-50">
                                        <div>
                                            <span class="font-semibold text-slate-900" x-text="'Part ' + p.part_code"></span>
                                            <span class="ml-1.5 font-mono text-slate-700" x-text="p.sn"></span>
                                            <span class="ml-2 text-slate-500" x-text="'Maker: ' + (p.maker || '-')"></span>
                                        </div>
                                        <span class="rounded border px-1.5 py-0.5 text-[11px] font-medium" :class="p.tahap_classes" x-text="p.tahap"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>

                    <div>
                        <h4 class="mb-2 text-xs font-semibold text-slate-700">Riwayat Tahap</h4>
                        <div class="space-y-1.5 border-l-2 border-slate-200 pl-3 text-xs">
                            <template x-for="log in unitDetail.timeline" :key="log.id">
                                <div class="flex flex-wrap items-center justify-between gap-2 py-1">
                                    <div class="flex items-center gap-1.5">
                                        <span class="rounded border px-1.5 py-0.5 text-[11px] font-medium" :class="log.tahap_classes" x-text="log.tahap"></span>
                                        <span class="font-mono text-[11px] text-slate-500" x-text="log.wo_number || ''"></span>
                                    </div>
                                    <span class="text-slate-400" x-text="log.occurred_at + ' · ' + log.source"></span>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>

<script>
    function adminBoard(config) {
        return {
            recipes: config.recipes || {},
            pageUnitIds: config.pageUnitIds || [],
            selectedIds: [],
            openModal: null,
            newUnitPartId: '',
            unitModalOpen: false,
            unitLoading: false,
            unitDetail: null,

            get selectedComponents() {
                if (!this.newUnitPartId || !this.recipes[this.newUnitPartId]) return [];
                const r = this.recipes[this.newUnitPartId];
                return r.is_composite ? (r.components || []) : [];
            },

            toggleAll(checked) {
                this.selectedIds = checked ? [...this.pageUnitIds] : [];
            },

            async openUnitDetail(unitId) {
                this.unitModalOpen = true;
                this.unitLoading = true;
                this.unitDetail = null;
                try {
                    const res = await fetch(`/part-units/${unitId}`, {
                        headers: { 'Accept': 'application/json' }
                    });
                    if (res.ok) {
                        this.unitDetail = await res.json();
                    }
                } finally {
                    this.unitLoading = false;
                }
            }
        };
    }
</script>
@endsection
