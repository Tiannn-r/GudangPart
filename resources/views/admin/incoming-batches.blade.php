@extends('layouts.app')

@section('title', 'Input Stok per Shift — Gudang Part')

@section('content')
@php
    $partMeta = $mainParts->mapWithKeys(fn ($p) => [
        (string) $p->id => [
            'is_composite' => (bool) $p->is_composite,
            'components' => $p->componentParts->map(fn ($c) => [
                'id' => $c->id,
                'part_code' => $c->part_code,
                'name' => $c->name,
            ])->values()->all(),
        ],
    ]);
    $shiftIdByCode = $shifts->pluck('id', 'code');
    $defaultShiftId = $shiftIdByCode[$shiftContext['recommended_shift_code']] ?? ($shifts->first()?->id ?? '');
@endphp

<div class="space-y-6"
     x-data='{
        selectedPartId: "{{ old("part_id", $mainParts->first()?->id ?? "") }}",
        selectedShiftId: "{{ old("shift_id", $defaultShiftId) }}",
        productionDate: "{{ old("production_date", $shiftContext["recommended_production_date"]) }}",
        overlapConfirmed: {{ $shiftContext["is_overlap"] ? "false" : "true" }},
        parts: @json($partMeta),
        shiftIdByCode: @json($shiftIdByCode),
        get activePart() { return this.parts[String(this.selectedPartId)] || { is_composite: false, components: [] }; },
        pickCandidate(code, date) {
            if (this.shiftIdByCode[code]) {
                this.selectedShiftId = String(this.shiftIdByCode[code]);
            }
            this.productionDate = date;
            this.overlapConfirmed = true;
        }
     }'>

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
        <div>
            <h1 class="text-xl font-semibold text-slate-900">Input Stok per Shift</h1>
            <p class="text-xs text-slate-500">Catat batch SN masuk beserta maker &amp; shift (otomatis mendeteksi komponen part gabungan).</p>
        </div>
    </div>

    @if (session('batch_result'))
        @php $res = session('batch_result'); @endphp
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-xs space-y-1">
            <div class="font-semibold text-emerald-900">
                Batch <span class="font-mono">{{ $res['batch_code'] }}</span> tersimpan ({{ $res['created_count'] }} unit · Tgl Kerja: {{ $res['production_date'] }})
            </div>
            @if (!empty($res['duplicate_sns']))
                <div class="text-amber-800">
                    {{ count($res['duplicate_sns']) }} SN dilewati karena sudah terdaftar:
                    <span class="font-mono">{{ implode(', ', array_slice($res['duplicate_sns'], 0, 10)) }}</span>
                </div>
            @endif
        </div>
    @endif

    @if ($shiftContext['is_overlap'])
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 space-y-3">
            <div class="text-xs font-semibold text-amber-900">
                {{ $shiftContext['overlap_message'] }}
            </div>
            <div class="flex flex-wrap gap-2">
                @foreach ($shiftContext['candidates'] as $candidate)
                    <button type="button"
                            @click="pickCandidate('{{ $candidate['shift_code'] }}', '{{ $candidate['production_date'] }}')"
                            :class="selectedShiftId == '{{ $shiftIdByCode[$candidate['shift_code']] ?? '' }}' && productionDate == '{{ $candidate['production_date'] }}' && overlapConfirmed
                                ? 'bg-amber-700 text-white border-amber-700'
                                : 'bg-white text-amber-900 border-amber-300 hover:bg-amber-100'"
                            class="rounded-lg border px-3 py-1.5 text-xs font-medium cursor-pointer transition">
                        {{ $candidate['label'] }}
                    </button>
                @endforeach
            </div>
        </div>
    @endif

    <form action="{{ route('admin.incoming-batches.store') }}" method="POST"
          class="bg-white border border-slate-200 rounded-xl p-5 space-y-5">
        @csrf

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Jenis Part</label>
                <select name="part_id" x-model="selectedPartId" required
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                    @foreach ($mainParts as $part)
                        <option value="{{ $part->id }}">
                            Part {{ $part->part_code }} — {{ $part->name }}{{ $part->is_composite ? ' (Gabungan)' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Shift Produksi</label>
                <select name="shift_id" x-model="selectedShiftId" required @change="overlapConfirmed = true"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                    @foreach ($shifts as $shift)
                        <option value="{{ $shift->id }}">{{ $shift->name }} ({{ substr($shift->start_time, 0, 5) }}–{{ substr($shift->end_time, 0, 5) }})</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Tanggal Produksi (Manual / Auto)</label>
                <input type="date" name="production_date" x-model="productionDate"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm">
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Maker Default Batch</label>
                <select name="default_maker_id"
                        class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm">
                    <option value="">-- Belum Ada Maker --</option>
                    @foreach ($makers as $maker)
                        <option value="{{ $maker->id }}" @selected((string) old('default_maker_id') === (string) $maker->id)>
                            {{ $maker->code }} · {{ $maker->name }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <!-- Sub-Komponen Otomatis jika Part Gabungan -->
        <template x-if="activePart.is_composite && activePart.components.length > 0">
            <div class="rounded-lg border border-indigo-200 bg-indigo-50/50 p-4 space-y-3">
                <div class="text-xs font-semibold text-indigo-900">
                    Metadata Komponen Penyusun Part Gabungan
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <template x-for="comp in activePart.components" :key="comp.id">
                        <div class="rounded-lg bg-white border border-indigo-100 p-3 space-y-2">
                            <div class="text-xs font-semibold text-slate-900" x-text="'Komponen Part ' + comp.part_code + ' — ' + comp.name"></div>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <div>
                                    <label class="block text-[11px] text-slate-500 mb-0.5">Maker</label>
                                    <select :name="'components[' + comp.id + '][maker_id]'"
                                            class="w-full rounded border border-slate-300 px-2 py-1.5 text-xs">
                                        <option value="">-- Belum Ada --</option>
                                        @foreach ($makers as $maker)
                                            <option value="{{ $maker->id }}">{{ $maker->code }} · {{ $maker->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[11px] text-slate-500 mb-0.5">Shift</label>
                                    <select :name="'components[' + comp.id + '][shift_id]'"
                                            class="w-full rounded border border-slate-300 px-2 py-1.5 text-xs">
                                        <option value="">Ikuti Shift Utama</option>
                                        @foreach ($shifts as $shift)
                                            <option value="{{ $shift->id }}">{{ $shift->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[11px] text-slate-500 mb-0.5">Tgl Produksi</label>
                                    <input type="date" :name="'components[' + comp.id + '][production_date]'"
                                           class="w-full rounded border border-slate-300 px-2 py-1.5 text-xs">
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </template>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div class="lg:col-span-2">
                <label class="block text-xs font-medium text-slate-600 mb-1">Daftar Serial Number (1 baris / koma / titik-koma per SN)</label>
                <textarea name="serial_numbers" rows="5" required placeholder="Contoh:&#10;P15-20261201-001&#10;P15-20261201-002"
                          class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs font-mono focus:border-slate-900 focus:outline-none">{{ old('serial_numbers') }}</textarea>
            </div>
            <div class="space-y-3">
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Dicatat Oleh</label>
                    <input type="text" name="created_by" value="{{ old('created_by', 'admin') }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-600 mb-1">Catatan</label>
                    <textarea name="notes" rows="2" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">{{ old('notes') }}</textarea>
                </div>
            </div>
        </div>

        <div class="flex items-center justify-between pt-2">
            <span class="text-xs text-amber-700" x-show="!overlapConfirmed">Konfirmasi pilihan shift overlap di atas atau pilih shift secara manual.</span>
            <button type="submit"
                    :disabled="!overlapConfirmed"
                    :class="!overlapConfirmed ? 'opacity-50 cursor-not-allowed' : 'hover:bg-slate-800 cursor-pointer'"
                    class="ml-auto rounded-lg bg-slate-900 px-5 py-2 text-sm font-medium text-white">
                Simpan Batch Stok
            </button>
        </div>
    </form>

    <!-- Riwayat Batch Terbaru -->
    <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
        <div class="px-4 py-3 border-b border-slate-200 text-sm font-semibold text-slate-900">Riwayat Batch Masuk Terbaru</div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-3 py-2 text-left font-medium">Kode Batch</th>
                        <th class="px-3 py-2 text-left font-medium">Part</th>
                        <th class="px-3 py-2 text-left font-medium">Tgl Kerja &amp; Shift</th>
                        <th class="px-3 py-2 text-left font-medium">Maker Default</th>
                        <th class="px-3 py-2 text-right font-medium">Jumlah Unit</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($recentBatches as $batch)
                        <tr>
                            <td class="px-3 py-2 font-mono text-slate-900">{{ $batch->batch_code }}</td>
                            <td class="px-3 py-2">Part {{ $batch->part?->part_code }} · {{ $batch->part?->name }}</td>
                            <td class="px-3 py-2">{{ $batch->production_date?->toDateString() }} · {{ $batch->shift?->name }}</td>
                            <td class="px-3 py-2">{{ $batch->defaultMaker?->name ?? 'Belum Ada Maker' }}</td>
                            <td class="px-3 py-2 text-right font-semibold">{{ number_format($batch->part_units_count) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-6 text-center text-slate-400">Belum ada batch masuk.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="px-4 py-2.5 border-t border-slate-200 bg-slate-50">
            {{ $recentBatches->links() }}
        </div>
    </div>
</div>
@endsection
