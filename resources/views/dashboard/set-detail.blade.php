@extends('layouts.app')

@section('title', 'Detail Set ' . ($set->primary_sn ?: $set->external_assembly_id) . ' — Gudang Part')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between gap-4">
        <div>
            <a href="{{ route('dashboard', ['tab' => 'sets']) }}" class="text-xs text-slate-500 hover:text-slate-900">← Kembali ke Daftar Set</a>
            <h1 class="text-xl font-semibold text-slate-900 mt-1">
                Set <span class="font-mono">{{ $set->primary_sn ?: ('Ext #' . $set->external_assembly_id) }}</span>
            </h1>
            <p class="text-xs text-slate-500">
                Produk {{ $set->product?->code }} · Tray <span class="font-mono">{{ $set->tray_code ?? '-' }}</span> · Set #{{ $set->set_number ?? '-' }}
                @if ($set->do_number)
                    · DO <span class="font-mono font-semibold text-slate-700">{{ $set->do_number }}</span>
                @endif
            </p>
        </div>
        <div class="flex flex-wrap gap-1.5 text-xs">
            <span class="px-2.5 py-1 rounded-md bg-white border border-slate-200">Assy: <strong>{{ $set->assy_status ?? '-' }}</strong></span>
            <span class="px-2.5 py-1 rounded-md bg-white border border-slate-200">TF1: <strong>{{ $set->tf1_status ?? '-' }}</strong></span>
            <span class="px-2.5 py-1 rounded-md bg-white border border-slate-200">QC: <strong>{{ $set->qc_status ?? '-' }}</strong></span>
            <span class="px-2.5 py-1 rounded-md bg-white border border-slate-200">WH: <strong>{{ $set->wh_status ?? '-' }}</strong></span>
        </div>
    </div>

    <!-- Pohon Part Aktif + Sub-Komponen -->
    <div class="bg-white border border-slate-200 rounded-xl p-5 space-y-4">
        <h2 class="font-semibold text-slate-900 text-sm">Part Aktif &amp; Komponen Penyusun</h2>
        <div class="space-y-3">
            @forelse ($set->activeParts as $link)
                @php $unit = $link->partUnit; @endphp
                <div class="rounded-lg border border-emerald-200 bg-emerald-50/40 p-4 space-y-3">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                        <div>
                            <span class="inline-flex px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[11px] font-semibold">ACTIVE</span>
                            <span class="ml-2 font-mono font-semibold text-slate-900">{{ $unit->serial_number }}</span>
                            <span class="text-xs text-slate-500 ml-1">Part {{ $unit->part?->part_code }} ({{ $unit->part?->name }})</span>
                        </div>
                        <div class="text-xs text-slate-700">
                            Maker: <strong>{{ $unit->maker?->name ?? 'Belum Ada Maker' }}</strong>
                            · Shift: <strong>{{ $unit->shift?->name ?? '-' }}</strong>
                            · Tgl: <strong>{{ $unit->production_date?->toDateString() ?? '-' }}</strong>
                            · Status: <strong>{{ $unit->status }}</strong>
                        </div>
                    </div>

                    @if ($unit->components->isNotEmpty())
                        <div class="pl-4 border-l-2 border-emerald-200 grid grid-cols-1 md:grid-cols-2 gap-2">
                            @foreach ($unit->components as $comp)
                                <div class="rounded-md bg-white border border-slate-200 px-3 py-2 text-xs">
                                    <div class="font-medium text-slate-900">
                                        Komponen Part {{ $comp->componentPart?->part_code }} ({{ $comp->componentPart?->name }})
                                    </div>
                                    <div class="text-slate-600 mt-0.5">
                                        Maker: <strong>{{ $comp->maker?->name ?? 'Belum Ada Maker' }}</strong>
                                        · {{ $comp->shift?->name ?? '-' }}
                                        · {{ $comp->production_date?->toDateString() ?? '-' }}
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @empty
                <p class="text-xs text-slate-400">Belum ada part aktif tertaut pada set ini.</p>
            @endforelse
        </div>
    </div>

    <!-- Riwayat Part yang Pernah Diganti (REPLACED) -->
    <div class="bg-white border border-slate-200 rounded-xl p-5 space-y-4">
        <h2 class="font-semibold text-slate-900 text-sm">Riwayat Penggantian Part (Rework / Replaced)</h2>
        @if ($set->replacedParts->isEmpty())
            <p class="text-xs text-slate-400">Tidak ada riwayat penggantian part pada set ini.</p>
        @else
            <div class="space-y-3">
                @foreach ($set->replacedParts as $oldLink)
                    @php $oldUnit = $oldLink->partUnit; @endphp
                    <div class="rounded-lg border border-amber-200 bg-amber-50/40 p-4 space-y-2">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs">
                            <div>
                                <span class="inline-flex px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[11px] font-semibold">REPLACED</span>
                                <span class="ml-2 font-mono font-semibold text-slate-900">{{ $oldUnit->serial_number }}</span>
                                <span class="text-slate-500 ml-1">Part {{ $oldUnit->part?->part_code }}</span>
                            </div>
                            <div class="text-slate-700">
                                Maker: <strong>{{ $oldUnit->maker?->name ?? 'Belum Ada Maker' }}</strong>
                                · {{ $oldUnit->shift?->name ?? '-' }}
                                · Status Akhir: <strong>{{ $oldUnit->status }}</strong>
                            </div>
                        </div>
                        <div class="text-xs text-amber-900">
                            Diganti pada: {{ $oldLink->replaced_at?->format('d M Y H:i') ?? '-' }}
                            @if ($oldLink->replace_reason)
                                · Alasan: <strong>{{ $oldLink->replace_reason }}</strong>
                            @endif
                        </div>
                        @if ($oldUnit->components->isNotEmpty())
                            <div class="pl-4 border-l-2 border-amber-200 flex flex-wrap gap-2">
                                @foreach ($oldUnit->components as $comp)
                                    <span class="px-2 py-1 rounded bg-white border border-slate-200 text-[11px] text-slate-700">
                                        Komponen P{{ $comp->componentPart?->part_code }}: {{ $comp->maker?->name ?? 'Belum Ada Maker' }} ({{ $comp->shift?->name ?? '-' }})
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endsection
