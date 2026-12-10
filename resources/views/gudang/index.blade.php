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

    $stageDotColors = [
        'Tersedia' => 'bg-stage-tersedia-dot',
        'Di Tray' => 'bg-stage-ditray-dot',
        'Dirakit' => 'bg-stage-dirakit-dot',
        'TF1' => 'bg-stage-tf1-dot',
        'TF2' => 'bg-stage-tf2-dot',
        'Receipts' => 'bg-stage-receipts-dot',
        'Siap Kirim' => 'bg-stage-siapkirim-dot',
        'Dikirim' => 'bg-stage-dikirim-dot',
    ];
@endphp

<div x-data="directorBoard({
    activeTahap: {{ \Illuminate\Support\Js::from($filters['tahap'] ?? '') }},
    activePenanda: {{ \Illuminate\Support\Js::from($filters['penanda'] ?? '') }},
    activeSearch: {{ \Illuminate\Support\Js::from($filters['q'] ?? '') }}
})">
    {{-- Page Heading & Toolbar --}}
    <div class="mb-6 space-y-4">
        <form id="director-filter-form" method="GET" action="{{ route('gudang.index') }}">
            @if (!empty($filters['tahap']))
                <input type="hidden" name="tahap" value="{{ $filters['tahap'] }}">
            @endif
            @if (!empty($filters['penanda']))
                <input type="hidden" name="penanda" value="{{ $filters['penanda'] }}">
            @endif

            {{-- Heading Row: Title left, Search pill right --}}
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <h1 class="text-page-title text-ink-primary">Daftar Part</h1>

                <div class="flex w-full items-center gap-2 sm:w-auto sm:min-w-80">
                    <x-search-input
                        name="q"
                        :value="$filters['q'] ?? ''"
                        placeholder="Cari SN, Set, WO, Maker..."
                        aria-label="Cari SN, Set, WO, atau Maker"
                    />
                    <x-button type="submit" variant="primary" class="shrink-0">
                        <span>Cari</span>
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                        </svg>
                    </x-button>
                </div>
            </div>
        </form>

        {{-- Controls Row --}}
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2.5">
                <x-select name="product_id"
                          form="director-filter-form"
                          shape="pill"
                          onchange="this.form.submit()"
                          aria-label="Pilih Produk">
                    @foreach ($products as $prod)
                        <option value="{{ $prod->id }}" @selected((string) $rawProductFilter === (string) $prod->id)>
                            {{ $prod->name }}
                        </option>
                    @endforeach
                    <option value="all" @selected($rawProductFilter === 'all')>Semua Produk</option>
                </x-select>

                @if (!empty($filters['q']) || !empty($filters['tahap']) || !empty($filters['penanda']))
                    <x-button variant="secondary" :href="route('gudang.index', ['product_id' => $rawProductFilter])">
                        Reset
                    </x-button>
                @endif
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                @php
                    $syncTime = $lastSyncRun?->finished_at ? $lastSyncRun->finished_at->timezone('Asia/Jakarta')->format('H:i') . ' WIB' : '-';
                @endphp
                <span class="inline-flex h-11 items-center gap-2 rounded-pill border border-border-hairline bg-surface-card px-4 text-caption text-ink-secondary shadow-soft">
                    <span class="h-2 w-2 rounded-full {{ $syncTime === '-' ? 'bg-ink-muted' : 'bg-success-600' }}" aria-hidden="true"></span>
                    <span>Sync:</span>
                    <strong class="font-semibold text-ink-primary">{{ $syncTime }}</strong>
                </span>

                <form method="POST"
                      action="{{ route('gudang.refresh-fa') }}"
                      class="inline"
                      x-data="{ refreshing: false }"
                      @submit="if (refreshing) { $event.preventDefault(); } else { refreshing = true; }">
                    @csrf
                    <input type="hidden" name="product_id" value="{{ $activeProductId }}">
                    <x-button type="submit" variant="secondary" ::disabled="refreshing">
                        <svg x-show="!refreshing" class="h-4 w-4 text-ink-secondary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 1 1-2.64-6.36M21 3v6h-6" />
                        </svg>
                        <x-spinner x-show="refreshing" x-cloak class="text-brand-600" />
                        <span>Perbarui Data</span>
                    </x-button>
                </form>

                <x-button variant="secondary" :href="route('gudang.export-csv', $exportParams)">
                    <svg class="h-4 w-4 text-ink-secondary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                    </svg>
                    <span>Ekspor CSV</span>
                </x-button>
            </div>
        </div>
    </div>

    {{-- Interactive KPI Strip: 8 Tahap --}}
    <section class="mb-6" aria-label="Ringkasan Tahap">
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-8">
            @foreach ($stages as $stage)
                @php
                    $isActive = ($filters['tahap'] ?? '') === $stage->value;
                    $toggled = $baseQuery;
                    $toggled['tahap'] = $isActive ? '' : $stage->value;
                    $count = $kpis['stages'][$stage->value] ?? 0;
                @endphp
                <a href="{{ route('gudang.index', array_filter($toggled, fn ($v) => $v !== '')) }}"
                   class="rounded-card border p-3.5 card-lift focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30 {{ $isActive ? 'border-brand-600 bg-brand-50 ring-2 ring-brand-600/20' : 'border-border-hairline bg-surface-card shadow-soft hover:border-border-strong' }}">
                    <span class="flex items-center gap-1.5 text-caption font-medium {{ $isActive ? 'text-brand-700' : 'text-ink-secondary' }}">
                        <span class="h-2 w-2 shrink-0 rounded-full {{ $stageDotColors[$stage->value] ?? 'bg-ink-muted' }}" aria-hidden="true"></span>
                        <span class="truncate">{{ $stage->value }}</span>
                    </span>
                    <span class="mt-1.5 block text-section-title font-bold tabular-nums {{ $isActive ? 'text-brand-700' : 'text-ink-primary' }}">
                        {{ number_format($count) }}
                    </span>
                </a>
            @endforeach
        </div>
    </section>

    {{-- Card Grid per Part --}}
    @if ($partSummaries->isEmpty())
        <x-empty-state title="Belum ada data part." />
    @else
        @php
            $groupedSummaries = $rawProductFilter === 'all'
                ? $partSummaries->groupBy(fn ($row) => $row['part']->product?->name ?? 'Lainnya')
                : collect(['' => $partSummaries]);
        @endphp

        <div class="space-y-8">
            @foreach ($groupedSummaries as $groupName => $groupRows)
                <section class="space-y-4">
                    @if ($groupName !== '')
                        <x-section-header :title="$groupName" tone="brand">
                            <x-slot:icon>
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z" />
                                </svg>
                            </x-slot:icon>
                        </x-section-header>
                    @endif

                    <div class="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3">
                        @foreach ($groupRows as $row)
                            @php
                                /** @var \App\Models\Part $part */
                                $part = $row['part'];
                                $totalUnits = (int) ($row['total_units'] ?? 0);
                                $inSetCount = (int) ($row['in_set_count'] ?? 0);
                                $progressPct = $totalUnits > 0 ? min(100, (int) round(($inSetCount / $totalUnits) * 100)) : 0;
                            @endphp
                            <div role="button"
                                 tabindex="0"
                                 @click="openPartPanel({{ $part->id }})"
                                 @keydown.enter.prevent="openPartPanel({{ $part->id }})"
                                 @keydown.space.prevent="openPartPanel({{ $part->id }})"
                                 class="flex cursor-pointer flex-col justify-between rounded-card border border-border-hairline bg-surface-card p-5 shadow-soft card-lift focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30 {{ $totalUnits === 0 ? 'bg-surface-muted/40' : '' }}">
                                <div>
                                    <div class="flex items-center gap-3">
                                        <span class="grid h-10 w-10 shrink-0 place-content-center rounded-control bg-brand-50 text-label font-bold text-brand-700">
                                            {{ $part->product?->code }}
                                        </span>
                                        <h2 class="text-card-title text-ink-primary">
                                            {{ $part->product?->code }} - Part {{ $part->code }}
                                        </h2>
                                    </div>

                                    @if ($totalUnits === 0)
                                        <div class="my-6 rounded-control border border-dashed border-border-hairline bg-surface-page px-4 py-6 text-center text-body text-ink-secondary">
                                            Belum ada unit
                                        </div>
                                    @else
                                        <div class="mt-4 space-y-2">
                                            <div class="flex items-center justify-between text-caption">
                                                <span class="text-ink-secondary">Total Part</span>
                                                <span class="text-label font-semibold tabular-nums text-ink-primary">{{ number_format($totalUnits) }}</span>
                                            </div>
                                            <div class="flex items-center justify-between text-caption">
                                                <span class="text-ink-secondary">Masuk Set</span>
                                                <span class="text-label font-semibold tabular-nums text-ink-primary">{{ number_format($inSetCount) }}</span>
                                            </div>
                                            <div class="h-1.5 w-full overflow-hidden rounded-pill bg-surface-muted" aria-hidden="true">
                                                <div class="h-full rounded-pill bg-brand-600 transition-all duration-200" style="width: {{ $progressPct }}%"></div>
                                            </div>
                                        </div>

                                        <div class="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-4">
                                            @foreach ($stageColumns as $col)
                                                @php $cnt = $row['tahap_counts'][$col['value']] ?? 0; @endphp
                                                <div class="rounded-control border border-border-hairline bg-surface-page px-2.5 py-2">
                                                    <div class="flex items-center gap-1.5">
                                                        <span class="h-2 w-2 shrink-0 rounded-full {{ $stageDotColors[$col['value']] ?? 'bg-ink-muted' }}" aria-hidden="true"></span>
                                                        <span class="truncate text-caption text-ink-secondary">{{ $col['label'] }}</span>
                                                    </div>
                                                    <div class="mt-0.5 text-label font-semibold tabular-nums text-ink-primary">
                                                        {{ number_format($cnt) }}
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>

                                <div class="mt-5 flex items-center justify-end border-t border-border-hairline pt-4">
                                    <x-button type="button" variant="primary" size="sm" @click.stop="openPartPanel({{ $part->id }})">
                                        <span>Lihat</span>
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3" />
                                        </svg>
                                    </x-button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    @endif

    {{-- Main Table (Disimpan tersembunyi agar tidak ada data yang hilang) --}}
    <div class="hidden overflow-hidden rounded-card border border-border-hairline bg-surface-card" aria-hidden="true">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border-hairline text-left text-body">
                <thead class="bg-surface-muted text-caption font-medium text-ink-secondary">
                    <tr>
                        <th class="px-3 py-2.5">Produk</th>
                        <th class="px-3 py-2.5">Part</th>
                        @foreach ($stageColumns as $col)
                            <th class="px-3 py-2.5 text-center">{{ $col['label'] }}</th>
                        @endforeach
                        <th class="px-3 py-2.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-hairline bg-surface-card">
                    @forelse ($partSummaries as $row)
                        @php
                            /** @var \App\Models\Part $part */
                            $part = $row['part'];
                        @endphp
                        <tr class="cursor-pointer hover:bg-surface-page" @click="openPartPanel({{ $part->id }})">
                            <td class="whitespace-nowrap px-3 py-3 text-caption font-semibold text-ink-secondary">
                                {{ $part->product?->code }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-3 font-medium text-ink-primary">
                                Part {{ $part->code }}
                            </td>
                            @foreach ($stageColumns as $col)
                                @php $cnt = $row['tahap_counts'][$col['value']] ?? 0; @endphp
                                <td class="whitespace-nowrap px-3 py-3 text-center text-caption tabular-nums {{ $cnt > 0 ? 'font-semibold text-ink-primary' : 'text-ink-muted' }}">
                                    {{ number_format($cnt) }}
                                </td>
                            @endforeach
                            <td class="whitespace-nowrap px-3 py-3 text-right">
                                <button type="button"
                                        @click.stop="openPartPanel({{ $part->id }})"
                                        class="cursor-pointer rounded border border-border-strong bg-surface-card px-2.5 py-1 text-caption font-medium text-ink-secondary hover:bg-surface-muted">
                                    Lihat
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="px-4 py-8 text-center text-body text-ink-secondary">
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

            <button type="button" @click="panelOpen = false" class="cursor-pointer text-slate-400 hover:text-slate-700" aria-label="Tutup Sidebar">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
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
                                <span class="font-medium text-slate-800" x-text="u.maker || 'Belum ada'"></span>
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
