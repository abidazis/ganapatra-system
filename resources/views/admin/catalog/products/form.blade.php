@extends('admin.layouts.app')

@section('title', $product->exists ? 'Edit Produk' : 'Tambah Produk')
@section('eyebrow', 'Katalog')

@section('content')
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <a href="{{ route('admin.catalog.products.index') }}" class="text-xs font-medium text-slate-500 hover:text-navy-900">&larr; Kembali ke katalog</a>
            <h2 class="mt-1 text-xl font-semibold text-navy-950">{{ $product->exists ? 'Edit produk' : 'Tambah produk' }}</h2>
        </div>
        @if ($product->exists)
            <a href="{{ route('admin.catalog.products.show', $product) }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:border-navy-200 hover:text-navy-900">Lihat detail</a>
        @endif
    </div>

    <form method="POST" action="{{ $product->exists ? route('admin.catalog.products.update', $product) : route('admin.catalog.products.store') }}"
          class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        @if ($product->exists)
            @method('PUT')
        @endif

        <h3 class="text-sm font-semibold text-navy-950">Informasi produk</h3>

        <div class="mt-5 grid gap-5 sm:grid-cols-2">
            <div>
                <label for="name" class="block text-sm font-medium text-navy-800">Nama produk <span class="text-brand-600">*</span></label>
                <input id="name" name="name" type="text" required maxlength="150" value="{{ old('name', $product->name) }}"
                       class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="slug" class="block text-sm font-medium text-navy-800">Slug</label>
                <input id="slug" name="slug" type="text" maxlength="160" value="{{ old('slug', $product->slug) }}" placeholder="otomatis dari nama"
                       class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                <p class="mt-1 text-xs text-slate-400">Kosongkan untuk dibuat otomatis. Slug unik termasuk produk yang dihapus sementara.</p>
                @error('slug') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="category_id" class="block text-sm font-medium text-navy-800">Kategori <span class="text-brand-600">*</span></label>
                <select id="category_id" name="category_id" required class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                    <option value="">Pilih kategori</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected((string) old('category_id', $product->category_id) === (string) $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
                @error('category_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div class="flex items-end">
                <label class="inline-flex items-center gap-2.5 rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm text-slate-700">
                    <input type="hidden" name="is_published" value="0">
                    <input type="checkbox" name="is_published" value="1" @checked(old('is_published', $product->is_published)) class="rounded border-slate-300 text-navy-900 focus:ring-navy-500">
                    Terbitkan di landing page
                </label>
            </div>
        </div>

        <div class="mt-5">
            <label for="description" class="block text-sm font-medium text-navy-800">Deskripsi</label>
            <textarea id="description" name="description" rows="5" maxlength="5000"
                      class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">{{ old('description', $product->description) }}</textarea>
            @error('description') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
        </div>

        <div class="mt-5 grid gap-5 sm:grid-cols-3">
            <div>
                <label for="price_per_day" class="block text-sm font-medium text-navy-800">Harga per hari (Rp) <span class="text-brand-600">*</span></label>
                <input id="price_per_day" name="price_per_day" type="number" min="0" step="1" required value="{{ old('price_per_day', $product->price_per_day ?? 0) }}"
                       class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                @error('price_per_day') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="deposit" class="block text-sm font-medium text-navy-800">Deposit (Rp)</label>
                <input id="deposit" name="deposit" type="number" min="0" step="1" value="{{ old('deposit', $product->deposit ?? 0) }}"
                       class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                @error('deposit') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="late_fee_per_day" class="block text-sm font-medium text-navy-800">Denda / hari / unit (Rp)</label>
                <input id="late_fee_per_day" name="late_fee_per_day" type="number" min="0" step="1" value="{{ old('late_fee_per_day', $product->late_fee_per_day ?? 0) }}"
                       class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                @error('late_fee_per_day') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="mt-6 grid gap-5 border-t border-slate-100 pt-5 sm:grid-cols-2">
            <div>
                <label for="meta_title" class="block text-sm font-medium text-navy-800">Judul meta (SEO)</label>
                <input id="meta_title" name="meta_title" type="text" maxlength="255" value="{{ old('meta_title', $product->meta_title) }}"
                       class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                @error('meta_title') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="meta_description" class="block text-sm font-medium text-navy-800">Deskripsi meta (SEO)</label>
                <textarea id="meta_description" name="meta_description" rows="2" maxlength="1000"
                          class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">{{ old('meta_description', $product->meta_description) }}</textarea>
                @error('meta_description') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="mt-6 flex justify-end border-t border-slate-100 pt-5">
            <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-navy-950 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-navy-800">
                {{ $product->exists ? 'Simpan perubahan' : 'Buat produk' }}
            </button>
        </div>
    </form>

    @if ($product->exists)
        <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h3 class="text-sm font-semibold text-navy-950">Gambar produk</h3>
                    <p class="mt-1 text-xs text-slate-500">JPG, PNG, atau WebP, maksimal 2 MB per gambar, dimensi maksimal 5000×5000 px. Maksimal 8 gambar per unggahan.</p>
                </div>
            </div>

            <form method="POST" action="{{ route('admin.catalog.products.images.store', $product) }}" enctype="multipart/form-data" class="mt-5 flex flex-col gap-3 rounded-xl border border-dashed border-slate-300 p-4 sm:flex-row sm:items-center">
                @csrf
                <input type="file" name="images[]" multiple accept="image/jpeg,image/png,image/webp" required
                       class="block w-full text-sm text-slate-600 file:mr-4 file:rounded-lg file:border-0 file:bg-navy-950 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-navy-800">
                <button type="submit" class="inline-flex shrink-0 items-center justify-center rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">Unggah</button>
            </form>

            @if ($product->images->isEmpty())
                <p class="mt-4 text-sm text-slate-400">Belum ada gambar. Gambar pertama menjadi thumbnail produk.</p>
            @else
                <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($product->images as $image)
                        <div class="overflow-hidden rounded-xl border border-slate-200">
                            <img src="{{ $image->url() }}" alt="{{ $product->name }} {{ $loop->iteration }}" class="aspect-[4/3] w-full object-cover">
                            <div class="space-y-2 p-3">
                                <form method="POST" action="{{ route('admin.catalog.products.images.sort', [$product, $image]) }}" class="flex items-center gap-2">
                                    @csrf
                                    @method('PATCH')
                                    <label class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Urutan</label>
                                    <input type="number" name="sort" min="0" max="9999" value="{{ $image->sort }}" class="w-20 rounded-lg border-slate-200 px-2 py-1 text-xs">
                                    <button type="submit" class="rounded-lg bg-navy-950 px-2.5 py-1 text-xs font-semibold text-white hover:bg-navy-800">Simpan</button>
                                </form>
                                @if ($product->thumbnail_path === $image->path)
                                    <p class="text-[10px] font-semibold text-gold-600">Thumbnail aktif</p>
                                @endif
                                <form method="POST" action="{{ route('admin.catalog.products.images.destroy', [$product, $image]) }}" onsubmit="return confirm('Hapus gambar ini permanen?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-xs font-medium text-brand-600 hover:underline">Hapus gambar</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h3 class="text-sm font-semibold text-navy-950">Varian produk</h3>
            <p class="mt-1 text-xs text-slate-500">Atur ukuran, warna, SKU, dan stok. Varian yang sudah dipakai pada penyewaan tidak dapat dihapus permanen.</p>

            <div class="mt-5 grid gap-4 lg:grid-cols-2">
                @forelse ($product->variants as $variant)
                    <div class="rounded-xl border border-slate-200 p-4">
                        <form method="POST" action="{{ route('admin.catalog.variants.update', $variant) }}">
                            @csrf
                            @method('PUT')
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <label class="block text-xs font-medium text-slate-600">Ukuran</label>
                                    <input type="text" name="size" maxlength="50" value="{{ $variant->size }}" class="mt-1 w-full rounded-lg border-slate-200 px-3 py-2 text-sm">
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-600">Warna</label>
                                    <input type="text" name="color" maxlength="50" value="{{ $variant->color }}" class="mt-1 w-full rounded-lg border-slate-200 px-3 py-2 text-sm">
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-600">SKU</label>
                                    <input type="text" name="sku" required maxlength="100" value="{{ $variant->sku }}" class="mt-1 w-full rounded-lg border-slate-200 px-3 py-2 font-mono text-sm">
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-600">Total stok</label>
                                    <input type="number" name="stock_total" required min="0" max="100000" value="{{ $variant->stock_total }}" class="mt-1 w-full rounded-lg border-slate-200 px-3 py-2 text-sm">
                                </div>
                            </div>
                            <div class="mt-3 flex flex-wrap items-center justify-between gap-3">
                                <label class="inline-flex items-center gap-2 text-xs text-slate-600">
                                    <input type="hidden" name="is_active" value="0">
                                    <input type="checkbox" name="is_active" value="1" @checked($variant->is_active) class="rounded border-slate-300 text-navy-900 focus:ring-navy-500">
                                    Aktif
                                </label>
                                <button type="submit" class="rounded-lg bg-navy-950 px-3 py-1.5 text-xs font-semibold text-white hover:bg-navy-800">Simpan varian</button>
                            </div>
                        </form>
                        <form method="POST" action="{{ route('admin.catalog.variants.destroy', $variant) }}" class="mt-2 border-t border-slate-100 pt-2"
                              onsubmit="return confirm('Hapus varian ini? Jika sudah dipakai penyewaan, varian hanya akan dinonaktifkan.');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="text-xs font-medium text-brand-600 hover:underline">Hapus varian</button>
                        </form>
                    </div>
                @empty
                    <p class="text-sm text-slate-400">Belum ada varian.</p>
                @endforelse
            </div>

            <form method="POST" action="{{ route('admin.catalog.products.variants.store', $product) }}" class="mt-6 rounded-xl border border-dashed border-slate-300 p-4">
                @csrf
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Tambah varian baru</p>
                <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
                    <input type="text" name="size" maxlength="50" placeholder="Ukuran" class="rounded-lg border-slate-200 px-3 py-2 text-sm">
                    <input type="text" name="color" maxlength="50" placeholder="Warna" class="rounded-lg border-slate-200 px-3 py-2 text-sm">
                    <input type="text" name="sku" required maxlength="100" placeholder="SKU unik" class="rounded-lg border-slate-200 px-3 py-2 font-mono text-sm">
                    <input type="number" name="stock_total" required min="0" max="100000" placeholder="Stok" class="rounded-lg border-slate-200 px-3 py-2 text-sm">
                    <button type="submit" class="rounded-lg bg-navy-950 px-3 py-2 text-sm font-semibold text-white hover:bg-navy-800">Tambah</button>
                </div>
                <input type="hidden" name="is_active" value="1">
            </form>
        </section>
    @else
        <div class="mt-6 rounded-2xl border border-dashed border-slate-300 bg-white p-6 text-sm text-slate-500">
            Simpan produk terlebih dahulu untuk menambahkan gambar dan varian.
        </div>
    @endif
@endsection
