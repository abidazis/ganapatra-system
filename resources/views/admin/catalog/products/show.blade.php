@extends('admin.layouts.app')

@section('title', 'Detail Produk')
@section('eyebrow', 'Katalog')

@section('content')
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <a href="{{ route('admin.catalog.products.index') }}" class="text-xs font-medium text-slate-500 hover:text-navy-900">&larr; Kembali ke katalog</a>
            <h2 class="mt-1 text-xl font-semibold text-navy-950">{{ $product->name }}</h2>
            <p class="mt-1 text-xs text-slate-400">{{ $product->category?->name ?? '-' }} · {{ $product->slug }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('landing.product', $product->slug) }}" target="_blank" rel="noopener" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:border-navy-200 hover:text-navy-900">Lihat di landing</a>
            @can('catalog.manage')
                <a href="{{ route('admin.catalog.products.edit', $product) }}" class="inline-flex items-center justify-center rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">Edit produk</a>
            @endcan
        </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm lg:col-span-2">
            <div class="flex items-start justify-between gap-4">
                <h3 class="text-sm font-semibold text-navy-950">Informasi produk</h3>
                @if ($product->is_published)
                    <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide text-emerald-700">Terbit</span>
                @else
                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500">Draft</span>
                @endif
            </div>
            <dl class="mt-5 grid gap-4 sm:grid-cols-3">
                <div>
                    <dt class="text-xs text-slate-400">Harga / hari</dt>
                    <dd class="mt-1 text-sm font-semibold text-navy-950">{{ rupiah($product->price_per_day) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-400">Deposit</dt>
                    <dd class="mt-1 text-sm font-semibold text-navy-950">{{ rupiah($product->deposit) }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-400">Denda / hari / unit</dt>
                    <dd class="mt-1 text-sm font-semibold text-navy-950">{{ rupiah($product->late_fee_per_day) }}</dd>
                </div>
            </dl>
            @if ($product->description)
                <div class="mt-5 border-t border-slate-100 pt-5 text-sm leading-relaxed text-slate-600 whitespace-pre-line">{{ $product->description }}</div>
            @endif
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h3 class="text-sm font-semibold text-navy-950">Gambar</h3>
            @if ($product->images->isEmpty())
                <p class="mt-4 text-sm text-slate-400">Belum ada gambar.</p>
            @else
                <div class="mt-4 grid grid-cols-2 gap-3">
                    @foreach ($product->images as $image)
                        <img src="{{ $image->thumbUrl() }}" alt="{{ $product->name }} {{ $loop->iteration }}" class="aspect-square w-full rounded-xl border border-slate-200 object-cover">
                    @endforeach
                </div>
            @endif
        </section>
    </div>

    <section class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="border-b border-slate-100 px-6 py-4">
            <h3 class="text-sm font-semibold text-navy-950">Varian &amp; stok</h3>
            <p class="mt-1 text-xs text-slate-500">Stok tidak boleh diturunkan di bawah jumlah yang sudah dipesan pada hari mana pun mulai hari ini.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-6 py-3">Ukuran / Warna</th>
                        <th class="px-4 py-3">SKU</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Stok</th>
                        @can('catalog.stock.manage')
                            <th class="px-6 py-3 text-right">Ubah stok</th>
                        @endcan
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($product->variants as $variant)
                        <tr>
                            <td class="px-6 py-3 text-slate-700">{{ collect([$variant->size, $variant->color])->filter()->implode(' / ') ?: '-' }}</td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-500">{{ $variant->sku }}</td>
                            <td class="px-4 py-3">
                                @if ($variant->is_active)
                                    <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-[10px] font-semibold text-emerald-700">Aktif</span>
                                @else
                                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-semibold text-slate-500">Nonaktif</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right font-semibold text-navy-950">{{ $variant->stock_total }}</td>
                            @can('catalog.stock.manage')
                                <td class="px-6 py-3">
                                    <form method="POST" action="{{ route('admin.catalog.variants.stock.update', $variant) }}" class="flex items-center justify-end gap-2">
                                        @csrf
                                        @method('PATCH')
                                        <input type="number" name="stock_total" required min="0" max="100000" value="{{ $variant->stock_total }}"
                                               class="w-24 rounded-lg border-slate-200 px-2.5 py-1.5 text-sm">
                                        <button type="submit" class="rounded-lg bg-navy-950 px-3 py-1.5 text-xs font-semibold text-white hover:bg-navy-800">Simpan</button>
                                    </form>
                                </td>
                            @endcan
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-8 text-center text-sm text-slate-400">Belum ada varian.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
