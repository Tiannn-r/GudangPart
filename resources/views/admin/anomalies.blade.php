@extends('layouts.app')

@section('title', 'Anomali & Sinkronisasi FA - Gudang Part')

@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-page-title text-ink-primary">Anomali &amp; Riwayat Sinkronisasi FA</h1>
        <x-button variant="secondary" size="sm" :href="route('admin.index')">
            Kembali
        </x-button>
    </div>

    {{-- Daftar Anomali --}}
    <section class="space-y-3">
        <x-section-header title="Anomali Status FA" tone="brand">
            <x-slot:icon>
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0 3.75h.008v.008H12v-.008ZM10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z" />
                </svg>
            </x-slot:icon>
        </x-section-header>

        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Produk</th>
                    <th class="px-4 py-3">SN / Part</th>
                    <th class="px-4 py-3">Alasan</th>
                    <th class="px-4 py-3">Data Raw</th>
                    <th class="px-4 py-3 text-right">Aksi</th>
                </tr>
            </x-slot:head>

            @forelse ($anomalies as $anom)
                <tr class="transition-colors hover:bg-surface-page">
                    <td class="whitespace-nowrap px-4 py-3.5 text-label font-semibold text-ink-primary">{{ $anom->product?->code }}</td>
                    <td class="whitespace-nowrap px-4 py-3.5 font-mono text-label text-ink-primary">
                        {{ $anom->sn }}
                        <span class="block text-caption text-ink-secondary">Part {{ $anom->part_type }}</span>
                    </td>
                    <td class="px-4 py-3.5 text-label text-danger-700">{{ $anom->reason }}</td>
                    <td class="max-w-xs truncate px-4 py-3.5 font-mono text-caption text-ink-secondary">
                        {{ json_encode($anom->source_state) }}
                    </td>
                    <td class="whitespace-nowrap px-4 py-3.5 text-right">
                        @if ($anom->resolved_at)
                            <x-badge kind="status" value="success" dot>Selesai</x-badge>
                        @else
                            <form method="POST" action="{{ route('admin.anomalies.resolve', $anom) }}">
                                @csrf
                                <x-button type="submit" variant="secondary" size="sm">
                                    Selesaikan
                                </x-button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="px-4 py-10 text-center text-body text-ink-secondary">Tidak ada anomali FA.</td>
                </tr>
            @endforelse

            @if ($anomalies->hasPages())
                <x-slot:footer>
                    {{ $anomalies->links() }}
                </x-slot:footer>
            @endif
        </x-table>
    </section>

    {{-- Riwayat Sinkronisasi FA --}}
    <section class="space-y-3">
        <x-section-header title="Riwayat Sinkronisasi FA" tone="info">
            <x-slot:icon>
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 1 1-2.64-6.36M21 3v6h-6" />
                </svg>
            </x-slot:icon>
        </x-section-header>

        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Waktu</th>
                    <th class="px-4 py-3">Produk / Mode</th>
                    <th class="px-4 py-3">Hasil</th>
                    <th class="px-4 py-3">Durasi</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Catatan</th>
                </tr>
            </x-slot:head>

            @forelse ($syncRuns as $run)
                <tr class="transition-colors hover:bg-surface-page">
                    <td class="whitespace-nowrap px-4 py-3.5 text-label text-ink-primary">{{ $run->started_at?->timezone('Asia/Jakarta')->format('d/m H:i:s') }}</td>
                    <td class="whitespace-nowrap px-4 py-3.5 text-label text-ink-primary">{{ $run->product?->code }} · {{ $run->mode }} ({{ $run->trigger_type }})</td>
                    <td class="whitespace-nowrap px-4 py-3.5 text-label tabular-nums text-ink-secondary">{{ $run->rows_read }} baca · {{ $run->rows_created }} baru · {{ $run->rows_updated }} ubah</td>
                    <td class="whitespace-nowrap px-4 py-3.5 text-label tabular-nums text-ink-secondary">{{ $run->duration_ms }} ms</td>
                    <td class="whitespace-nowrap px-4 py-3.5">
                        <x-badge kind="status" :value="$run->status === 'success' ? 'success' : 'danger'" dot>
                            {{ $run->status }}
                        </x-badge>
                    </td>
                    <td class="max-w-sm truncate px-4 py-3.5 text-caption text-ink-secondary">{{ $run->message }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="px-4 py-10 text-center text-body text-ink-secondary">Belum ada riwayat sinkronisasi.</td>
                </tr>
            @endforelse
        </x-table>
    </section>
</div>
@endsection
