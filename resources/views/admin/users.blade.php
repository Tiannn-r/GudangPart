@extends('layouts.app')

@section('title', 'Manajemen User - Admin Gudang Part')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-page-title text-ink-primary">Manajemen User</h1>
        <x-button variant="secondary" size="sm" :href="route('admin.index')">
            Kembali
        </x-button>
    </div>

    {{-- Tambah User Baru --}}
    <x-card>
        <x-section-header title="Tambah User" tone="brand" class="mb-4">
            <x-slot:icon>
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M18 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0ZM3 19.235v-.11a6.375 6.375 0 0 1 12.75 0v.109A12.318 12.318 0 0 1 9.374 21c-2.331 0-4.512-.645-6.374-1.766Z" />
                </svg>
            </x-slot:icon>
        </x-section-header>

        <form method="POST" action="{{ route('admin.users.store') }}" class="grid grid-cols-1 items-end gap-3 sm:grid-cols-12">
            @csrf
            <div class="sm:col-span-3">
                <label class="mb-1.5 block text-label text-ink-primary">Nama</label>
                <x-input size="sm" type="text" name="name" required placeholder="Nama lengkap" />
            </div>
            <div class="sm:col-span-4">
                <label class="mb-1.5 block text-label text-ink-primary">Email</label>
                <x-input size="sm" type="email" name="email" required placeholder="Email" />
            </div>
            <div class="sm:col-span-3">
                <label class="mb-1.5 block text-label text-ink-primary">Kata Sandi</label>
                <x-input size="sm" type="password" name="password" required placeholder="Min. 6 karakter" />
            </div>
            <div class="sm:col-span-2">
                <x-button type="submit" variant="primary" size="sm" class="w-full">
                    Tambah
                </x-button>
            </div>
        </form>
    </x-card>

    {{-- Tabel Daftar User --}}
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

    <x-table>
        <x-slot:head>
            <tr>
                <th class="px-4 py-3">Nama</th>
                <th class="px-4 py-3">Email</th>
                <th class="px-4 py-3">Ganti Sandi</th>
                <th class="px-4 py-3 text-right">Aksi</th>
            </tr>
        </x-slot:head>

        @foreach ($users as $u)
            <tr class="transition-colors hover:bg-surface-page">
                <td class="px-4 py-3">
                    <x-input size="sm"
                             type="text"
                             form="user-update-{{ $u->id }}"
                             name="name"
                             :value="$u->name"
                             required
                             aria-label="Nama {{ $u->email }}" />
                </td>
                <td class="px-4 py-3">
                    <x-input size="sm"
                             type="email"
                             form="user-update-{{ $u->id }}"
                             name="email"
                             :value="$u->email"
                             required
                             aria-label="Email {{ $u->email }}" />
                </td>
                <td class="px-4 py-3">
                    <x-input size="sm"
                             type="password"
                             form="user-update-{{ $u->id }}"
                             name="password"
                             placeholder="Kosongkan jika tetap"
                             aria-label="Kata sandi baru {{ $u->email }}" />
                </td>
                <td class="whitespace-nowrap px-4 py-3 text-right">
                    <div class="inline-flex items-center gap-2">
                        <x-button type="submit" variant="secondary" size="sm" form="user-update-{{ $u->id }}">
                            Simpan
                        </x-button>
                        @if (auth()->id() !== $u->id)
                            <x-button type="submit" variant="danger" size="sm" form="user-delete-{{ $u->id }}">
                                Hapus
                            </x-button>
                        @endif
                    </div>
                </td>
            </tr>
        @endforeach
    </x-table>
</div>
@endsection
