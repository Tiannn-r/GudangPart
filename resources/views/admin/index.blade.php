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
})"
     @keydown.escape.window="openModal = null; unitModalOpen = false">
    {{-- Top 3 Operational Summary Cards --}}
    <section class="mb-6 grid grid-cols-1 gap-4 md:grid-cols-3" aria-label="Ringkasan Operasional Admin">
        {{-- Card 1: Belum Ada Maker --}}
        <x-card hover class="flex items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <span class="grid h-10 w-10 shrink-0 place-content-center rounded-control bg-warning-50 text-warning-700" aria-hidden="true">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.118a7.5 7.5 0 0 1 15 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.5-1.632Z" />
                    </svg>
                </span>
                <div>
                    <p class="text-caption font-medium text-ink-secondary">Belum Ada Maker</p>
                    <p class="mt-0.5 text-section-title font-bold tabular-nums text-ink-primary">{{ number_format($missingMakerCount) }}</p>
                </div>
            </div>
            <x-button variant="secondary" size="sm" :href="route('admin.maker.export', array_filter(['product_id' => $filters['product_id']]))">
                Export Excel
            </x-button>
        </x-card>

        {{-- Card 2: Sinkronisasi FA Terakhir --}}
        <x-card hover class="flex items-center justify-between gap-4">
            <div class="min-w-0">
                <p class="text-caption font-medium text-ink-secondary">Sinkronisasi FA Terakhir</p>
                @if ($lastSyncRun)
                    <p class="mt-1 text-label font-semibold text-ink-primary">
                        {{ $lastSyncRun->finished_at?->timezone('Asia/Jakarta')->format('d/m H:i') ?? '-' }} WIB
                        <span class="ml-1 text-caption font-normal text-ink-secondary">({{ $lastSyncRun->mode }}, {{ $lastSyncRun->duration_ms }}ms)</span>
                    </p>
                    <x-badge kind="status" :value="$lastSyncRun->status === 'success' ? 'success' : 'danger'" class="mt-1.5">
                        {{ $lastSyncRun->status }}
                    </x-badge>
                @else
                    <p class="mt-1 text-caption text-ink-muted">Belum ada riwayat sync</p>
                @endif
            </div>

            <form method="POST" action="{{ route('admin.refresh-fa') }}" class="shrink-0">
                @csrf
                <input type="hidden" name="product_id" value="{{ $filters['product_id'] }}">
                <x-button type="submit" variant="secondary" size="sm">
                    Perbarui Data
                </x-button>
            </form>
        </x-card>

        {{-- Card 3: Anomali FA --}}
        <a href="{{ route('admin.anomalies.index') }}"
           class="flex items-center justify-between gap-4 rounded-card border p-5 shadow-soft card-lift focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30 sm:p-6 {{ $unresolvedAnomalyCount > 0 ? 'border-danger-200 bg-danger-50' : 'border-border-hairline bg-surface-card' }}">
            <div class="flex items-center gap-3">
                <span class="grid h-10 w-10 shrink-0 place-content-center rounded-control {{ $unresolvedAnomalyCount > 0 ? 'bg-surface-card text-danger-600' : 'bg-surface-muted text-ink-secondary' }}" aria-hidden="true">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0 3.75h.008v.008H12v-.008ZM10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z" />
                    </svg>
                </span>
                <div>
                    <p class="text-caption font-medium {{ $unresolvedAnomalyCount > 0 ? 'text-danger-700' : 'text-ink-secondary' }}">Anomali FA</p>
                    <p class="mt-0.5 text-section-title font-bold tabular-nums {{ $unresolvedAnomalyCount > 0 ? 'text-danger-700' : 'text-ink-primary' }}">
                        {{ number_format($unresolvedAnomalyCount) }}
                    </p>
                </div>
            </div>
            <span class="inline-flex h-10 items-center rounded-pill border px-4 text-label {{ $unresolvedAnomalyCount > 0 ? 'border-danger-200 bg-surface-card text-danger-700' : 'border-border-hairline bg-surface-page text-ink-secondary' }}">
                Lihat
            </span>
        </a>
    </section>

    {{-- Header Aksi Admin --}}
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-page-title text-ink-primary">Kelola Part &amp; Maker</h1>
        <div class="flex flex-wrap gap-2">
            <x-button type="button" variant="secondary" size="sm" @click="openModal = 'importMaker'">
                Import Maker
            </x-button>
            <x-button type="button" variant="secondary" size="sm" @click="openModal = 'importPart'">
                Import Part
            </x-button>
            <x-button type="button" variant="primary" size="sm" @click="openModal = 'addPart'">
                Tambah Part
            </x-button>
        </div>
    </div>

    {{-- Filter Admin --}}
    <x-card class="mb-5">
        <form method="GET" action="{{ route('admin.index') }}" class="flex flex-wrap items-center gap-2.5">
            <div class="min-w-48 flex-1">
                <x-search-input size="sm"
                                name="q"
                                :value="$filters['q']"
                                placeholder="Cari SN, Set, WO, Maker..." />
            </div>
            <div class="w-full sm:w-32">
                <x-select size="sm" name="product_id" aria-label="Filter Produk">
                    <option value="">Produk</option>
                    @foreach ($products as $prod)
                        <option value="{{ $prod->id }}" @selected((string) $filters['product_id'] === (string) $prod->id)>{{ $prod->code }}</option>
                    @endforeach
                </x-select>
            </div>
            <div class="w-full sm:w-32">
                <x-select size="sm" name="maker_id" aria-label="Filter Maker">
                    <option value="">Maker</option>
                    <option value="unassigned" @selected($filters['maker_id'] === 'unassigned')>Belum Ada Maker</option>
                    @foreach ($makers as $maker)
                        <option value="{{ $maker->id }}" @selected((string) $filters['maker_id'] === (string) $maker->id)>{{ $maker->name }}</option>
                    @endforeach
                </x-select>
            </div>
            <div class="w-full sm:w-32">
                <x-select size="sm" name="tahap" aria-label="Filter Tahap">
                    <option value="">Tahap</option>
                    @foreach ($stages as $st)
                        <option value="{{ $st->value }}" @selected($filters['tahap'] === $st->value)>{{ $st->value }}</option>
                    @endforeach
                </x-select>
            </div>
            <div class="w-full sm:w-32">
                <x-select size="sm" name="penanda" aria-label="Filter Kondisi">
                    <option value="">Kondisi</option>
                    <option value="Good" @selected(($filters['penanda'] ?? '') === 'Good')>Good</option>
                    <option value="Hold" @selected(($filters['penanda'] ?? '') === 'Hold')>Hold</option>
                    <option value="Declined" @selected(($filters['penanda'] ?? '') === 'Declined')>Declined</option>
                    <option value="Scrap" @selected(($filters['penanda'] ?? '') === 'Scrap')>Scrap</option>
                </x-select>
            </div>
            <div class="flex items-center gap-2">
                <x-button type="submit" variant="primary" size="sm">
                    Cari
                </x-button>
                <x-button variant="secondary" size="sm" :href="route('admin.index')">
                    Reset
                </x-button>
            </div>
        </form>
    </x-card>

    {{-- Bar Isi Maker Massal --}}
    <div x-show="selectedIds.length > 0" x-cloak class="mb-4">
        <x-card class="border-brand-200 bg-brand-50/40">
            <form method="POST" action="{{ route('admin.bulk-maker') }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <template x-for="id in selectedIds" :key="id">
                    <input type="hidden" name="unit_ids[]" :value="id">
                </template>

                <span class="inline-flex h-10 items-center rounded-pill bg-brand-50 px-3 text-label font-semibold text-brand-700">
                    <span x-text="selectedIds.length"></span>&nbsp;dipilih
                </span>

                <div>
                    <label class="mb-1 block text-caption font-medium text-ink-secondary">Maker Utama</label>
                    <x-select size="sm" name="maker_id">
                        <option value="">-- Biarkan --</option>
                        @foreach ($makers as $maker)
                            <option value="{{ $maker->id }}">{{ $maker->name }}</option>
                        @endforeach
                    </x-select>
                </div>

                @foreach ($compositeRecipes as $parent)
                    @foreach ($parent['components'] as $subComp)
                        <div>
                            <label class="mb-1 block text-caption font-medium text-ink-secondary">Part {{ $subComp['code'] }} ({{ $parent['code'] }})</label>
                            <x-select size="sm" name="component_makers[{{ $subComp['id'] }}]">
                                <option value="">-- Biarkan --</option>
                                @foreach ($makers as $maker)
                                    <option value="{{ $maker->id }}">{{ $maker->name }}</option>
                                @endforeach
                            </x-select>
                        </div>
                    @endforeach
                @endforeach

                <x-button type="submit" variant="primary" size="sm">
                    Isi Maker
                </x-button>
                <x-button type="button" variant="secondary" size="sm" @click="selectedIds = []">
                    Batal
                </x-button>
            </form>
        </x-card>
    </div>

    {{-- Tabel Unit Admin --}}
    <x-table>
        <x-slot:head>
            <tr>
                <th class="w-10 px-4 py-3">
                    <input type="checkbox"
                           @change="toggleAll($event.target.checked)"
                           :checked="selectedIds.length > 0 && selectedIds.length === pageUnitIds.length"
                           aria-label="Pilih semua"
                           class="h-4 w-4 rounded border-border-strong text-brand-600 focus:ring-brand-600/30">
                </th>
                <th class="px-4 py-3">Produk &amp; Part</th>
                <th class="px-4 py-3">SN</th>
                <th class="px-4 py-3">Maker</th>
                <th class="px-4 py-3">Set</th>
                <th class="px-4 py-3">WO</th>
                <th class="px-4 py-3">Tahap</th>
                <th class="px-4 py-3">Kondisi</th>
            </tr>
        </x-slot:head>

        @forelse ($units as $unit)
            @php
                $setSeq = null;
                if (!empty($unit->set_code)) {
                    $setSeq = str_contains($unit->set_code, '#')
                        ? last(explode('#', $unit->set_code))
                        : $unit->set_code;
                }
            @endphp
            <tr class="cursor-pointer transition-colors hover:bg-surface-page" @click="openUnitDetail({{ $unit->id }})">
                <td class="px-4 py-3.5" @click.stop>
                    <input type="checkbox"
                           :value="{{ $unit->id }}"
                           x-model.number="selectedIds"
                           class="h-4 w-4 rounded border-border-strong text-brand-600 focus:ring-brand-600/30">
                </td>
                <td class="whitespace-nowrap px-4 py-3.5 text-label font-semibold text-ink-primary">
                    {{ $unit->product?->code }} · Part {{ $unit->part?->code }}
                </td>
                <td class="whitespace-nowrap px-4 py-3.5 font-mono text-label font-semibold text-ink-primary underline decoration-border-strong underline-offset-2">
                    {{ $unit->sn }}
                </td>
                <td class="whitespace-nowrap px-4 py-3.5 text-label">
                    @if ($unit->maker)
                        <span class="font-medium text-ink-primary">{{ $unit->maker->name }}</span>
                    @else
                        <span class="text-ink-muted">Belum ada</span>
                    @endif
                </td>
                <td class="whitespace-nowrap px-4 py-3.5 font-mono text-label tabular-nums text-ink-secondary">
                    {{ $setSeq ?? '-' }}
                </td>
                <td class="whitespace-nowrap px-4 py-3.5 font-mono text-label text-ink-secondary">
                    {{ $unit->wo_number ?? '-' }}
                </td>
                <td class="whitespace-nowrap px-4 py-3.5">
                    @if ($unit->tahap)
                        <span class="inline-flex items-center rounded-pill border px-2.5 py-0.5 text-caption font-medium {{ $unit->tahap->badgeClasses() }}">
                            {{ $unit->tahap->value }}
                        </span>
                    @endif
                </td>
                <td class="whitespace-nowrap px-4 py-3.5">
                    @php
                        $kondisiLabel = $unit->penanda ? $unit->penanda->displayLabel() : 'Good';
                        $kondisiClasses = $unit->penanda ? $unit->penanda->badgeClasses() : \App\Enums\PartPenanda::goodBadgeClasses();
                    @endphp
                    <span class="inline-flex items-center rounded-pill border px-2.5 py-0.5 text-caption font-medium {{ $kondisiClasses }}">
                        {{ $kondisiLabel }}
                    </span>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="8" class="px-4 py-10 text-center text-body text-ink-secondary">Belum ada data unit.</td>
            </tr>
        @endforelse

        @if ($units->hasPages())
            <x-slot:footer>
                {{ $units->links() }}
            </x-slot:footer>
        @endif
    </x-table>

    {{-- Modal: Import Maker (.xlsx / .csv) --}}
    <div x-show="openModal === 'importMaker'" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-ink-primary/40 p-4 backdrop-blur-sm">
        <div @click.outside="openModal = null" class="w-full max-w-lg rounded-card border border-border-hairline bg-surface-card p-6 shadow-hover-lift">
            <div class="mb-5 flex items-center justify-between">
                <h2 class="text-section-title text-ink-primary">Import Maker</h2>
                <button type="button" @click="openModal = null" class="grid h-9 w-9 cursor-pointer place-content-center rounded-pill text-ink-muted hover:bg-surface-muted hover:text-ink-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30" aria-label="Tutup">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="mb-4 flex items-center justify-between rounded-control border border-border-hairline bg-surface-page p-3.5 text-caption">
                <span class="font-medium text-ink-primary">Template Standar Excel (.xlsx)</span>
                <x-button variant="secondary" size="sm" :href="route('admin.maker.template')">Unduh</x-button>
            </div>
            <form method="POST" action="{{ route('admin.maker.import') }}" enctype="multipart/form-data" class="space-y-4" x-data="{ fileName: '' }">
                @csrf
                <label class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-card border-2 border-dashed border-border-strong bg-surface-page px-4 py-6 text-center transition-colors hover:border-brand-600/50 hover:bg-surface-muted/50">
                    <svg class="h-6 w-6 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15V3m0 0 4 4m-4-4-4 4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" />
                    </svg>
                    <span class="rounded-pill border border-border-hairline bg-surface-card px-4 py-1.5 text-label text-ink-primary shadow-soft">
                        Pilih File (.xlsx / .csv)
                    </span>
                    <span class="text-caption text-ink-secondary" x-text="fileName || 'Belum ada file dipilih'"></span>
                    <input type="file"
                           name="maker_file"
                           accept=".xlsx,.csv,.txt"
                           required
                           @change="fileName = $event.target.files[0]?.name || ''"
                           class="sr-only">
                </label>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1.5 block text-label text-ink-primary">Part Default <span class="font-normal text-ink-muted">(opsional)</span></label>
                        <x-select size="sm" name="default_part_id">
                            <option value="">Ikuti File</option>
                            @foreach ($mainParts as $part)
                                <option value="{{ $part->id }}">{{ $part->product?->code }} · Part {{ $part->code }}</option>
                            @endforeach
                        </x-select>
                    </div>
                    <div>
                        <label class="mb-1.5 block text-label text-ink-primary">Filter OP <span class="font-normal text-ink-muted">(opsional)</span></label>
                        <x-input size="sm" type="text" name="filter_op" placeholder="Mis. OP 70" />
                    </div>
                </div>
                <label class="inline-flex cursor-pointer items-center gap-2 text-caption text-ink-secondary">
                    <input type="hidden" name="allow_overwrite" value="0">
                    <input type="checkbox" name="allow_overwrite" value="1" class="h-4 w-4 rounded border-border-strong text-brand-600 focus:ring-brand-600/30">
                    <span>Timpa maker yang sudah terisi (default: hanya isi yang kosong)</span>
                </label>
                <div class="flex justify-end gap-2 pt-2">
                    <x-button type="button" variant="secondary" size="sm" @click="openModal = null">Batal</x-button>
                    <x-button type="submit" variant="primary" size="sm">Import</x-button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal: Import Part (.xlsx / .csv) --}}
    <div x-show="openModal === 'importPart'" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-ink-primary/40 p-4 backdrop-blur-sm">
        <div @click.outside="openModal = null" class="w-full max-w-lg rounded-card border border-border-hairline bg-surface-card p-6 shadow-hover-lift">
            <div class="mb-5 flex items-center justify-between">
                <h2 class="text-section-title text-ink-primary">Import Part</h2>
                <button type="button" @click="openModal = null" class="grid h-9 w-9 cursor-pointer place-content-center rounded-pill text-ink-muted hover:bg-surface-muted hover:text-ink-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30" aria-label="Tutup">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="mb-4 flex items-center justify-between rounded-control border border-border-hairline bg-surface-page p-3.5 text-caption">
                <span class="font-medium text-ink-primary">Template Standar Excel (.xlsx)</span>
                <x-button variant="secondary" size="sm" :href="route('admin.import.template')">Unduh</x-button>
            </div>
            <form method="POST" action="{{ route('admin.import.store') }}" enctype="multipart/form-data" class="space-y-4" x-data="{ fileName: '' }">
                @csrf
                <label class="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-card border-2 border-dashed border-border-strong bg-surface-page px-4 py-6 text-center transition-colors hover:border-brand-600/50 hover:bg-surface-muted/50">
                    <svg class="h-6 w-6 text-ink-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 15V3m0 0 4 4m-4-4-4 4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" />
                    </svg>
                    <span class="rounded-pill border border-border-hairline bg-surface-card px-4 py-1.5 text-label text-ink-primary shadow-soft">
                        Pilih File (.xlsx / .csv)
                    </span>
                    <span class="text-caption text-ink-secondary" x-text="fileName || 'Belum ada file dipilih'"></span>
                    <input type="file"
                           name="import_file"
                           accept=".xlsx,.csv,.txt"
                           required
                           @change="fileName = $event.target.files[0]?.name || ''"
                           class="sr-only">
                </label>
                <div class="flex flex-wrap gap-4 text-caption text-ink-secondary">
                    <label class="inline-flex cursor-pointer items-center gap-2">
                        <input type="hidden" name="update_existing" value="0">
                        <input type="checkbox" name="update_existing" value="1" checked class="h-4 w-4 rounded border-border-strong text-brand-600 focus:ring-brand-600/30">
                        <span>Perbarui jika SN ada</span>
                    </label>
                    <label class="inline-flex cursor-pointer items-center gap-2">
                        <input type="hidden" name="auto_create_maker" value="0">
                        <input type="checkbox" name="auto_create_maker" value="1" checked class="h-4 w-4 rounded border-border-strong text-brand-600 focus:ring-brand-600/30">
                        <span>Buat maker baru otomatis</span>
                    </label>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <x-button type="button" variant="secondary" size="sm" @click="openModal = null">Batal</x-button>
                    <x-button type="submit" variant="primary" size="sm">Import</x-button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal: Tambah Unit Part --}}
    <div x-show="openModal === 'addPart'" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-ink-primary/40 p-4 backdrop-blur-sm">
        <div @click.outside="openModal = null" class="w-full max-w-lg rounded-card border border-border-hairline bg-surface-card p-6 shadow-hover-lift">
            <div class="mb-5 flex items-center justify-between">
                <h2 class="text-section-title text-ink-primary">Tambah Part</h2>
                <button type="button" @click="openModal = null" class="grid h-9 w-9 cursor-pointer place-content-center rounded-pill text-ink-muted hover:bg-surface-muted hover:text-ink-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30" aria-label="Tutup">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <form method="POST" action="{{ route('admin.units.store') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1.5 block text-label text-ink-primary">Jenis Part</label>
                        <x-select size="sm" name="part_id" x-model="newUnitPartId" required>
                            <option value="">-- Pilih Part --</option>
                            @foreach ($mainParts as $part)
                                <option value="{{ $part->id }}">{{ $part->product?->code }} · Part {{ $part->code }}</option>
                            @endforeach
                        </x-select>
                    </div>
                    <div>
                        <label class="mb-1.5 block text-label text-ink-primary">SN</label>
                        <x-input size="sm" type="text" name="sn" required />
                    </div>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label class="mb-1.5 block text-label text-ink-primary">Maker</label>
                        <x-select size="sm" name="maker_id">
                            <option value="">-- Belum Ada --</option>
                            @foreach ($makers as $maker)
                                <option value="{{ $maker->id }}">{{ $maker->name }}</option>
                            @endforeach
                        </x-select>
                    </div>
                    <div>
                        <label class="mb-1.5 block text-label text-ink-primary">Tahap</label>
                        <x-select size="sm" name="tahap">
                            @foreach ($stages as $st)
                                <option value="{{ $st->value }}">{{ $st->value }}</option>
                            @endforeach
                        </x-select>
                    </div>
                    <div>
                        <label class="mb-1.5 block text-label text-ink-primary">Kondisi</label>
                        <x-select size="sm" name="penanda">
                            <option value="">Good</option>
                            <option value="Hold">Hold</option>
                            <option value="Declined">Declined</option>
                            <option value="Scrap">Scrap</option>
                        </x-select>
                    </div>
                    <div>
                        <label class="mb-1.5 block text-label text-ink-primary">WO</label>
                        <x-input size="sm" type="text" name="wo_number" />
                    </div>
                </div>

                <template x-if="selectedComponents.length > 0">
                    <div class="rounded-control border border-border-hairline bg-surface-page p-4">
                        <p class="mb-2.5 text-label font-semibold text-ink-primary">Maker Penyusun</p>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <template x-for="comp in selectedComponents" :key="comp.id">
                                <div>
                                    <label class="mb-1 block text-caption text-ink-secondary" x-text="'Part ' + comp.code"></label>
                                    <x-select size="sm" x-bind:name="'component_makers[' + comp.id + ']'">
                                        <option value="">-- Belum Ada --</option>
                                        @foreach ($makers as $maker)
                                            <option value="{{ $maker->id }}">{{ $maker->name }}</option>
                                        @endforeach
                                    </x-select>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                <div class="flex justify-end gap-2 pt-2">
                    <x-button type="button" variant="secondary" size="sm" @click="openModal = null">Batal</x-button>
                    <x-button type="submit" variant="primary" size="sm">Simpan</x-button>
                </div>
            </form>
        </div>
    </div>

    {{-- Card Detail SN --}}
    <div x-show="unitModalOpen"
         x-cloak
         @click.self="unitModalOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center bg-ink-primary/40 p-4 backdrop-blur-sm">
        <div class="modal-scroll w-full max-w-2xl overflow-y-auto rounded-card border border-border-hairline bg-surface-card p-6 shadow-hover-lift">
            <div class="mb-5 flex items-start justify-between gap-4">
                <div>
                    <p class="text-caption font-medium text-ink-secondary" x-text="unitDetail ? (unitDetail.unit.product_code + ' - Part ' + unitDetail.unit.part_code) : ''"></p>
                    <h3 class="font-mono text-section-title text-ink-primary" x-text="unitDetail ? unitDetail.unit.sn : (unitError ? 'Detail Unit' : 'Memuat...')"></h3>
                </div>
                <button type="button" @click="unitModalOpen = false" class="grid h-9 w-9 cursor-pointer place-content-center rounded-pill text-ink-muted hover:bg-surface-muted hover:text-ink-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30" aria-label="Tutup Kartu">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <div x-show="unitLoading" class="py-2">
                <x-skeleton :rows="4" />
            </div>

            <div x-show="!unitLoading && unitError" x-cloak class="py-2">
                <x-alert variant="error">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <span>Gagal memuat detail unit.</span>
                        <x-button type="button" variant="secondary" size="sm" @click="if (lastUnitId) openUnitDetail(lastUnitId)">
                            Coba Lagi
                        </x-button>
                    </div>
                </x-alert>
            </div>

            <template x-if="!unitLoading && !unitError && unitDetail">
                <div class="space-y-5">
                    <div class="grid grid-cols-2 gap-3 rounded-control border border-border-hairline bg-surface-page p-4 text-caption sm:grid-cols-5">
                        <div>
                            <span class="block text-ink-secondary">Maker</span>
                            <span class="mt-0.5 block text-label font-semibold text-ink-primary" x-text="unitDetail.unit.maker || 'Belum ada'"></span>
                        </div>
                        <div>
                            <span class="block text-ink-secondary">Set</span>
                            <span class="mt-0.5 block font-mono text-label font-semibold text-ink-primary" x-text="unitDetail.unit.set_sequence || '-'"></span>
                        </div>
                        <div>
                            <span class="block text-ink-secondary">WO</span>
                            <span class="mt-0.5 block font-mono text-label font-semibold text-ink-primary" x-text="unitDetail.unit.wo_number || '-'"></span>
                        </div>
                        <div>
                            <span class="block text-ink-secondary">Tahap</span>
                            <span class="mt-1 inline-flex items-center rounded-pill border px-2.5 py-0.5 text-caption font-medium"
                                  :class="unitDetail.unit.tahap_classes"
                                  x-text="unitDetail.unit.tahap"></span>
                        </div>
                        <div>
                            <span class="block text-ink-secondary">Kondisi</span>
                            <span class="mt-1 inline-flex items-center rounded-pill border px-2.5 py-0.5 text-caption font-medium"
                                  :class="unitDetail.unit.kondisi_classes"
                                  x-text="unitDetail.unit.kondisi"></span>
                        </div>
                    </div>

                    <template x-if="unitDetail.unit.components && unitDetail.unit.components.length > 0">
                        <div>
                            <h4 class="mb-2.5 text-label font-semibold text-ink-primary">Penyusun</h4>
                            <div class="flex flex-wrap gap-2">
                                <template x-for="comp in unitDetail.unit.components" :key="comp.code">
                                    <span class="inline-flex items-center gap-1.5 rounded-pill border border-border-hairline bg-surface-page px-3 py-1 text-caption">
                                        <span class="font-semibold text-ink-primary" x-text="'Part ' + comp.code + ':'"></span>
                                        <span class="text-ink-secondary" x-text="comp.maker || '-'"></span>
                                    </span>
                                </template>
                            </div>
                        </div>
                    </template>

                    <template x-if="unitDetail.paired_units.length > 0">
                        <div>
                            <h4 class="mb-2.5 text-label font-semibold text-ink-primary">Pasangan Set</h4>
                            <div class="space-y-2">
                                <template x-for="p in unitDetail.paired_units" :key="p.id">
                                    <button type="button"
                                            @click="openUnitDetail(p.id)"
                                            class="flex w-full cursor-pointer flex-wrap items-center justify-between gap-2 rounded-control border border-border-hairline bg-surface-card px-4 py-2.5 text-left text-caption transition-colors hover:bg-surface-page">
                                        <div>
                                            <span class="font-semibold text-ink-primary" x-text="'Part ' + p.part_code"></span>
                                            <span class="ml-2 font-mono text-ink-primary" x-text="p.sn"></span>
                                            <span class="ml-2 text-ink-secondary" x-text="'Maker: ' + (p.maker || '-')"></span>
                                        </div>
                                        <div class="flex items-center gap-1.5">
                                            <span class="rounded-pill border px-2.5 py-0.5 text-caption font-medium" :class="p.tahap_classes" x-text="p.tahap"></span>
                                            <span class="rounded-pill border px-2.5 py-0.5 text-caption font-medium" :class="p.kondisi_classes" x-text="p.kondisi"></span>
                                        </div>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>

                    <div>
                        <h4 class="mb-2.5 text-label font-semibold text-ink-primary">Riwayat Tahap</h4>
                        <div class="space-y-2 border-l-2 border-border-hairline pl-4 text-caption">
                            <template x-for="log in unitDetail.timeline" :key="log.id">
                                <div class="flex flex-wrap items-center justify-between gap-2 py-1">
                                    <div class="flex items-center gap-2">
                                        <span class="rounded-pill border px-2.5 py-0.5 text-caption font-medium" :class="log.tahap_classes" x-text="log.tahap"></span>
                                        <span class="rounded-pill border px-2.5 py-0.5 text-caption font-medium" :class="log.kondisi_classes" x-text="log.kondisi"></span>
                                        <span class="font-mono text-caption text-ink-secondary" x-text="log.wo_number || ''"></span>
                                    </div>
                                    <span class="text-ink-muted" x-text="log.occurred_at + ' · ' + log.source"></span>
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
            unitError: false,
            lastUnitId: null,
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
                this.lastUnitId = unitId;
                this.unitModalOpen = true;
                this.unitLoading = true;
                this.unitError = false;
                this.unitDetail = null;
                try {
                    const res = await fetch(`/part-units/${unitId}`, {
                        headers: { 'Accept': 'application/json' }
                    });
                    if (!res.ok) {
                        this.unitError = true;
                        return;
                    }
                    this.unitDetail = await res.json();
                } catch (e) {
                    this.unitError = true;
                } finally {
                    this.unitLoading = false;
                }
            }
        };
    }
</script>
@endsection
