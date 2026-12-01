@extends('layouts.app')

@section('title', 'Master Shift — Gudang Part')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-900">Master Shift</h1>
        <p class="text-xs text-slate-500">Pengaturan jam kerja shift termasuk shift lintas hari.</p>
    </div>

    <form action="{{ route('admin.shifts.store') }}" method="POST"
          class="bg-white border border-slate-200 rounded-xl p-4 grid grid-cols-2 sm:grid-cols-6 gap-3 items-end">
        @csrf
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Kode Shift</label>
            <input type="text" name="code" required placeholder="SHIFT_4" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs uppercase">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Nama Shift</label>
            <input type="text" name="name" required placeholder="Shift 4" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Jam Mulai</label>
            <input type="time" name="start_time" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
        </div>
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Jam Selesai</label>
            <input type="time" name="end_time" required class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
        </div>
        <label class="inline-flex items-center gap-2 text-xs text-slate-700 pb-2 cursor-pointer">
            <input type="checkbox" name="crosses_midnight" value="1" class="rounded border-slate-300">
            <span>Lintas Hari</span>
        </label>
        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-medium text-white hover:bg-slate-800 cursor-pointer">
            Tambah Shift
        </button>
    </form>

    <div class="bg-white border border-slate-200 rounded-xl overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-3 py-2.5 text-left font-medium">Kode</th>
                        <th class="px-3 py-2.5 text-left font-medium">Nama</th>
                        <th class="px-3 py-2.5 text-left font-medium">Mulai</th>
                        <th class="px-3 py-2.5 text-left font-medium">Selesai</th>
                        <th class="px-3 py-2.5 text-left font-medium">Lintas Hari</th>
                        <th class="px-3 py-2.5 text-left font-medium">Aktif</th>
                        <th class="px-3 py-2.5 text-right font-medium">Simpan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($shifts as $shift)
                        <form action="{{ route('admin.shifts.update', $shift) }}" method="POST">
                            @csrf
                            @method('PUT')
                            <tr>
                                <td class="px-3 py-2">
                                    <input type="text" name="code" value="{{ $shift->code }}" class="w-28 rounded border border-slate-300 px-2 py-1 font-mono text-xs">
                                </td>
                                <td class="px-3 py-2">
                                    <input type="text" name="name" value="{{ $shift->name }}" class="w-28 rounded border border-slate-300 px-2 py-1 text-xs">
                                </td>
                                <td class="px-3 py-2">
                                    <input type="time" name="start_time" value="{{ substr($shift->start_time, 0, 5) }}" class="rounded border border-slate-300 px-2 py-1 text-xs">
                                </td>
                                <td class="px-3 py-2">
                                    <input type="time" name="end_time" value="{{ substr($shift->end_time, 0, 5) }}" class="rounded border border-slate-300 px-2 py-1 text-xs">
                                </td>
                                <td class="px-3 py-2">
                                    <input type="checkbox" name="crosses_midnight" value="1" @checked($shift->crosses_midnight) class="rounded border-slate-300">
                                </td>
                                <td class="px-3 py-2">
                                    <input type="checkbox" name="is_active" value="1" @checked($shift->is_active) class="rounded border-slate-300">
                                </td>
                                <td class="px-3 py-2 text-right">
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
