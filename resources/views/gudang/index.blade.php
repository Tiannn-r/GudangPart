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

    $stageTileClasses = [
        'Tersedia' => 'border-stage-tersedia-border bg-stage-tersedia-bg text-stage-tersedia-text',
        'Di Tray' => 'border-stage-ditray-border bg-stage-ditray-bg text-stage-ditray-text',
        'Dirakit' => 'border-stage-dirakit-border bg-stage-dirakit-bg text-stage-dirakit-text',
        'TF1' => 'border-stage-tf1-border bg-stage-tf1-bg text-stage-tf1-text',
        'TF2' => 'border-stage-tf2-border bg-stage-tf2-bg text-stage-tf2-text',
        'Receipts' => 'border-stage-receipts-border bg-stage-receipts-bg text-stage-receipts-text',
        'Siap Kirim' => 'border-stage-siapkirim-border bg-stage-siapkirim-bg text-stage-siapkirim-text',
        'Dikirim' => 'border-stage-dikirim-border bg-stage-dikirim-bg text-stage-dikirim-text',
    ];
@endphp

<div x-data="directorBoard({
    activeTahap: {{ \Illuminate\Support\Js::from($filters['tahap'] ?? '') }},
    activePenanda: {{ \Illuminate\Support\Js::from($filters['penanda'] ?? '') }},
    activeSearch: {{ \Illuminate\Support\Js::from($filters['q'] ?? '') }}
})"
     @keydown.escape.window="if (unitModalOpen) { unitModalOpen = false } else if (panelOpen) { panelOpen = false }">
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
    <section class="mb-3" aria-label="Ringkasan Tahap">
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-8">
            @foreach ($stages as $stage)
                @php
                    $isActive = ($filters['tahap'] ?? '') === $stage->value;
                    $toggled = $baseQuery;
                    $toggled['tahap'] = $isActive ? '' : $stage->value;
                    $count = $kpis['stages'][$stage->value] ?? 0;
                @endphp
                <a href="{{ route('gudang.index', array_filter($toggled, fn ($v) => $v !== '')) }}"
                   class="rounded-card border p-3.5 text-center card-lift focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30 {{ $isActive ? 'border-brand-600 bg-brand-50 text-brand-700 ring-2 ring-brand-600/20' : ($stageTileClasses[$stage->value] ?? 'border-border-hairline bg-surface-card text-ink-primary') . ' shadow-soft' }}">
                    <span class="block text-caption font-semibold">
                        {{ $stage->value }}
                    </span>
                    <span class="mt-1 block text-section-title font-bold tabular-nums">
                        {{ number_format($count) }}
                    </span>
                </a>
            @endforeach
        </div>
    </section>

    {{-- Interactive Kondisi Chips: Good / Hold / Scrap --}}
    @php
        $kondisiChips = [
            'Good' => [
                'classes' => 'border-success-200 bg-success-50 text-success-700',
                'dot' => 'bg-success-600',
            ],
            'Hold' => [
                'classes' => 'border-marker-hold-border bg-marker-hold-bg text-marker-hold-text',
                'dot' => 'bg-warning-600',
            ],
            'Scrap' => [
                'classes' => 'border-marker-scrap-border bg-marker-scrap-bg text-marker-scrap-text',
                'dot' => 'bg-marker-scrap-text',
            ],
        ];
    @endphp
    <section class="mb-6 flex flex-wrap items-center gap-2.5" aria-label="Ringkasan Kondisi">
        <span class="text-caption font-semibold text-ink-secondary">Kondisi:</span>
        @foreach ($kondisiChips as $kLabel => $kMeta)
            @php
                $isKondisiActive = ($filters['penanda'] ?? '') === $kLabel;
                $toggledKondisi = $baseQuery;
                $toggledKondisi['penanda'] = $isKondisiActive ? '' : $kLabel;
                $kCount = $kpis['flags'][$kLabel] ?? 0;
            @endphp
            <a href="{{ route('gudang.index', array_filter($toggledKondisi, fn ($v) => $v !== '')) }}"
               class="inline-flex h-10 items-center gap-2 rounded-pill border px-4 text-label font-medium card-lift focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30 {{ $isKondisiActive ? 'border-brand-600 bg-brand-600 text-white shadow-soft' : $kMeta['classes'] }}">
                <span class="h-2 w-2 shrink-0 rounded-full {{ $isKondisiActive ? 'bg-white' : $kMeta['dot'] }}" aria-hidden="true"></span>
                <span>{{ $kLabel }}</span>
                <span class="font-bold tabular-nums">{{ number_format($kCount) }}</span>
            </a>
        @endforeach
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
                                                <div class="rounded-control border px-2 py-2 text-center {{ $stageTileClasses[$col['value']] ?? 'border-border-hairline bg-surface-page text-ink-primary' }}">
                                                    <div class="text-caption font-medium">{{ $col['label'] }}</div>
                                                    <div class="mt-0.5 text-label font-bold tabular-nums">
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

    {{-- Backdrop Blur untuk SN Sidebar (click di luar menutup slide kanan) --}}
    <div x-show="panelOpen"
         x-cloak
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @click="panelOpen = false"
         class="fixed inset-0 z-30 bg-ink-primary/40 backdrop-blur-sm"
         aria-hidden="true"></div>

    {{-- SN Sidebar --}}
    <div x-show="panelOpen"
         x-cloak
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="translate-x-full"
         x-transition:enter-end="translate-x-0"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="translate-x-0"
         x-transition:leave-end="translate-x-full"
         class="fixed inset-y-0 right-0 z-40 flex h-full w-full max-w-3xl flex-col border-l border-border-hairline bg-surface-card shadow-hover-lift">
        <div class="flex items-start justify-between border-b border-border-hairline px-6 py-5">
            <div>
                <h2 class="text-section-title text-ink-primary"
                    x-text="panelPart ? (panelPart.product_code + ' - Part ' + panelPart.code) : 'Detail Part'"></h2>
                <template x-if="panelPart && panelPart.recipe && panelPart.recipe.length > 0">
                    <p class="mt-1 text-caption text-ink-secondary">
                        Penyusun:
                        <template x-for="(r, idx) in panelPart.recipe" :key="r.code">
                            <span>
                                <span x-show="idx > 0"> · </span>
                                <span class="font-semibold text-ink-primary" x-text="'Part ' + r.code"></span>
                                <span x-text="r.makers.length ? ' (' + r.makers.join(', ') + ')' : ' (-)'"></span>
                            </span>
                        </template>
                    </p>
                </template>
            </div>

            <button type="button"
                    @click="panelOpen = false"
                    class="grid h-9 w-9 cursor-pointer place-content-center rounded-pill text-ink-muted transition-colors hover:bg-surface-muted hover:text-ink-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30"
                    aria-label="Tutup Sidebar">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>

        {{-- Filter Internal Panel --}}
        <div class="grid grid-cols-1 gap-2.5 border-b border-border-hairline bg-surface-page px-6 py-3.5 sm:grid-cols-12">
            <div class="sm:col-span-5">
                <x-search-input
                    size="sm"
                    x-model="panelSearch"
                    @keydown.enter.prevent="loadPanelPage(1)"
                    placeholder="Cari SN, WO, Maker..."
                />
            </div>
            <div class="sm:col-span-3">
                <x-select size="sm" x-model="panelTahap" @change="loadPanelPage(1)">
                    <option value="">Semua Tahap</option>
                    @foreach ($stages as $st)
                        <option value="{{ $st->value }}">{{ $st->value }}</option>
                    @endforeach
                </x-select>
            </div>
            <div class="sm:col-span-2">
                <x-select size="sm" x-model="panelPenanda" @change="loadPanelPage(1)" aria-label="Filter Kondisi">
                    <option value="">Semua Kondisi</option>
                    <option value="Good">Good</option>
                    <option value="Hold">Hold</option>
                    <option value="Scrap">Scrap</option>
                </x-select>
            </div>
            <div class="sm:col-span-2">
                <x-button type="button" variant="primary" size="sm" class="w-full" @click="loadPanelPage(1)">
                    Cari
                </x-button>
            </div>
        </div>

        {{-- Tabel Unit SN: SN/PN | Maker | Set | WO | Tahap --}}
        <div class="flex-1 overflow-y-auto px-6 py-4">
            <div x-show="panelLoading" class="py-2">
                <x-skeleton :rows="6" />
            </div>

            <div x-show="!panelLoading && panelError" x-cloak class="py-2">
                <x-alert variant="error">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <span>Gagal memuat data unit.</span>
                        <x-button type="button" variant="secondary" size="sm" @click="loadPanelPage(panelPagination.current_page)">
                            Coba Lagi
                        </x-button>
                    </div>
                </x-alert>
            </div>

            <div x-show="!panelLoading && !panelError && panelUnits.length === 0" x-cloak>
                <x-empty-state title="Tidak ada unit sesuai filter." />
            </div>

            <table x-show="!panelLoading && !panelError && panelUnits.length > 0" class="min-w-full divide-y divide-border-hairline text-left text-body">
                <thead class="sticky top-0 z-10 bg-surface-page text-caption font-medium text-ink-secondary">
                    <tr>
                        <th class="px-3 py-3">SN/PN</th>
                        <th class="px-3 py-3">Maker</th>
                        <th class="px-3 py-3">Set</th>
                        <th class="px-3 py-3">WO</th>
                        <th class="px-3 py-3">Tahap</th>
                        <th class="px-3 py-3">Kondisi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-hairline bg-surface-card">
                    <template x-for="u in panelUnits" :key="u.id">
                        <tr class="cursor-pointer transition-colors hover:bg-surface-page" @click="openUnitDetail(u.id)">
                            <td class="whitespace-nowrap px-3 py-3.5 font-mono text-label font-semibold text-ink-primary underline decoration-border-strong underline-offset-2" x-text="u.sn"></td>
                            <td class="px-3 py-3.5 text-label text-ink-primary" x-text="u.maker || 'Belum ada'"></td>
                            <td class="whitespace-nowrap px-3 py-3.5 font-mono text-caption tabular-nums text-ink-secondary" x-text="u.set_sequence || '-'"></td>
                            <td class="whitespace-nowrap px-3 py-3.5 font-mono text-caption text-ink-secondary" x-text="u.wo_number || '-'"></td>
                            <td class="whitespace-nowrap px-3 py-3.5">
                                <span class="inline-flex items-center rounded-pill border px-2.5 py-0.5 text-caption font-medium"
                                      :class="u.tahap_classes"
                                      x-text="u.tahap"></span>
                            </td>
                            <td class="whitespace-nowrap px-3 py-3.5">
                                <span class="inline-flex items-center rounded-pill border px-2.5 py-0.5 text-caption font-medium"
                                      :class="u.kondisi_classes"
                                      x-text="u.kondisi"></span>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </div>

        {{-- Pagination Panel (25 rows/page) --}}
        <div class="flex items-center justify-between border-t border-border-hairline bg-surface-page px-6 py-3.5 text-caption text-ink-secondary">
            <span>
                Halaman <strong class="font-semibold text-ink-primary" x-text="panelPagination.current_page"></strong> / <strong class="font-semibold text-ink-primary" x-text="panelPagination.last_page"></strong>
                (<span x-text="panelPagination.total"></span> unit)
            </span>
            <div class="flex gap-2">
                <x-button type="button"
                          variant="secondary"
                          size="sm"
                          @click="loadPanelPage(panelPagination.current_page - 1)"
                          ::disabled="panelPagination.current_page <= 1">
                    Sebelumnya
                </x-button>
                <x-button type="button"
                          variant="secondary"
                          size="sm"
                          @click="loadPanelPage(panelPagination.current_page + 1)"
                          ::disabled="panelPagination.current_page >= panelPagination.last_page">
                    Berikutnya
                </x-button>
            </div>
        </div>
    </div>

    {{-- Card Detail Part / SN (Center dengan backdrop blur, tetap independen dari sidebar) --}}
    <div x-show="unitModalOpen"
         x-cloak
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @click.self="unitModalOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center bg-ink-primary/40 p-4 backdrop-blur-sm">
        <div class="modal-scroll w-full max-w-2xl overflow-y-auto rounded-card border border-border-hairline bg-surface-card p-6 shadow-hover-lift">
            <div class="mb-5 flex items-start justify-between gap-4">
                <div>
                    <p class="text-caption font-medium text-ink-secondary" x-text="unitDetail ? (unitDetail.unit.product_code + ' - Part ' + unitDetail.unit.part_code) : ''"></p>
                    <h3 class="font-mono text-section-title text-ink-primary" x-text="unitDetail ? unitDetail.unit.sn : (unitError ? 'Detail Unit' : 'Memuat...')"></h3>
                </div>
                <button type="button"
                        @click="unitModalOpen = false"
                        class="grid h-9 w-9 cursor-pointer place-content-center rounded-pill text-ink-muted transition-colors hover:bg-surface-muted hover:text-ink-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30"
                        aria-label="Tutup Kartu">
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
                                            class="flex w-full cursor-pointer flex-wrap items-center justify-between gap-2 rounded-control border border-border-hairline bg-surface-card px-4 py-2.5 text-left text-caption transition-colors hover:bg-surface-page focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-600/30">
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
    function directorBoard(config) {
        return {
            panelOpen: false,
            panelLoading: false,
            panelError: false,
            panelPartId: null,
            panelPart: null,
            panelUnits: [],
            panelSearch: config.activeSearch || '',
            panelTahap: config.activeTahap || '',
            panelPenanda: config.activePenanda || '',
            panelPagination: { current_page: 1, last_page: 1, total: 0, per_page: 25 },

            unitModalOpen: false,
            unitLoading: false,
            unitError: false,
            lastUnitId: null,
            unitDetail: null,

            openPartPanel(partId) {
                this.panelPartId = partId;
                this.panelOpen = true;
                this.loadPanelPage(1);
            },

            async loadPanelPage(page) {
                if (!this.panelPartId || page < 1) return;
                this.panelLoading = true;
                this.panelError = false;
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
                    if (!res.ok) {
                        this.panelError = true;
                        return;
                    }
                    const json = await res.json();
                    this.panelPart = json.part;
                    this.panelUnits = json.units;
                    this.panelPagination = json.pagination;
                } catch (e) {
                    this.panelError = true;
                } finally {
                    this.panelLoading = false;
                }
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
