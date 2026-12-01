@extends('layouts.app')

@section('title', 'Manajemen User - Admin Gudang Part')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <h1 class="text-xl font-semibold tracking-tight text-slate-900">Manajemen User</h1>
        <a href="{{ route('admin.index') }}"
           class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50">
            Kembali
        </a>
    </div>

    {{-- Tambah User Baru --}}
    <section class="rounded-lg border border-slate-200 bg-white p-4">
        <h2 class="mb-3 text-base font-semibold text-slate-900">Tambah User</h2>
        <form method="POST" action="{{ route('admin.users.store') }}" class="grid grid-cols-1 gap-2 sm:grid-cols-12">
            @csrf
            <div class="sm:col-span-3">
                <input type="text"
                       name="name"
                       required
                       placeholder="Nama lengkap"
                       class="w-full rounded-md border border-slate-300 px-3 py-1.5 text-sm">
            </div>
            <div class="sm:col-span-4">
                <input type="email"
                       name="email"
                       required
                       placeholder="Email"
                       class="w-full rounded-md border border-slate-300 px-3 py-1.5 text-sm">
            </div>
            <div class="sm:col-span-3">
                <input type="password"
                       name="password"
                       required
                       placeholder="Kata sandi (min 6)"
                       class="w-full rounded-md border border-slate-300 px-3 py-1.5 text-sm">
            </div>
            <div class="sm:col-span-2">
                <button type="submit"
                        class="w-full cursor-pointer rounded-md bg-slate-900 px-3 py-1.5 text-sm font-medium text-white hover:bg-slate-800">
                    Tambah
                </button>
            </div>
        </form>
    </section>

    {{-- Tabel Daftar User --}}
    <section class="overflow-hidden rounded-lg border border-slate-200 bg-white">
        @foreach ($users as $u)
            <form id="user-update-{{ $u->id }}" method="POST" action="{{ route('admin.users.update', $u) }}">
                @csrf
                @method('PUT')
            </form>
            <form id="user-delete-{{ $u->id }}" method="POST" action="{{ route('admin.users.destroy', $u) }}">
                @csrf
                @method('DELETE')
            </form>
        @endforeach

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-left text-sm">
                <thead class="bg-slate-50 text-xs font-medium text-slate-600">
                    <tr>
                        <th class="min-w-[160px] px-3 py-2.5">Nama</th>
                        <th class="min-w-[200px] px-3 py-2.5">Email</th>
                        <th class="min-w-[160px] px-3 py-2.5">Ganti Sandi</th>
                        <th class="w-40 px-3 py-2.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 bg-white">
                    @foreach ($users as $u)
                        <tr class="hover:bg-slate-50">
                            <td class="px-3 py-2">
                                <input type="text"
                                       form="user-update-{{ $u->id }}"
                                       name="name"
                                       value="{{ $u->name }}"
                                       required
                                       aria-label="Nama {{ $u->email }}"
                                       class="w-full rounded border border-slate-200 px-2.5 py-1 text-sm text-slate-900">
                            </td>
                            <td class="px-3 py-2">
                                <input type="email"
                                       form="user-update-{{ $u->id }}"
                                       name="email"
                                       value="{{ $u->email }}"
                                       required
                                       aria-label="Email {{ $u->email }}"
                                       class="w-full rounded border border-slate-200 px-2.5 py-1 text-sm text-slate-800">
                            </td>
                            <td class="px-3 py-2">
                                <input type="password"
                                       form="user-update-{{ $u->id }}"
                                       name="password"
                                       placeholder="Kosongkan jika tetap"
                                       aria-label="Kata sandi baru {{ $u->email }}"
                                       class="w-full rounded border border-slate-200 px-2.5 py-1 text-xs text-slate-700">
                            </td>
                            <td class="px-3 py-2 text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="submit"
                                            form="user-update-{{ $u->id }}"
                                            class="cursor-pointer rounded border border-slate-300 bg-white px-2.5 py-1 text-xs font-medium text-slate-700 hover:bg-slate-100">
                                        Simpan
                                    </button>
                                    @if (auth()->id() !== $u->id)
                                        <button type="submit"
                                                form="user-delete-{{ $u->id }}"
                                                class="cursor-pointer rounded border border-red-200 px-2.5 py-1 text-xs font-medium text-red-600 hover:bg-red-50">
                                            Hapus
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
