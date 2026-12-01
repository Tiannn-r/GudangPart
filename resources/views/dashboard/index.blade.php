@extends('layouts.app')

@section('title', 'Dashboard Direktur — Gudang Part')

@section('content')
<div class="space-y-5" x-data="{ editUnit: null }">
    <!-- Header + Export -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-900">Dashboard Direktur</h1>
            <p class="text-xs text-slate-500">Pelacakan 2 arah stok part, maker, shift, dan set rakitan lintas produk.</p>
        </div>
        <a href="{{ route('dashboard.export', array_filter($filters)) }}"
           class="inline-flex items-center justify-center rounded-lg border border-slate-300 bg-white px-3.5 py-2 text-xs font-medium text-slate-700 hover:bg-slate-50">
            Export CSV Filter
        </a>
    </div>

    <!-- 4 Kartu KPI (Cache File 3 Menit) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <a href="{{ route('dashboard') }}"
           class="bg-white border border-slate-200 rounded-xl p-4 hover:border-slate-300 transition">
            <div class="text-xs font-medium text-slate-500">Total Part</div>
            <div class="mt-1 text-2xl font-bold text-slate-900 tabular-nums">{{ number_format($kpis['total_parts']) }}</div>
        </a>

        <a href="{{ route('dashboard', ['status' => 'Tersedia']) }}"
           class="bg-white border border-slate-200 rounded-xl p-4 hover:border-sky-300 transition">
            <div class="text-xs font-medium text-slate-500">Stok Tersedia</div>
            <div class="mt-1 text-2xl font-bold text-sky-600 tabular-nums">{{ number_format($kpis['available_parts']) }}</div>
        </a>

        <a href="{{ route('dashboard', ['status' => 'GOOD_USED']) }}"
           class="bg-white border border-slate-200 rounded-xl p-4 hover:border-emerald-300 transition">
            <div class="text-xs font-medium text-slate-500">Good / Terpakai</div>
            <div class="mt-1 text-2xl font-bold text-emerald-600 tabular-nums">{{ number_format($kpis['good_used_total']) }}</div>
            @if (!empty($kpis['good_used_breakdown']))
                <div class="mt-2 flex flex-wrap gap-1.5">
                    @foreach ($kpis['good_used_breakdown'] as $bd)
                        <span class="inline-flex items-center px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[11px] font-medium">
                            {{ $bd['product_code'] }}: {{ number_format($bd['count']) }}
                        </span>
                    @endforeach
                </div>
            @endif
        </a>

        <a href="{{ route('dashboard', ['status' => 'HOLD_NG']) }}"
           class="bg-white border {{ ($filters['status'] ?? '') === 'HOLD_NG' ? 'border-rose-500 ring-1 ring-rose-500' : 'border-slate-200' }} rounded-xl p-4 hover:border-rose-300 transition">
            <div class="flex items-center justify-between">
                <span class="text-xs font-medium text-slate-500">Hold / NG</span>
                <span class="text-[11px] text-rose-600 font-medium">Klik filter</span>
            </div>
            <div class="mt-1 text-2xl font-bold text-rose-600 tabular-nums">{{ number_format($kpis['hold_ng_total']) }}</div>
        </a>
    </div>

    <!-- Filter 1 Baris -->
    <form method="GET" action="{{ route('dashboard') }}" class="bg-white border border-slate-200 rounded-xl p-3.5">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-9 gap-2.5 items-end">
            <div class="col-span-2 lg:col-span-2">
                <label class="block text-[11px] font-medium text-slate-500 mb-1">SN / Primary SN (Prefix)</label>
                <input type="text" name="sn" value="{{ $filters['sn'] ?? '' }}" placeholder="Awali SN..."
                       class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs focus:border-slate-900 focus:outline-none">
            </div>

            <div>
                <label class="block text-[11px] font-medium text-slate-500 mb-1">Maker</label>
                <select name="maker_id" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs focus:border-slate-900 focus:outline-none">
                    <option value="">Semua Maker</option>
                    <option value="unassigned" @selected(($filters['maker_id'] ?? '') === 'unassigned')>Belum Ada Maker</option>
                    @foreach ($makers as $maker)
                        <option value="{{ $maker->id }}" @selected((string) ($filters['maker_id'] ?? '') === (string) $maker->id)>
                            {{ $maker->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-medium text-slate-500 mb-1">Shift</label>
                <select name="shift_id" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs focus:border-slate-900 focus:outline-none">
                    <option value="">Semua Shift</option>
                    @foreach ($shifts as $shift)
                        <option value="{{ $shift->id }}" @selected((string) ($filters['shift_id'] ?? '') === (string) $shift->id)>
                            {{ $shift->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-medium text-slate-500 mb-1">Tgl Dari</label>
                <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}"
                       class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-xs focus:border-slate-900 focus:outline-none">
            </div>

            <div>
                <label class="block text-[11px] font-medium text-slate-500 mb-1">Tgl Sampai</label>
                <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}"
                       class="w-full rounded-lg border border-slate-300 px-2 py-1.5 text-xs focus:border-slate-900 focus:outline-none">
            </div>

            <div>
                <label class="block text-[11px] font-medium text-slate-500 mb-1">Produk</label>
                <select name="product_id" class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs focus:border-slate-900 focus:outline-none">
                    <option value="">Semua</option>
                    <option value="free" @selected(($filters['product_id'] ?? '') === 'free')>Gudang Bebas</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}" @selected((string) ($filters['product_id'] ?? '') === (string) $product->id)>
                            {{ $product->code }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-medium text-slate-500 mb-1">Part &amp; Status</label>
                <div class="grid grid-cols-2 gap-1.5">
                    <select name="part_id" class="w-full rounded-lg border border-slate-300 bg-white px-1.5 py-1.5 text-xs focus:border-slate-900 focus:outline-none">
                        <option value="">Part</option>
                        @foreach ($parts as $part)
                            <option value="{{ $part->id }}" @selected((string) ($filters['part_id'] ?? '') === (string) $part->id)>
                                {{ $part->part_code }}
                            </option>
                        @endforeach
                    </select>
                    <select name="status" class="w-full rounded-lg border border-slate-300 bg-white px-1.5 py-1.5 text-xs focus:border-slate-900 focus:outline-none">
                        <option value="">Status</option>
                        <option value="GOOD_USED" @selected(($filters['status'] ?? '') === 'GOOD_USED')>Good/Terpakai</option>
                        <option value="HOLD_NG" @selected(($filters['status'] ?? '') === 'HOLD_NG')>Hold/NG</option>
                        @foreach ($statusOptions as $st)
                            <option value="{{ $st }}" @selected(($filters['status'] ?? '') === $st)>{{ $st }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="flex items-center gap-1.5">
                <button type="submit" class="flex-1 rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-slate-800 cursor-pointer">
                    Filter
                </button>
                <a href="{{ route('dashboard', ['tab' => $tab]) }}"
                   class="rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs text-slate-600 hover:bg-slate-50">
                    Reset
                </a>
            </div>
        </div>
    </form>

    <!-- Tabs -->
    <div class="flex items-center gap-2 border-b border-slate-200 text-sm">
        <a href="{{ route('dashboard', array_merge(array_filter($filters), ['tab' => 'parts'])) }}"
           class="px-4 py-2 border-b-2 font-medium {{ $tab === 'parts' ? 'border-slate-900 text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-700' }}">
            Unit Part
        </a>
        <a href="{{ route('dashboard', array_merge(array_filter($filters), ['tab' => 'sets'])) }}"
           class="px-4 py-2 border-b-2 font-medium {{ $tab === 'sets' ? 'border-slate-900 text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-700' }}">
            Set Rakitan Terdampak
        </a>
        <a href="{{ route('dashboard', ['tab' => 'makers']) }}"
           class="px-4 py-2 border-b-2 font-medium {{ $tab === 'makers' ? 'border-slate-900 text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-700' }}">
            Ringkasan per Maker
        </a>
    </div>

    <!-- Tab 1: Daftar Part Units -->
    @if ($tab === 'parts' && $partUnits)
        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th class="px-3 py-2.5 text-left font-medium">Part &amp; SN</th>
                            <th class="px-3 py-2.5 text-left font-medium">Maker &amp; Shift</th>
                            <th class="px-3 py-2.5 text-left font-medium">Komponen Penyusun</th>
                            <th class="px-3 py-2.5 text-left font-medium">Produk</th>
                            <th class="px-3 py-2.5 text-left font-medium">Status</th>
                            <th class="px-3 py-2.5 text-left font-medium">Set Aktif</th>
                            <th class="px-3 py-2.5 text-right font-medium">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($partUnits as $unit)
                            @php $activeSet = $unit->activeAssembledSetLinks->first()?->assembledSet; @endphp
                            <tr class="hover:bg-slate-50">
                                <td class="px-3 py-2.5 align-top">
                                    <div class="font-mono font-semibold text-slate-900">{{ $unit->serial_number }}</div>
                                    <div class="text-slate-500">Part {{ $unit->part?->part_code }} · {{ $unit->part?->name }}</div>
                                </td>
                                <td class="px-3 py-2.5 align-top">
                                    @if ($unit->maker)
                                        <div class="font-medium text-slate-900">{{ $unit->maker->name }}</div>
                                    @else
                                        <span class="inline-flex px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 font-medium">Belum Ada Maker</span>
                                    @endif
                                    <div class="text-slate-500">
                                        {{ $unit->shift?->name ?? '-' }} · {{ $unit->production_date?->toDateString() ?? '-' }}
                                    </div>
                                </td>
                                <td class="px-3 py-2.5 align-top">
                                    @if ($unit->components->isEmpty())
                                        <span class="text-slate-400">—</span>
                                    @else
                                        <div class="space-y-1">
                                            @foreach ($unit->components as $comp)
                                                <div class="text-[11px]">
                                                    <span class="font-medium text-slate-700">P{{ $comp->componentPart?->part_code }}:</span>
                                                    <span>{{ $comp->maker?->name ?? 'Belum Ada Maker' }}</span>
                                                    <span class="text-slate-400">({{ $comp->shift?->name ?? '-' }}, {{ $comp->production_date?->toDateString() ?? '-' }})</span>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 align-top">
                                    <span class="inline-flex px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-medium">
                                        {{ $unit->allocatedProduct?->code ?? 'Bebas' }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5 align-top">
                                    @php
                                        $badge = match($unit->status) {
                                            'Tersedia' => 'bg-sky-50 text-sky-700',
                                            'Done', 'Supplied' => 'bg-emerald-50 text-emerald-700',
                                            'Hold', 'Scrap', 'Declined' => 'bg-rose-50 text-rose-700',
                                            default => 'bg-slate-100 text-slate-700',
                                        };
                                    @endphp
                                    <span class="inline-flex px-2 py-0.5 rounded font-medium {{ $badge }}">{{ $unit->status }}</span>
                                    @if ($unit->last_reason)
                                        <div class="text-[11px] text-slate-500 mt-0.5 max-w-[180px] truncate" title="{{ $unit->last_reason }}">
                                            {{ $unit->last_reason }}
                                        </div>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 align-top">
                                    @if ($activeSet)
                                        <a href="{{ route('sets.show', $activeSet->id) }}" class="font-mono text-indigo-600 hover:underline font-medium">
                                            {{ $activeSet->primary_sn ?: ('Set #' . $activeSet->set_number) }}
                                        </a>
                                        <div class="text-[11px] text-slate-500">{{ $activeSet->tray_code }}</div>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 align-top text-right">
                                    <button type="button"
                                            @click="editUnit = {{ \Illuminate\Support\Js::from(['id' => $unit->id, 'sn' => $unit->serial_number, 'maker_id' => $unit->maker_id, 'shift_id' => $unit->shift_id, 'production_date' => $unit->production_date?->toDateString()]) }}"
                                            class="text-xs font-medium text-slate-600 hover:text-slate-900 underline cursor-pointer">
                                        Edit Maker
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-8 text-center text-slate-400">Tidak ada data unit part sesuai filter.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3 border-t border-slate-200 bg-slate-50">
                {{ $partUnits->links() }}
            </div>
        </div>
    @endif

    <!-- Tab 2: Daftar Set Rakitan (Klik 1 Set -> Pohon Traceability) -->
    @if ($tab === 'sets' && $assembledSets)
        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th class="px-3 py-2.5 text-left font-medium">Primary SN / Set</th>
                            <th class="px-3 py-2.5 text-left font-medium">Produk &amp; Tray</th>
                            <th class="px-3 py-2.5 text-left font-medium">Status Assy / TF1 / QC / WH</th>
                            <th class="px-3 py-2.5 text-left font-medium">Surat Jalan (DO)</th>
                            <th class="px-3 py-2.5 text-left font-medium">Part Aktif / Diganti</th>
                            <th class="px-3 py-2.5 text-right font-medium">Detail</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($assembledSets as $set)
                            <tr class="hover:bg-slate-50">
                                <td class="px-3 py-2.5">
                                    <a href="{{ route('sets.show', $set->id) }}" class="font-mono font-semibold text-indigo-600 hover:underline">
                                        {{ $set->primary_sn ?: ('Ext #' . $set->external_assembly_id) }}
                                    </a>
                                    <div class="text-slate-500">Set #{{ $set->set_number ?? '-' }}</div>
                                </td>
                                <td class="px-3 py-2.5">
                                    <span class="font-medium text-slate-900">{{ $set->product?->code }}</span>
                                    <div class="text-slate-500 font-mono">{{ $set->tray_code ?? '-' }}</div>
                                </td>
                                <td class="px-3 py-2.5">
                                    <div class="flex flex-wrap gap-1">
                                        <span class="px-1.5 py-0.5 rounded bg-slate-100">Assy: {{ $set->assy_status ?? '-' }}</span>
                                        <span class="px-1.5 py-0.5 rounded bg-slate-100">TF1: {{ $set->tf1_status ?? '-' }}</span>
                                        <span class="px-1.5 py-0.5 rounded bg-slate-100">QC: {{ $set->qc_status ?? '-' }}</span>
                                        <span class="px-1.5 py-0.5 rounded bg-slate-100">WH: {{ $set->wh_status ?? '-' }}</span>
                                    </div>
                                </td>
                                <td class="px-3 py-2.5 font-mono text-slate-700">
                                    {{ $set->do_number ?? '—' }}
                                </td>
                                <td class="px-3 py-2.5">
                                    <span class="text-emerald-700 font-medium">{{ $set->active_parts_count }} aktif</span>
                                    @if ($set->replaced_parts_count > 0)
                                        <span class="text-amber-700 font-medium ml-1">· {{ $set->replaced_parts_count }} diganti</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 text-right">
                                    <a href="{{ route('sets.show', $set->id) }}"
                                       class="inline-flex items-center rounded-md bg-slate-900 px-2.5 py-1 text-xs font-medium text-white hover:bg-slate-800">
                                        Lihat Pohon
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-4 py-8 text-center text-slate-400">Tidak ada set rakitan sesuai filter.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-4 py-3 border-t border-slate-200 bg-slate-50">
                {{ $assembledSets->links() }}
            </div>
        </div>
    @endif

    <!-- Tab 3: Ringkasan per Maker (Matrix per Produk) -->
    @if ($tab === 'makers')
        <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-xs">
                    <thead class="bg-slate-50 text-slate-600">
                        <tr>
                            <th class="px-3 py-2.5 text-left font-medium">Maker</th>
                            <th class="px-3 py-2.5 text-right font-medium">Total</th>
                            <th class="px-3 py-2.5 text-right font-medium">Tersedia</th>
                            <th class="px-3 py-2.5 text-right font-medium">Good</th>
                            <th class="px-3 py-2.5 text-right font-medium">Hold / NG</th>
                            <th class="px-3 py-2.5 text-right font-medium">% Hold/NG</th>
                            @foreach ($products as $prod)
                                <th class="px-3 py-2.5 text-left font-medium border-l border-slate-200">{{ $prod->code }} (T/G/H)</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($makerMatrix as $row)
                            <tr class="hover:bg-slate-50">
                                <td class="px-3 py-2.5">
                                    <a href="{{ route('dashboard', ['maker_id' => $row['maker_id'] ?? 'unassigned']) }}"
                                       class="font-medium text-indigo-600 hover:underline">
                                        {{ $row['maker_name'] }}
                                    </a>
                                    <div class="text-[11px] text-slate-400">{{ $row['maker_code'] }} · {{ $row['category'] }}</div>
                                </td>
                                <td class="px-3 py-2.5 text-right font-semibold tabular-nums">{{ number_format($row['total']) }}</td>
                                <td class="px-3 py-2.5 text-right text-sky-700 tabular-nums">{{ number_format($row['available']) }}</td>
                                <td class="px-3 py-2.5 text-right text-emerald-700 tabular-nums">{{ number_format($row['good']) }}</td>
                                <td class="px-3 py-2.5 text-right text-rose-700 tabular-nums">{{ number_format($row['hold']) }}</td>
                                <td class="px-3 py-2.5 text-right font-semibold {{ $row['hold_pct'] > 0 ? 'text-rose-600' : 'text-slate-500' }} tabular-nums">
                                    {{ number_format($row['hold_pct'], 1) }}%
                                </td>
                                @foreach ($products as $prod)
                                    @php $cell = $row['by_product'][(string) $prod->id] ?? null; @endphp
                                    <td class="px-3 py-2.5 border-l border-slate-100 tabular-nums">
                                        @if ($cell)
                                            <span class="text-sky-700">{{ $cell['available'] }}</span> /
                                            <span class="text-emerald-700">{{ $cell['good'] }}</span> /
                                            <span class="text-rose-700">{{ $cell['hold'] }}</span>
                                            <span class="text-[11px] text-slate-400">({{ $cell['hold_pct'] }}%)</span>
                                        @else
                                            <span class="text-slate-300">—</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ 6 + $products->count() }}" class="px-4 py-8 text-center text-slate-400">Belum ada data unit part.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <!-- Modal Pengecualian Edit Maker/Shift 1 SN -->
    <div x-show="editUnit !== null" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
        <div class="bg-white rounded-xl max-w-md w-full p-5 space-y-4 shadow-xl" @click.away="editUnit = null">
            <div class="flex items-center justify-between">
                <h3 class="font-semibold text-slate-900 text-sm">Edit Maker &amp; Shift: <span class="font-mono" x-text="editUnit?.sn"></span></h3>
                <button type="button" @click="editUnit = null" class="text-slate-400 hover:text-slate-700 text-sm cursor-pointer">✕</button>
            </div>
            <form :action="'{{ url('/admin/part-units') }}/' + (editUnit?.id || '')" method="POST" class="space-y-3">
                @csrf
                @method('PATCH')
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Maker</label>
                    <select name="maker_id" x-model="editUnit.maker_id"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
                        <option value="">-- Belum Ada Maker --</option>
                        @foreach ($makers as $maker)
                            <option value="{{ $maker->id }}">{{ $maker->code }} · {{ $maker->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Shift</label>
                    <select name="shift_id" x-model="editUnit.shift_id"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
                        <option value="">-- Pilih Shift --</option>
                        @foreach ($shifts as $shift)
                            <option value="{{ $shift->id }}">{{ $shift->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Tanggal Produksi</label>
                    <input type="date" name="production_date" x-model="editUnit.production_date"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="editUnit = null" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs text-slate-600 cursor-pointer">Batal</button>
                    <button type="submit" class="rounded-lg bg-slate-900 px-4 py-1.5 text-xs font-medium text-white hover:bg-slate-800 cursor-pointer">Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
