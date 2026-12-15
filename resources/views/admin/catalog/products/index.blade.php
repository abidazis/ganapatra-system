@extends('admin.layouts.app')

@section('title', 'Katalog Produk')
@section('eyebrow', 'Katalog')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-xl font-semibold text-navy-950">Produk katalog</h2>
            <p class="mt-1 text-sm text-slate-500">Kelola produk, gambar, varian, dan stok yang tampil di landing page.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('catalog.manage')
                <a href="{{ route('admin.catalog.categories.index') }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-navy-200 hover:text-navy-900">
                    Kategori
                </a>
                <a href="{{ route('admin.catalog.products.create') }}" class="inline-flex items-center justify-center rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-navy-800">
                    Tambah produk
                </a>
            @endcan
        </div>
    </div>

    <form method="GET" action="{{ route('admin.catalog.products.index') }}" class="mt-6 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-4">
        <input type="search" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="Cari nama, slug, atau SKU"
               class="rounded-xl border-slate-200 text-sm text-slate-800 placeholder:text-slate-400 focus:border-navy-500 focus:ring-navy-500">
        <select name="category_id" class="rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
            <option value="">Semua kategori</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected((string) $filters['category_id'] === (string) $category->id)>{{ $category->name }}</option>
            @endforeach
        </select>
        <select name="status" class="rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
            <option value="">Semua status</option>
            <option value="published" @selected($filters['status'] === 'published')>Terbit</option>
            <option value="draft" @selected($filters['status'] === 'draft')>Draft</option>
        </select>
        <div class="flex gap-2">
            <button type="submit" class="inline-flex flex-1 items-center justify-center rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">Filter</button>
            <a href="{{ route('admin.catalog.products.index') }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">Reset</a>
        </div>
    </form>

    <div class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Produk</th>
                        <th class="px-4 py-3">Kategori</th>
                        <th class="px-4 py-3 text-right">Harga / hari</th>
                        <th class="px-4 py-3 text-center">Varian</th>
                        <th class="px-4 py-3 text-right">Stok</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($products as $product)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-3">
                                    <div class="h-12 w-12 shrink-0 overflow-hidden rounded-xl border border-slate-200 bg-slate-100">
                                        @if ($product->thumbnailThumbUrl())
                                            <img src="{{ $product->thumbnailThumbUrl() }}" alt="{{ $product->name }}" class="h-full w-full object-cover">
                                        @else
                                            <div class="flex h-full w-full items-center justify-center text-xs font-bold text-slate-400">G</div>
                                        @endif
                                    </div>
                                    <div class="min-w-0">
                                        <p class="truncate font-semibold text-navy-950">{{ $product->name }}</p>
                                        <p class="truncate text-xs text-slate-400">{{ $product->slug }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ $product->category?->name ?? '-' }}</td>
                            <td class="px-4 py-3 text-right font-medium text-navy-950">{{ rupiah($product->price_per_day) }}</td>
                            <td class="px-4 py-3 text-center text-slate-600">{{ $product->variants_count }}</td>
                            <td class="px-4 py-3 text-right text-slate-600">{{ (int) ($product->stock_total ?? 0) }}</td>
                            <td class="px-4 py-3">
                                @if ($product->is_published)
                                    <span class="inline-flex rounded-full bg-emerald-50 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide text-emerald-700">Terbit</span>
                                @else
                                    <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide text-slate-500">Draft</span>
                                @endif
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex items-center justify-end gap-2">
                                    <a href="{{ route('admin.catalog.products.show', $product) }}" class="rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs font-medium text-slate-600 hover:border-navy-200 hover:text-navy-900">Lihat</a>
                                    @can('catalog.manage')
                                        <a href="{{ route('admin.catalog.products.edit', $product) }}" class="rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs font-medium text-slate-600 hover:border-navy-200 hover:text-navy-900">Edit</a>
                                        <form method="POST" action="{{ route('admin.catalog.products.destroy', $product) }}" onsubmit="return confirm('Hapus produk ini? Gambar produk akan dihapus permanen.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="rounded-lg border border-red-200 px-2.5 py-1.5 text-xs font-medium text-brand-600 hover:bg-red-50">Hapus</button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-10 text-center text-sm text-slate-400">Belum ada produk yang sesuai.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-6">
        {{ $products->links() }}
    </div>
@endsection
