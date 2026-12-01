@extends('layouts.app')

@section('title', 'Katalog Part & Resep Gabungan — Gudang Part')

@section('content')
<div class="space-y-6" x-data="{ newRole: 'main', newComposite: false }">
    <div>
        <h1 class="text-xl font-semibold text-slate-900">Katalog Part &amp; Resep Gabungan</h1>
        <p class="text-xs text-slate-500">Kelola part utama (`main`), sub-komponen (`component`), dan resep part gabungan.</p>
    </div>

    <form action="{{ route('admin.parts.store') }}" method="POST"
          class="bg-white border border-slate-200 rounded-xl p-4 space-y-4">
        @csrf
        <div class="grid grid-cols-1 sm:grid-cols-5 gap-3 items-end">
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Kode Part</label>
                <input type="text" name="part_code" required placeholder="20" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-xs font-medium text-slate-600 mb-1">Nama Part</label>
                <input type="text" name="name" required placeholder="Part 20" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-600 mb-1">Peran</label>
                <select name="role" x-model="newRole" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs">
                    <option value="main">Main (Utama)</option>
                    <option value="component">Component (Penyusun)</option>
                </select>
            </div>
            <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-medium text-white hover:bg-slate-800 cursor-pointer">
                Tambah Part
            </button>
        </div>

        <div x-show="newRole === 'main'" class="space-y-2">
            <label class="inline-flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                <input type="checkbox" name="is_composite" value="1" x-model="newComposite" class="rounded border-slate-300">
                <span>Part Gabungan (`is_composite = true`)</span>
            </label>
            <div x-show="newComposite" class="flex flex-wrap gap-3 pt-1">
                @foreach ($componentParts as $cp)
                    <label class="inline-flex items-center gap-1.5 text-xs bg-slate-50 border border-slate-200 rounded px-2.5 py-1 cursor-pointer">
                        <input type="checkbox" name="component_ids[]" value="{{ $cp->id }}" class="rounded border-slate-300">
                        <span>Part {{ $cp->part_code }} ({{ $cp->name }})</span>
                    </label>
                @endforeach
            </div>
        </div>
    </form>

    <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-3 py-2.5 text-left font-medium">Kode</th>
                        <th class="px-3 py-2.5 text-left font-medium">Nama</th>
                        <th class="px-3 py-2.5 text-left font-medium">Peran</th>
                        <th class="px-3 py-2.5 text-left font-medium">Gabungan &amp; Resep Komponen</th>
                        <th class="px-3 py-2.5 text-right font-medium">Total Unit</th>
                        <th class="px-3 py-2.5 text-right font-medium">Simpan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($parts as $part)
                        @php $linkedIds = $part->compositions->pluck('component_part_id')->all(); @endphp
                        <form action="{{ route('admin.parts.update', $part) }}" method="POST">
                            @csrf
                            @method('PUT')
                            <tr>
                                <td class="px-3 py-2 align-top">
                                    <input type="text" name="part_code" value="{{ $part->part_code }}" class="w-20 rounded border border-slate-300 px-2 py-1 font-mono text-xs">
                                </td>
                                <td class="px-3 py-2 align-top">
                                    <input type="text" name="name" value="{{ $part->name }}" class="w-40 rounded border border-slate-300 px-2 py-1 text-xs">
                                </td>
                                <td class="px-3 py-2 align-top">
                                    <select name="role" class="rounded border border-slate-300 bg-white px-2 py-1 text-xs">
                                        <option value="main" @selected($part->role === 'main')>main</option>
                                        <option value="component" @selected($part->role === 'component')>component</option>
                                    </select>
                                </td>
                                <td class="px-3 py-2 align-top space-y-1.5">
                                    @if ($part->role === 'main')
                                        <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                            <input type="checkbox" name="is_composite" value="1" @checked($part->is_composite) class="rounded border-slate-300">
                                            <span>Gabungan</span>
                                        </label>
                                        <div class="flex flex-wrap gap-2">
                                            @foreach ($componentParts as $cp)
                                                <label class="inline-flex items-center gap-1 text-[11px] bg-slate-50 border border-slate-200 rounded px-2 py-0.5 cursor-pointer">
                                                    <input type="checkbox" name="component_ids[]" value="{{ $cp->id }}" @checked(in_array($cp->id, $linkedIds)) class="rounded border-slate-300">
                                                    <span>P{{ $cp->part_code }}</span>
                                                </label>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="text-slate-400">Komponen penyusun</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2 align-top text-right tabular-nums text-slate-600">
                                    {{ number_format($part->part_units_count) }}
                                </td>
                                <td class="px-3 py-2 align-top text-right">
                                    <button type="submit" class="rounded bg-slate-900 px-3 py-1 text-xs text-white hover:bg-slate-800 cursor-pointer">Update</button>
                                </td>
                            </tr>
                        </form>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
