@extends('layouts.app')

@section('title', 'Master Maker — Gudang Part')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-900">Master Maker</h1>
        <p class="text-xs text-slate-500">Daftar pembuat internal maupun eksternal/vendor.</p>
    </div>

    <form action="{{ route('admin.makers.store') }}" method="POST"
          class="bg-white border border-slate-200 rounded-xl p-4 grid grid-cols-1 sm:grid-cols-5 gap-3 items-end">
        @csrf
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Kode Maker</label>
            <input type="text" name="code" required placeholder="MKR-01"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs uppercase">
        </div>
        <div class="sm:col-span-2">
            <label class="block text-xs font-medium text-slate-600 mb-1">Nama Maker</label>
            <input type="text" name="name" required placeholder="Line Internal A"
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Kategori</label>
            <select name="category" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs">
                <option value="internal">Internal</option>
                <option value="external">External</option>
            </select>
        </div>
        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-medium text-white hover:bg-slate-800 cursor-pointer">
            Tambah Maker
        </button>
    </form>

    <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-3 py-2.5 text-left font-medium">Kode</th>
                        <th class="px-3 py-2.5 text-left font-medium">Nama</th>
                        <th class="px-3 py-2.5 text-left font-medium">Kategori</th>
                        <th class="px-3 py-2.5 text-left font-medium">Status</th>
                        <th class="px-3 py-2.5 text-right font-medium">Unit / Komponen</th>
                        <th class="px-3 py-2.5 text-right font-medium">Simpan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($makers as $maker)
                        <form action="{{ route('admin.makers.update', $maker) }}" method="POST">
                            @csrf
                            @method('PUT')
                            <tr>
                                <td class="px-3 py-2">
                                    <input type="text" name="code" value="{{ $maker->code }}" class="w-28 rounded border border-slate-300 px-2 py-1 font-mono text-xs">
                                </td>
                                <td class="px-3 py-2">
                                    <input type="text" name="name" value="{{ $maker->name }}" class="w-full min-w-[160px] rounded border border-slate-300 px-2 py-1 text-xs">
                                </td>
                                <td class="px-3 py-2">
                                    <select name="category" class="rounded border border-slate-300 bg-white px-2 py-1 text-xs">
                                        <option value="internal" @selected($maker->category === 'internal')>Internal</option>
                                        <option value="external" @selected($maker->category === 'external')>External</option>
                                    </select>
                                </td>
                                <td class="px-3 py-2">
                                    <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                        <input type="checkbox" name="is_active" value="1" @checked($maker->is_active) class="rounded border-slate-300">
                                        <span>Aktif</span>
                                    </label>
                                </td>
                                <td class="px-3 py-2 text-right tabular-nums text-slate-600">
                                    {{ number_format($maker->part_units_count) }} / {{ number_format($maker->part_unit_components_count) }}
                                </td>
                                <td class="px-3 py-2 text-right">
                                    <button type="submit" class="rounded bg-slate-900 px-3 py-1 text-xs text-white hover:bg-slate-800 cursor-pointer">Update</button>
                                </td>
                            </tr>
                        </form>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-6 text-center text-slate-400">Belum ada data maker.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
