@extends('layouts.app')

@section('title', 'Anomali & Sinkronisasi FA - Gudang Part')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <h1 class="text-lg font-semibold text-slate-900">Anomali &amp; Riwayat Sinkronisasi FA</h1>
        <a href="{{ route('admin.index') }}" class="rounded border border-slate-300 bg-white px-3 py-1.5 text-xs font-medium text-slate-700 hover:bg-slate-50">
            Kembali
        </a>
    </div>

    {{-- Daftar Anomali --}}
    <section class="overflow-hidden rounded-lg border border-slate-200 bg-white">
        <div class="border-b border-slate-200 px-4 py-3">
            <h2 class="text-sm font-semibold text-slate-900">Anomali Status FA</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                <thead class="bg-slate-50 font-medium text-slate-600">
                    <tr>
                        <th class="px-3 py-2.5">Produk</th>
                        <th class="px-3 py-2.5">SN / Part</th>
                        <th class="px-3 py-2.5">Alasan</th>
                        <th class="px-3 py-2.5">Data Raw</th>
                        <th class="px-3 py-2.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse ($anomalies as $anom)
                        <tr>
                            <td class="whitespace-nowrap px-3 py-2.5 font-medium">{{ $anom->product?->code }}</td>
                            <td class="whitespace-nowrap px-3 py-2.5 font-mono">
                                {{ $anom->sn }}
                                <span class="block text-[11px] text-slate-400">Part {{ $anom->part_type }}</span>
                            </td>
                            <td class="px-3 py-2.5 text-red-700">{{ $anom->reason }}</td>
                            <td class="max-w-xs truncate px-3 py-2.5 font-mono text-[11px] text-slate-500">
                                {{ json_encode($anom->source_state) }}
                            </td>
                            <td class="whitespace-nowrap px-3 py-2.5 text-right">
                                @if ($anom->resolved_at)
                                    <span class="rounded border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[11px] text-emerald-700">Selesai</span>
                                @else
                                    <form method="POST" action="{{ route('admin.anomalies.resolve', $anom) }}">
                                        @csrf
                                        <button type="submit" class="cursor-pointer rounded border border-slate-300 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">
                                            Selesaikan
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-6 text-center text-slate-500">Tidak ada anomali FA.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($anomalies->hasPages())
            <div class="border-t border-slate-200 px-4 py-3">{{ $anomalies->links() }}</div>
        @endif
    </section>

    {{-- Riwayat Sinkronisasi FA --}}
    <section class="overflow-hidden rounded-lg border border-slate-200 bg-white">
        <div class="border-b border-slate-200 px-4 py-3">
            <h2 class="text-sm font-semibold text-slate-900">Riwayat Sinkronisasi FA</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-xs">
                <thead class="bg-slate-50 font-medium text-slate-600">
                    <tr>
                        <th class="px-3 py-2.5">Waktu</th>
                        <th class="px-3 py-2.5">Produk / Mode</th>
                        <th class="px-3 py-2.5">Hasil</th>
                        <th class="px-3 py-2.5">Durasi</th>
                        <th class="px-3 py-2.5">Status</th>
                        <th class="px-3 py-2.5">Catatan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @forelse ($syncRuns as $run)
                        <tr>
                            <td class="whitespace-nowrap px-3 py-2.5">{{ $run->started_at?->timezone('Asia/Jakarta')->format('d/m H:i:s') }}</td>
                            <td class="whitespace-nowrap px-3 py-2.5">{{ $run->product?->code }} · {{ $run->mode }} ({{ $run->trigger_type }})</td>
                            <td class="whitespace-nowrap px-3 py-2.5 tabular-nums">{{ $run->rows_read }} baca · {{ $run->rows_created }} baru · {{ $run->rows_updated }} ubah</td>
                            <td class="whitespace-nowrap px-3 py-2.5 tabular-nums">{{ $run->duration_ms }} ms</td>
                            <td class="whitespace-nowrap px-3 py-2.5">
                                <span class="rounded border px-1.5 py-0.5 text-[11px] font-medium {{ $run->status === 'success' ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-red-200 bg-red-50 text-red-700' }}">
                                    {{ $run->status }}
                                </span>
                            </td>
                            <td class="max-w-sm truncate px-3 py-2.5 text-slate-600">{{ $run->message }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-6 text-center text-slate-500">Belum ada riwayat sinkronisasi.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
