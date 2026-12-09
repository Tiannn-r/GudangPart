@extends('layouts.app')

@section('title', 'Gudang Part')

@section('content')
@php
    $exportParams = array_filter([
        'product_id' => $activeProductId,
        'q' => $filters['q'] ?? '',
        'tahap' => $filters['tahap'] ?? '',
        'penanda' => $filters['penanda'] ?? '',
    ], fn ($v) => $v !== null && $v !== '');

    $baseQuery = [
        'product_id' => $rawProductFilter,
        'q' => $filters['q'] ?? '',
        'tahap' => $filters['tahap'] ?? '',
        'penanda' => $filters['penanda'] ?? '',
    ];

    $stageColumns = [
        ['label' => 'Tersedia', 'value' => 'Tersedia'],
        ['label' => 'Di tray', 'value' => 'Di Tray'],
        ['label' => 'Dirakit', 'value' => 'Dirakit'],
        ['label' => 'TF 1', 'value' => 'TF1'],
        ['label' => 'TF 2', 'value' => 'TF2'],
        ['label' => 'Receipts', 'value' => 'Receipts'],
        ['label' => 'Siap Kirim', 'value' => 'Siap Kirim'],
        ['label' => 'Dikirim', 'value' => 'Dikirim'],
    ];
@endphp

<div x-data="directorBoard({
    activeTahap: {{ \Illuminate\Support\Js::from($filters['tahap'] ?? '') }},
    activePenanda: {{ \Illuminate\Support\Js::from($filters['penanda'] ?? '') }},
    activeSearch: {{ \Illuminate\Support\Js::from($filters['q'] ?? '') }}
})">
    {{-- Single-Row Toolbar --}}
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 bg-white p-3">
        <form method="GET" action="{{ route('gudang.index') }}" class="flex flex-1 flex-wrap items-center gap-2">
            @if (!empty($filters['tahap']))
                <input type="hidden" name="tahap" value="{{ $filters['tahap'] }}">
            @endif
            @if (!empty($filters['penanda']))
                <input type="hidden" name="penanda" value="{{ $filters['penanda'] }}">
            @endif

            <div class="min-w-[220px] flex-1">
                <input type="text"
                       name="q"
                       value="{{ $filters['q'] ?? '' }}"
                       placeholder="Cari SN, Set, WO, Maker..."
                       aria-label="Cari SN, Set, WO, atau Maker"
                       class="w-full rounded-md border border-slate-300 px-3 py-1.5 text-sm text-slate-900 placeholder-slate-400 focus:border-slate-700 focus:outline-none focus:ring-1 focus:ring-slate-700">
            </div>

            <div>
                <select name="product_id"
                        onchange="this.form.submit()"
                        aria-label="Pilih Produk"
                        class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm text-slate-800 focus:border-slate-700 focus:outline-none">
                    @foreach ($products as $prod)
                        <option value="{{ $prod->id }}" @selected((string) $rawProductFilter === (string) $prod->id)>
                            {{ $prod->name }}
                        </option>
                    @endforeach
                    <option value="all" @selected($rawProductFilter === 'all')>Semua Produk</option>
                </select>
            </div>

            <button type="submit"
                    class="cursor-pointer rounded-md bg-slate-900 px-3.5 py-1.5 text-sm font-medium text-white hover:bg-slate-800">
                Cari
            </button>

            @if (!empty($filters['q']) || !empty($filters['tahap']) || !empty($filters['penanda']))
                <a href="{{ route('gudang.index', ['product_id' => $rawProductFilter]) }}"
                   class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm text-slate-600 hover:bg-slate-50">
                    Reset
                </a>
            @endif
        </form>

        <div class="flex flex-wrap items-center gap-2">
            <span class="text-xs text-slate-500">
                Sync:
                <strong class="font-medium text-slate-700">
                    {{ $lastSyncRun?->finished_at ? $lastSyncRun->finished_at->timezone('Asia/Jakarta')->format('H:i') . ' WIB' : '-' }}
                </strong>
            </span>

            <form method="POST" action="{{ route('gudang.refresh-fa') }}" class="inline">
                @csrf
                <input type="hidden" name="product_id" value="{{ $activeProductId }}">
                <button type="submit"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                    <svg class="h-3.5 w-3.5 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 1 1-2.64-6.36M21 3v6h-6" />
                    </svg>
                    Perbarui Data
                </button>
            </form>

            <a href="{{ route('gudang.export-csv', $exportParams) }}"
               class="inline-flex items-center gap-1.5 rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
                Ekspor CSV
            </a>
        </div>
    </div>

    {{-- Interactive KPI Strip: 8 Tahap --}}
    <section class="mb-5" aria-label="Ringkasan Tahap">
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-4 lg:grid-cols-8">
            @foreach ($stages as $stage)
                @php
                    $isActive = ($filters['tahap'] ?? '') === $stage->value;
                    $toggled = $baseQuery;
                    $toggled['tahap'] = $isActive ? '' : $stage->value;
                    $count = $kpis['stages'][$stage->value] ?? 0;
                @endphp
                <a href="{{ route('gudang.index', array_filter($toggled, fn ($v) => $v !== '')) }}"
                   class="rounded-lg border p-3 transition-colors {{ $isActive ? 'border-slate-900 bg-slate-900 text-white' : 'border-slate-200 bg-white hover:border-slate-300' }}">
                    <span class="block text-[11px] font-medium {{ $isActive ? 'text-slate-300' : 'text-slate-500' }}">
                        {{ $stage->value }}
                    </span>
                    <span class="mt-1 block text-xl font-semibold tabular-nums {{ $isActive ? 'text-white' : 'text-slate-900' }}">
                        {{ number_format($count) }}
                    </span>
                </a>
            @endforeach
        </div>
    </section>

    {{-- Main Table: Produk | Part | Tersedia | Di tray | Dirakit | TF 1 | TF 2 | Receipts | Siap Kirim | Dikirim --}}
    <div class="overflow-hidden rounded-lg border border-slate-200 bg-white">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-xs font-medium text-slate-600">
                    <tr>
                        <th class="px-3 py-2.5">Produk</th>
                        <th class="px-3 py-2.5">Part</th>
                        @foreach ($stageColumns as $col)
                            <th class="px-3 py-2.5 text-center">{{ $col['label'] }}</th>
                        @endforeach
                        <th class="px-3 py-2.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 bg-white">
                    @forelse ($partSummaries as $row)
                        @php
                            /** @var \App\Models\Part $part */
                            $part = $row['part'];
                        @endphp
                        <tr class="cursor-pointer hover:bg-slate-50" @click="openPartPanel({{ $part->id }})">
                            <td class="whitespace-nowrap px-3 py-3 text-xs font-semibold text-slate-700">
                                {{ $part->product?->code }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-3 font-medium text-slate-900">
                                Part {{ $part->code }}
                            </td>
                            @foreach ($stageColumns as $col)
                                @php $cnt = $row['tahap_counts'][$col['value']] ?? 0; @endphp
                                <td class="whitespace-nowrap px-3 py-3 text-center text-xs tabular-nums {{ $cnt > 0 ? 'font-semibold text-slate-900' : 'text-slate-400' }}">
                                    {{ number_format($cnt) }}
                                </td>
                            @endforeach
                            <td class="whitespace-nowrap px-3 py-3 text-right">
                                <button type="button"
                                        @click.stop="openPartPanel({{ $part->id }})"
                                        class="cursor-pointer rounded border border-slate-300 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100">
                                    Lihat
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="px-4 py-8 text-center text-sm text-slate-500">
                                Belum ada data part.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- SN Sidebar (Independen: buka/tutup hanya lewat tombol Lihat & X) --}}
    <div x-show="panelOpen"
         x-cloak
         class="fixed inset-y-0 right-0 z-40 flex h-full w-full max-w-3xl flex-col border-l border-slate-200 bg-white shadow-xl">
        <div class="flex items-start justify-between border-b border-slate-200 px-5 py-4">
            <div>
                <h2 class="text-base font-semibold text-slate-900"
                    x-text="panelPart ? (panelPart.product_code + ' · Part ' + panelPart.code) : 'Detail Part'"></h2>
                <template x-if="panelPart && panelPart.recipe && panelPart.recipe.length > 0">
                    <p class="mt-1 text-xs text-slate-500">
                        Penyusun:
                        <template x-for="(r, idx) in panelPart.recipe" :key="r.code">
                            <span>
                                <span x-show="idx > 0"> · </span>
                                <span class="font-medium text-slate-700" x-text="'Part ' + r.code"></span>
                                <span x-text="r.makers.length ? ' (' + r.makers.join(', ') + ')' : ' (-)'"></span>
                            </span>
                        </template>
                    </p>
                </template>
            </div>

            <div class="flex items-center gap-2">
                {{-- Switcher perbandingan Opsi 1 (Ringkas) & Opsi 2 (Popover) --}}
                <div class="inline-flex rounded-md border border-slate-200 bg-slate-100 p-0.5 text-[11px]">
                    <button type="button"
                            @click="makerDisplayMode = 'ringkas'; popoverUnitId = null"
                            :class="makerDisplayMode === 'ringkas' ? 'bg-white font-semibold text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                            class="cursor-pointer rounded px-2 py-1 transition-colors">
                        Ringkas
                    </button>
                    <button type="button"
                            @click="makerDisplayMode = 'popover'"
                            :class="makerDisplayMode === 'popover' ? 'bg-white font-semibold text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                            class="cursor-pointer rounded px-2 py-1 transition-colors">
                        Popover
                    </button>
                </div>

                <button type="button" @click="panelOpen = false" class="cursor-pointer text-slate-400 hover:text-slate-700" aria-label="Tutup Sidebar">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>

        {{-- Filter Internal Panel --}}
        <div class="grid grid-cols-1 gap-2 border-b border-slate-200 bg-slate-50 px-5 py-3 sm:grid-cols-12">
            <div class="sm:col-span-6">
                <input type="text"
                       x-model="panelSearch"
                       @keydown.enter.prevent="loadPanelPage(1)"
                       placeholder="Cari SN, WO, Maker..."
                       class="w-full rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs">
            </div>
            <div class="sm:col-span-4">
                <select x-model="panelTahap" @change="loadPanelPage(1)" class="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-xs">
                    <option value="">Semua Tahap</option>
                    @foreach ($stages as $st)
                        <option value="{{ $st->value }}">{{ $st->value }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <button type="button" @click="loadPanelPage(1)" class="w-full cursor-pointer rounded-md bg-slate-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-800">
                    Cari
                </button>
            </div>
        </div>

        {{-- Tabel Unit SN: SN/PN | Maker | Set | WO | Tahap --}}
        <div class="flex-1 overflow-y-auto px-5 py-3">
            <div x-show="panelLoading" class="py-8 text-center text-xs text-slate-500">Memuat data unit...</div>

            <table x-show="!panelLoading" class="min-w-full divide-y divide-slate-200 text-left text-xs">
                <thead class="bg-slate-50 font-medium text-slate-600">
                    <tr>
                        <th class="px-2.5 py-2">SN/PN</th>
                        <th class="px-2.5 py-2">Maker</th>
                        <th class="px-2.5 py-2">Set</th>
                        <th class="px-2.5 py-2">WO</th>
                        <th class="px-2.5 py-2">Tahap</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    <template x-for="u in panelUnits" :key="u.id">
                        <tr class="cursor-pointer hover:bg-slate-50" @click="openUnitDetail(u.id)">
                            <td class="whitespace-nowrap px-2.5 py-2.5 font-mono font-medium text-slate-900 underline decoration-slate-300" x-text="u.sn"></td>
                            <td class="px-2.5 py-2.5">
                                <div class="relative inline-flex items-center gap-1.5"
                                     @mouseenter="if (makerDisplayMode === 'popover' && u.components && u.components.length > 0) popoverUnitId = u.id"
                                     @mouseleave="if (popoverUnitId === u.id) popoverUnitId = null">
                                    <span class="font-medium text-slate-800" x-text="u.maker || 'Belum ada'"></span>

                                    {{-- Indikator & Popover untuk Opsi 2 --}}
                                    <template x-if="makerDisplayMode === 'popover' && u.components && u.components.length > 0">
                                        <button type="button"
                                                @click.stop="popoverUnitId = (popoverUnitId === u.id ? null : u.id)"
                                                class="inline-flex cursor-pointer items-center rounded border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 hover:bg-slate-100"
                                                x-text="'+' + u.components.length">
                                        </button>
                                    </template>

                                    <div x-show="makerDisplayMode === 'popover' && popoverUnitId === u.id && u.components && u.components.length > 0"
                                         x-cloak
                                         @click.stop
                                         class="absolute top-full left-0 z-30 mt-1.5 w-52 rounded-md border border-slate-200 bg-white p-2.5 shadow-lg">
                                        <p class="mb-1.5 border-b border-slate-100 pb-1 text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                                            Penyusun
                                        </p>
                                        <div class="space-y-1">
                                            <template x-for="c in u.components" :key="c.code">
                                                <div class="flex items-center justify-between text-xs">
                                                    <span class="font-medium text-slate-700" x-text="'Part ' + c.code"></span>
                                                    <span class="text-slate-600" x-text="c.maker || '-'"></span>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-2.5 py-2.5 font-mono text-[11px] tabular-nums text-slate-700" x-text="u.set_sequence || '-'"></td>
                            <td class="whitespace-nowrap px-2.5 py-2.5 font-mono text-[11px] text-slate-600" x-text="u.wo_number || '-'"></td>
                            <td class="whitespace-nowrap px-2.5 py-2.5">
                                <span class="inline-flex rounded border px-1.5 py-0.5 text-[11px] font-medium"
                                      :class="u.tahap_classes"
                                      x-text="u.tahap"></span>
                            </td>
                        </tr>
                    </template>
                </tbody>
                <tbody x-show="panelUnits.length === 0">
                    <tr>
                        <td colspan="5" class="py-6 text-center text-slate-400">Tidak ada unit sesuai filter.</td>
                    </tr>
                </tbody>
            </table>
        </div>

        {{-- Pagination Panel (25 rows/page) --}}
        <div class="flex items-center justify-between border-t border-slate-200 bg-slate-50 px-5 py-3 text-xs text-slate-600">
            <span>
                Halaman <strong x-text="panelPagination.current_page"></strong> / <strong x-text="panelPagination.last_page"></strong>
                (<span x-text="panelPagination.total"></span> unit)
            </span>
            <div class="flex gap-1.5">
                <button type="button"
                        @click="loadPanelPage(panelPagination.current_page - 1)"
                        :disabled="panelPagination.current_page <= 1"
                        class="cursor-pointer rounded border border-slate-300 bg-white px-2.5 py-1 disabled:cursor-not-allowed disabled:opacity-40">
                    Sebelumnya
                </button>
                <button type="button"
                        @click="loadPanelPage(panelPagination.current_page + 1)"
                        :disabled="panelPagination.current_page >= panelPagination.last_page"
                        class="cursor-pointer rounded border border-slate-300 bg-white px-2.5 py-1 disabled:cursor-not-allowed disabled:opacity-40">
                    Berikutnya
                </button>
            </div>
        </div>
    </div>

    {{-- Card Detail Part / SN (Center dengan backdrop blur, tetap independen dari sidebar) --}}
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
    function directorBoard(config) {
        return {
            makerDisplayMode: 'ringkas',
            popoverUnitId: null,
            panelOpen: false,
            panelLoading: false,
            panelPartId: null,
            panelPart: null,
            panelUnits: [],
            panelSearch: config.activeSearch || '',
            panelTahap: config.activeTahap || '',
            panelPenanda: config.activePenanda || '',
            panelPagination: { current_page: 1, last_page: 1, total: 0, per_page: 25 },

            unitModalOpen: false,
            unitLoading: false,
            unitDetail: null,

            openPartPanel(partId) {
                this.panelPartId = partId;
                this.panelOpen = true;
                this.loadPanelPage(1);
            },

            async loadPanelPage(page) {
                if (!this.panelPartId || page < 1) return;
                this.panelLoading = true;
                const params = new URLSearchParams({
                    page: String(page),
                    q: this.panelSearch || '',
                    tahap: this.panelTahap || '',
                    penanda: this.panelPenanda || ''
                });
                try {
                    const res = await fetch(`/parts/${this.panelPartId}/units?` + params.toString(), {
                        headers: { 'Accept': 'application/json' }
                    });
                    if (res.ok) {
                        const json = await res.json();
                        this.panelPart = json.part;
                        this.panelUnits = json.units;
                        this.panelPagination = json.pagination;
                    }
                } finally {
                    this.panelLoading = false;
                }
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
