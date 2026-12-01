@extends('layouts.app')

@section('title', 'Produk & API Token Sanctum — Gudang Part')

@section('content')
<div class="space-y-6">
    <div>
        <h1 class="text-xl font-semibold text-slate-900">Produk &amp; API Token</h1>
        <p class="text-xs text-slate-500">Kelola produk Final Assy (P9, S01, dst.) beserta token Sanctum masing-masing.</p>
    </div>

    @if (session('generated_token'))
        @php $tok = session('generated_token'); @endphp
        <div class="rounded-xl border border-emerald-300 bg-emerald-50 p-4 space-y-2">
            <div class="text-xs font-semibold text-emerald-900">
                Token baru untuk {{ $tok['product_code'] }} ({{ $tok['token_name'] }}) — salin sekarang, hanya ditampilkan 1 kali:
            </div>
            <div class="rounded bg-white border border-emerald-200 px-3 py-2 font-mono text-xs text-slate-900 select-all break-all">
                {{ $tok['plain_text'] }}
            </div>
        </div>
    @endif

    <form action="{{ route('admin.products.store') }}" method="POST"
          class="bg-white border border-slate-200 rounded-xl p-4 grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
        @csrf
        <div>
            <label class="block text-xs font-medium text-slate-600 mb-1">Kode Produk</label>
            <input type="text" name="code" required placeholder="S01" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs uppercase">
        </div>
        <div class="sm:col-span-2">
            <label class="block text-xs font-medium text-slate-600 mb-1">Nama Produk</label>
            <input type="text" name="name" required placeholder="Final Assy S01" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">
        </div>
        <button type="submit" class="rounded-lg bg-slate-900 px-4 py-2 text-xs font-medium text-white hover:bg-slate-800 cursor-pointer">
            Tambah Produk
        </button>
    </form>

    <div class="space-y-4">
        @foreach ($products as $product)
            <div class="bg-white border border-slate-200 rounded-xl p-4 space-y-4">
                <form action="{{ route('admin.products.update', $product) }}" method="POST"
                      class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-3">
                    @csrf
                    @method('PUT')
                    <div class="flex flex-wrap items-center gap-2">
                        <input type="text" name="code" value="{{ $product->code }}" class="w-24 rounded border border-slate-300 px-2 py-1 font-mono text-xs font-semibold">
                        <input type="text" name="name" value="{{ $product->name }}" class="w-56 rounded border border-slate-300 px-2 py-1 text-xs">
                        <label class="inline-flex items-center gap-1.5 text-xs cursor-pointer">
                            <input type="checkbox" name="is_active" value="1" @checked($product->is_active) class="rounded border-slate-300">
                            <span>Aktif</span>
                        </label>
                        <button type="submit" class="rounded bg-slate-900 px-3 py-1 text-xs text-white hover:bg-slate-800 cursor-pointer">Simpan</button>
                    </div>
                    <div class="text-xs text-slate-500">
                        {{ number_format($product->allocated_part_units_count) }} unit · {{ number_format($product->assembled_sets_count) }} set
                    </div>
                </form>

                <div class="space-y-2">
                    <form action="{{ route('admin.products.tokens.store', $product) }}" method="POST" class="flex flex-wrap items-center gap-2">
                        @csrf
                        <input type="text" name="token_name" required placeholder="Nama token (mis. p9-production)"
                               class="rounded border border-slate-300 px-2.5 py-1.5 text-xs w-60">
                        <button type="submit" class="rounded bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-700 cursor-pointer">
                            Buat API Token
                        </button>
                    </form>

                    @if ($product->tokens->isNotEmpty())
                        <div class="divide-y divide-slate-100 border border-slate-200 rounded-lg text-xs">
                            @foreach ($product->tokens as $token)
                                <div class="px-3 py-2 flex items-center justify-between gap-2">
                                    <div>
                                        <span class="font-medium text-slate-800">{{ $token->name }}</span>
                                        <span class="text-slate-400 ml-2">
                                            Dibuat {{ $token->created_at?->format('d M Y H:i') }}
                                            · Terakhir dipakai: {{ $token->last_used_at?->diffForHumans() ?? 'Belum pernah' }}
                                        </span>
                                    </div>
                                    <form action="{{ route('admin.products.tokens.destroy', [$product, $token->id]) }}" method="POST">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-rose-600 hover:underline cursor-pointer">Cabut</button>
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection
