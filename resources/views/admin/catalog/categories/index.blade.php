@extends('admin.layouts.app')

@section('title', 'Kategori Katalog')
@section('eyebrow', 'Katalog')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <a href="{{ route('admin.catalog.products.index') }}" class="text-xs font-medium text-slate-500 hover:text-navy-900">&larr; Kembali ke katalog</a>
            <h2 class="mt-1 text-xl font-semibold text-navy-950">Kategori katalog</h2>
            <p class="mt-1 text-sm text-slate-500">Kelompokkan produk kostum, seragam, dan atribut paskibra.</p>
        </div>
        @can('catalog.manage')
            <a href="{{ route('admin.catalog.categories.create') }}" class="inline-flex items-center justify-center rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">Tambah kategori</a>
        @endcan
    </div>

    <div class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Nama</th>
                        <th class="px-4 py-3">Slug</th>
                        <th class="px-4 py-3">Tipe</th>
                        <th class="px-4 py-3 text-center">Urutan</th>
                        <th class="px-4 py-3 text-center">Produk</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($categories as $category)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-5 py-3 font-semibold text-navy-950">{{ $category->name }}</td>
                            <td class="px-4 py-3 text-slate-500">{{ $category->slug }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $category->type->label() }}</td>
                            <td class="px-4 py-3 text-center text-slate-600">{{ $category->sort }}</td>
                            <td class="px-4 py-3 text-center text-slate-600">{{ $category->products_count }}</td>
                            <td class="px-4 py-3">
                                @if ($category->is_active)
                                    <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-[10px] font-semibold text-emerald-700">Aktif</span>
                                @else
                                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-semibold text-slate-500">Nonaktif</span>
                                @endif
                            </td>
                            <td class="px-5 py-3">
                                @can('catalog.manage')
                                    <div class="flex items-center justify-end gap-2">
                                        <a href="{{ route('admin.catalog.categories.edit', $category) }}" class="rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs font-medium text-slate-600 hover:border-navy-200 hover:text-navy-900">Edit</a>
                                        <form method="POST" action="{{ route('admin.catalog.categories.destroy', $category) }}" onsubmit="return confirm('Hapus kategori ini?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="rounded-lg border border-red-200 px-2.5 py-1.5 text-xs font-medium text-brand-600 hover:bg-red-50">Hapus</button>
                                        </form>
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-10 text-center text-sm text-slate-400">Belum ada kategori.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-6">
        {{ $categories->links() }}
    </div>
@endsection
