@extends('layouts.app')

@section('title', 'Bulk Update Maker & Shift — Gudang Part')

@section('content')
<div class="space-y-6" x-data="{ onlyEmpty: true }">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold text-slate-900">Bulk Update Maker & Shift</h1>
            <p class="text-sm text-slate-500">Unduh part tanpa maker, isi kolom CSV, lalu unggah ulang per batch.</p>
        </div>
        <div class="flex items-center gap-3">
            <div class="bg-white border border-slate-200 rounded-lg px-4 py-2 text-right">
                <div class="text-xs text-slate-500">Belum Ada Maker</div>
                <div class="text-lg font-semibold text-amber-600">{{ number_format($missingCount) }}</div>
            </div>
            <div class="bg-white border border-slate-200 rounded-lg px-4 py-2 text-right">
                <div class="text-xs text-slate-500">Total Unit</div>
                <div class="text-lg font-semibold text-slate-900">{{ number_format($totalUnits) }}</div>
            </div>
        </div>
    </div>

    @if ($errors->any())
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
            <ul class="list-disc pl-4 space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (session('bulk_summary'))
        @php $summary = session('bulk_summary'); @endphp
        <div class="rounded-lg border {{ empty($summary['errors']) ? 'border-emerald-200 bg-emerald-50' : 'border-amber-200 bg-amber-50' }} p-4 space-y-3">
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm">
                <div>
                    <span class="text-slate-500 block text-xs">Baris Dibaca</span>
                    <span class="font-semibold text-slate-900">{{ number_format($summary['processed_rows']) }}</span>
                </div>
                <div>
                    <span class="text-slate-500 block text-xs">Unit Diperbarui</span>
                    <span class="font-semibold text-emerald-700">{{ number_format($summary['updated_units']) }}</span>
                </div>
                <div>
                    <span class="text-slate-500 block text-xs">Sub-Komponen Diperbarui</span>
                    <span class="font-semibold text-indigo-700">{{ number_format($summary['updated_components']) }}</span>
                </div>
                <div>
                    <span class="text-slate-500 block text-xs">Dilewati</span>
                    <span class="font-semibold text-slate-700">{{ number_format($summary['skipped_rows']) }}</span>
                </div>
            </div>
            @if (!empty($summary['errors']))
                <div class="border-t border-amber-200 pt-2">
                    <div class="text-xs font-medium text-amber-800 mb-1">Catatan Error (maks. 50):</div>
                    <ul class="text-xs text-amber-800 space-y-0.5 max-h-40 overflow-y-auto">
                        @foreach ($summary['errors'] as $err)
                            <li>• {{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Download CSV Part Tanpa Maker -->
        <div class="bg-white border border-slate-200 rounded-xl p-5 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold text-slate-900">1. Unduh Daftar Part Tanpa Maker</h2>
                <span class="text-xs px-2 py-0.5 rounded bg-slate-100 text-slate-600">Streamed CSV</span>
            </div>
            <form action="{{ route('admin.bulk-maker.download') }}" method="GET" class="space-y-4">
                <div>
                    <label for="part_code" class="block text-xs font-medium text-slate-600 mb-1">Filter Jenis Part</label>
                    <select id="part_code" name="part_code"
                            class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        <option value="">Semua Part Utama</option>
                        @foreach ($parts as $part)
                            <option value="{{ $part->part_code }}">
                                Part {{ $part->part_code }} — {{ $part->name }}{{ $part->is_composite ? ' (Gabungan)' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <button type="submit"
                        class="w-full sm:w-auto inline-flex items-center justify-center rounded-lg bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800 cursor-pointer">
                    Unduh CSV
                </button>
            </form>
        </div>

        <!-- Upload CSV Chunked -->
        <div class="bg-white border border-slate-200 rounded-xl p-5 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold text-slate-900">2. Unggah CSV Maker & Shift</h2>
                <span class="text-xs px-2 py-0.5 rounded bg-slate-100 text-slate-600">Chunk 500 Baris</span>
            </div>
            <form action="{{ route('admin.bulk-maker.upload') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div>
                    <label for="csv_file" class="block text-xs font-medium text-slate-600 mb-1">File CSV (`.csv` / `.txt`)</label>
                    <input id="csv_file" name="csv_file" type="file" accept=".csv,.txt" required
                           class="w-full text-sm text-slate-700 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-xs file:font-medium file:text-slate-700 hover:file:bg-slate-200">
                </div>
                <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                    <input type="checkbox" name="only_empty_maker" value="1" x-model="onlyEmpty"
                           class="rounded border-slate-300 text-slate-900 focus:ring-slate-900">
                    <span>Hanya isi unit yang belum punya maker (`maker_id IS NULL`)</span>
                </label>
                <div>
                    <button type="submit"
                            class="w-full sm:w-auto inline-flex items-center justify-center rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700 cursor-pointer">
                        Proses Import CSV
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Referensi Kode Maker & Shift -->
    <div class="bg-white border border-slate-200 rounded-xl p-5 grid grid-cols-1 md:grid-cols-2 gap-6 text-xs">
        <div>
            <h3 class="font-semibold text-slate-900 mb-2">Referensi Kode Maker Aktif</h3>
            @if ($makers->isEmpty())
                <p class="text-slate-400">Belum ada maker aktif.</p>
            @else
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($makers as $maker)
                        <span class="px-2 py-1 rounded bg-slate-100 text-slate-700">
                            <span class="font-mono font-semibold">{{ $maker->code }}</span> · {{ $maker->name }}
                        </span>
                    @endforeach
                </div>
            @endif
        </div>
        <div>
            <h3 class="font-semibold text-slate-900 mb-2">Referensi Kode Shift & Format Tanggal</h3>
            <div class="flex flex-wrap gap-1.5 mb-2">
                @foreach ($shifts as $shift)
                    <span class="px-2 py-1 rounded bg-slate-100 text-slate-700">
                        <span class="font-mono font-semibold">{{ $shift->code }}</span> · {{ $shift->name }}
                    </span>
                @endforeach
            </div>
            <p class="text-slate-500">Format `production_date`: <span class="font-mono">YYYY-MM-DD</span> (contoh: <span class="font-mono">2026-12-01</span>).</p>
        </div>
    </div>
</div>
@endsection
