@extends('landing.layouts.app')

@section('title', 'Katalog Penyewaan — '.($companyName ?? 'Ganapatra'))
@section('meta_description', 'Katalog sewa kostum, seragam, dan atribut paskibra Ganapatra. Cek ketersediaan untuk tanggal acara Anda dan ajukan sewa dengan mudah.')

@section('content')
    <section class="border-b border-navy-100 bg-white/60">
        <div class="mx-auto max-w-6xl px-4 py-10 sm:px-6 lg:py-14">
            <p class="text-[11px] font-semibold uppercase tracking-[0.24em] text-gold-600">Katalog</p>
            <h1 class="mt-3 text-3xl font-semibold tracking-tight text-navy-950 sm:text-4xl">Kostum, seragam &amp; atribut paskibra</h1>
            <p class="mt-3 max-w-2xl text-sm leading-relaxed text-slate-600">Pilih tanggal acara untuk melihat produk yang masih tersedia, atau cari berdasarkan nama dan kategori.</p>

            <form method="GET" action="{{ route('landing.catalog') }}" class="mt-8 grid gap-4 rounded-2xl border border-navy-100 bg-white p-5 shadow-sm lg:grid-cols-12 lg:items-end">
                <div class="lg:col-span-4">
                    <label for="q" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Cari produk</label>
                    <input id="q" name="q" type="search" value="{{ $filters['q'] }}" maxlength="100" placeholder="Nama produk atau SKU"
                           class="mt-2 w-full rounded-xl border border-navy-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 placeholder:text-slate-400 focus:border-navy-500 focus:ring-navy-500">
                </div>
                <div class="lg:col-span-3">
                    <label for="category" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Kategori</label>
                    <select id="category" name="category"
                            class="mt-2 w-full rounded-xl border border-navy-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                        <option value="">Semua kategori</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category->slug }}" @selected($filters['category'] === $category->slug)>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="lg:col-span-2">
                    <label for="start_date" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Acara mulai</label>
                    <input id="start_date" name="start_date" type="date" value="{{ $filters['start_date'] }}" min="{{ now()->toDateString() }}"
                           class="mt-2 w-full rounded-xl border border-navy-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                </div>
                <div class="lg:col-span-2">
                    <label for="end_date" class="block text-xs font-semibold uppercase tracking-wide text-slate-500">Acara selesai</label>
                    <input id="end_date" name="end_date" type="date" value="{{ $filters['end_date'] }}" min="{{ $filters['start_date'] ?: now()->toDateString() }}"
                           class="mt-2 w-full rounded-xl border border-navy-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                </div>
                <div class="flex gap-2 lg:col-span-1">
                    <button type="submit" class="inline-flex w-full items-center justify-center rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-navy-800">
                        Filter
                    </button>
                </div>
                @if ($filters['q'] !== '' || $filters['category'] !== '' || $filters['start_date'] !== '' || $filters['end_date'] !== '')
                    <div class="lg:col-span-12">
                        <a href="{{ route('landing.catalog') }}" class="text-xs font-medium text-slate-500 underline hover:text-navy-900">Reset filter</a>
                    </div>
                @endif
            </form>

            @if ($errors->any())
                <div class="mt-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    {{ $errors->first() }}
                </div>
            @endif

            @if ($dateFilterApplied)
                <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                    Menampilkan produk yang tersedia untuk tanggal acara {{ \Carbon\Carbon::parse($filters['start_date'])->translatedFormat('d M Y') }} — {{ \Carbon\Carbon::parse($filters['end_date'])->translatedFormat('d M Y') }}. Barang dikirim sekitar H-{{ $rentalLeadDays }} dan dikembalikan maksimal H+{{ $rentalReturnDays }} setelah acara.
                </div>
            @endif
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-4 py-10 sm:px-6 lg:py-14">
        @if ($products->isEmpty())
            <div class="rounded-3xl border border-navy-100 bg-white p-10 text-center shadow-sm">
                <p class="text-lg font-semibold text-navy-950">Produk tidak ditemukan.</p>
                <p class="mt-2 text-sm text-slate-500">Coba ubah kata kunci, kategori, atau rentang tanggal.</p>
                <a href="{{ route('landing.catalog') }}" class="mt-5 inline-flex items-center justify-center rounded-xl bg-navy-950 px-5 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">Lihat semua produk</a>
            </div>
        @else
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($products as $product)
                    @include('landing.partials.product-card', ['product' => $product, 'dateFilterApplied' => $dateFilterApplied])
                @endforeach
            </div>

            <div class="mt-10">
                {{ $products->links() }}
            </div>
        @endif
    </section>
@endsection
