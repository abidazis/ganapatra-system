@extends('landing.layouts.app')

@section('title', $title.' — '.($companyName ?? 'Ganapatra'))
@section('meta_description', $metaDescription)
@if (! empty($ogImage))
    @section('og_image', $ogImage)
@endif

@section('content')
    @php
        $galleryImages = $product->images->map(fn ($image) => $image->url())->all();
        if ($galleryImages === [] && $product->thumbnailUrl()) {
            $galleryImages = [$product->thumbnailUrl()];
        }
        $availabilityUrl = route('api.products.availability', $product->slug);
        $initialVariants = $product->variants->map(fn ($variant) => [
            'id' => $variant->id,
            'size' => $variant->size,
            'color' => $variant->color,
            'sku' => $variant->sku,
            'stock_total' => (int) $variant->stock_total,
            'available' => (int) $variant->stock_total,
        ])->values()->all();
    @endphp

    <section class="border-b border-navy-100 bg-white/60">
        <div class="mx-auto max-w-6xl px-4 py-6 sm:px-6">
            <nav class="flex flex-wrap items-center gap-2 text-xs text-slate-500" aria-label="Breadcrumb">
                <a href="{{ route('landing.home') }}" class="hover:text-navy-900">Beranda</a>
                <span>/</span>
                <a href="{{ route('landing.catalog') }}" class="hover:text-navy-900">Katalog</a>
                <span>/</span>
                <span class="text-navy-900">{{ $product->name }}</span>
            </nav>
        </div>
    </section>

    <section class="mx-auto max-w-6xl px-4 py-10 sm:px-6 lg:py-14">
        <div class="grid gap-10 lg:grid-cols-[0.95fr_1.05fr]" x-data="{ activeImage: @js($galleryImages[0] ?? null) }">
            <div>
                <div class="overflow-hidden rounded-3xl border border-navy-100 bg-white">
                    @if ($galleryImages !== [])
                        <img :src="activeImage" src="{{ $galleryImages[0] }}" alt="{{ $product->name }}" class="aspect-[4/3] w-full object-cover">
                    @else
                        <div class="flex aspect-[4/3] w-full flex-col items-center justify-center gap-3 bg-gradient-to-br from-navy-900 via-navy-800 to-navy-950 text-center text-white">
                            <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-gold-400 text-xl font-bold text-navy-950">G</span>
                            <span class="text-xs font-semibold uppercase tracking-[0.22em] text-gold-300">Ganapatra</span>
                        </div>
                    @endif
                </div>

                @if (count($galleryImages) > 1)
                    <div class="mt-3 grid grid-cols-4 gap-3">
                        @foreach ($galleryImages as $imageUrl)
                            <button type="button" @click="activeImage = @js($imageUrl)"
                                    class="overflow-hidden rounded-xl border-2 bg-white transition"
                                    :class="activeImage === @js($imageUrl) ? 'border-gold-400' : 'border-transparent hover:border-navy-200'"
                                    aria-label="Lihat gambar {{ $loop->iteration }}">
                                <img src="{{ $imageUrl }}" alt="{{ $product->name }} {{ $loop->iteration }}" loading="lazy" class="aspect-square w-full object-cover">
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>

            <div>
                <p class="text-[11px] font-semibold uppercase tracking-[0.24em] text-gold-600">{{ $product->category?->name ?? 'Katalog' }}</p>
                <h1 class="mt-3 text-3xl font-semibold tracking-tight text-navy-950 sm:text-4xl">{{ $product->name }}</h1>

                <div class="mt-5 flex flex-wrap items-end gap-x-8 gap-y-3">
                    <div>
                        <p class="text-[10px] uppercase tracking-[0.18em] text-slate-400">{{ $pricingMode === 'per_day' ? 'Harga per hari' : 'Harga per paket' }}</p>
                        <p class="text-2xl font-semibold text-navy-950">{{ rupiah($product->price_per_day) }}<span class="text-sm font-normal text-slate-400"> {{ $pricingMode === 'per_day' ? '/ hari' : '/ paket' }}</span></p>
                    </div>
                    <div>
                        <p class="text-[10px] uppercase tracking-[0.18em] text-slate-400">Deposit</p>
                        <p class="text-base font-semibold text-navy-900">{{ rupiah($product->deposit) }}</p>
                    </div>
                    @if ($product->late_fee_per_day > 0)
                        <div>
                            <p class="text-[10px] uppercase tracking-[0.18em] text-slate-400">Denda keterlambatan</p>
                            <p class="text-base font-semibold text-navy-900">{{ rupiah($product->late_fee_per_day) }}<span class="text-xs font-normal text-slate-400"> / hari / unit</span></p>
                        </div>
                    @endif
                </div>

                @if ($product->description)
                    <div class="mt-6 whitespace-pre-line text-sm leading-relaxed text-slate-600">{{ $product->description }}</div>
                @endif

                <div class="mt-8 rounded-2xl border border-navy-100 bg-white p-5">
                    <div class="flex items-center justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-semibold text-navy-950">Ketersediaan untuk tanggal acara</h2>
                            <p class="mt-0.5 text-[11px] text-slate-500">Barang dikirim sekitar H-{{ $rentalLeadDays }} dan dikembalikan maksimal H+{{ $rentalReturnDays }} setelah acara.</p>
                        </div>
                        <div class="flex items-center gap-3 text-[10px] text-slate-500">
                            <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-emerald-400"></span> Tersedia</span>
                            <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-amber-400"></span> Terbatas</span>
                            <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full bg-rose-400"></span> Penuh</span>
                        </div>
                    </div>

                    <div x-data="availabilityCalendar({ availabilityUrl: @js($availabilityUrl), initialMonth: @js(now()->format('Y-m')) })" class="mt-4">
                        <div class="flex items-center justify-between">
                            <button type="button" @click="shiftMonth(-1)" class="rounded-lg border border-navy-200 px-2.5 py-1.5 text-xs font-semibold text-navy-800 hover:bg-navy-50" aria-label="Bulan sebelumnya">&larr;</button>
                            <p class="text-sm font-semibold text-navy-950" x-text="monthLabel()"></p>
                            <button type="button" @click="shiftMonth(1)" class="rounded-lg border border-navy-200 px-2.5 py-1.5 text-xs font-semibold text-navy-800 hover:bg-navy-50" aria-label="Bulan berikutnya">&rarr;</button>
                        </div>

                        <div class="mt-4 grid grid-cols-7 gap-1.5 text-center text-[10px] font-semibold uppercase tracking-wide text-slate-400">
                            @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $dayLabel)
                                <span>{{ $dayLabel }}</span>
                            @endforeach
                        </div>

                        <div class="mt-1.5 grid grid-cols-7 gap-1.5 text-center text-xs font-semibold">
                            <template x-for="(cell, index) in calendarCells()" :key="index">
                                <div>
                                    <template x-if="cell">
                                        <span class="flex aspect-square items-center justify-center rounded-lg"
                                              :class="statusClass(cell.status)"
                                              :title="`${cell.remaining} dari ${cell.total_stock} tersedia`"
                                              x-text="cell.dayNumber"></span>
                                    </template>
                                    <template x-if="!cell">
                                        <span class="flex aspect-square"></span>
                                    </template>
                                </div>
                            </template>
                        </div>

                        <p x-show="loading" x-cloak class="mt-3 text-xs text-slate-400">Memuat ketersediaan...</p>
                        <p x-show="error" x-cloak x-text="error" class="mt-3 text-xs text-rose-600"></p>
                    </div>
                </div>

                <div class="mt-6">
                    <h2 class="text-sm font-semibold text-navy-950">Pilih ukuran</h2>
                    <p class="mt-1 text-xs text-slate-500">Pilih tanggal acara pada formulir di bawah untuk melihat sisa stok per ukuran. Barang dikirim sekitar H-{{ $rentalLeadDays }} dan dikembalikan maksimal H+{{ $rentalReturnDays }} setelah acara.</p>
                    <div class="mt-3 overflow-hidden rounded-2xl border border-navy-100 bg-white">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th class="px-4 py-2.5">Ukuran / Warna</th>
                                    <th class="px-4 py-2.5">SKU</th>
                                    <th class="px-4 py-2.5 text-right">Stok</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse ($product->variants as $variant)
                                    <tr>
                                        <td class="px-4 py-2.5 text-slate-700">
                                            {{ collect([$variant->size, $variant->color])->filter()->implode(' / ') ?: '-' }}
                                        </td>
                                        <td class="px-4 py-2.5 font-mono text-xs text-slate-500">{{ $variant->sku }}</td>
                                        <td class="px-4 py-2.5 text-right font-semibold text-navy-950">{{ $variant->stock_total }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="px-4 py-4 text-center text-xs text-slate-400">Belum ada varian aktif.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="ajuan-sewa" class="border-t border-navy-100 bg-white/60">
        <div class="mx-auto grid max-w-6xl gap-8 px-4 py-12 sm:px-6 lg:grid-cols-[1.05fr_0.95fr] lg:py-16"
             x-data="productBooking({
                availabilityUrl: @js($availabilityUrl),
                productName: @js($product->name),
                whatsapp: @js($whatsapp),
                startDate: @js(old('start_date', '')),
                endDate: @js(old('end_date', '')),
                variants: @js($initialVariants),
             })">
            <div class="rounded-3xl border border-navy-100 bg-white p-6 shadow-sm sm:p-8">
                <p class="text-[11px] font-semibold uppercase tracking-[0.24em] text-gold-600">Ajuan sewa</p>
                <h2 class="mt-2 text-2xl font-semibold tracking-tight text-navy-950">Ajukan penyewaan {{ $product->name }}</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-600">Isi data singkat berikut. Tim kami akan menghubungi Anda untuk konfirmasi ketersediaan dan total biaya.</p>

                @if (session('success'))
                    <div class="mt-5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                        {{ session('success') }}
                    </div>
                @endif

                @if ($errors->any())
                    <div class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        <p class="font-semibold">Periksa kembali isian berikut:</p>
                        <ul class="mt-2 list-inside list-disc space-y-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('landing.booking-request.store') }}" class="mt-6 space-y-4">
                    @csrf
                    <input type="hidden" name="product_id" value="{{ $product->id }}">

                    <div class="hidden" aria-hidden="true">
                        <label for="website">Jangan diisi</label>
                        <input id="website" type="text" name="website" tabindex="-1" autocomplete="off" value="">
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="name" class="block text-sm font-medium text-navy-800">Nama lengkap <span class="text-brand-600">*</span></label>
                            <input id="name" name="name" type="text" required maxlength="100" value="{{ old('name') }}"
                                   class="mt-1.5 w-full rounded-xl border border-navy-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 placeholder:text-slate-400 focus:border-navy-500 focus:ring-navy-500">
                        </div>
                        <div>
                            <label for="phone" class="block text-sm font-medium text-navy-800">Nomor WhatsApp / telepon <span class="text-brand-600">*</span></label>
                            <input id="phone" name="phone" type="text" required maxlength="20" value="{{ old('phone') }}" placeholder="0812-3456-7890"
                                   class="mt-1.5 w-full rounded-xl border border-navy-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 placeholder:text-slate-400 focus:border-navy-500 focus:ring-navy-500">
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="start_date" class="block text-sm font-medium text-navy-800">Tanggal acara (mulai) <span class="text-brand-600">*</span></label>
                            <input id="start_date" name="start_date" type="date" required x-model="startDate" @change="checkRange()"
                                   min="{{ now()->toDateString() }}" value="{{ old('start_date') }}"
                                   class="mt-1.5 w-full rounded-xl border border-navy-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                        </div>
                        <div>
                            <label for="end_date" class="block text-sm font-medium text-navy-800">Tanggal acara (selesai) <span class="text-brand-600">*</span></label>
                            <input id="end_date" name="end_date" type="date" required x-model="endDate" @change="checkRange()"
                                   :min="startDate || '{{ now()->toDateString() }}'" value="{{ old('end_date') }}"
                                   class="mt-1.5 w-full rounded-xl border border-navy-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                        </div>
                    </div>
                    <p class="-mt-2 text-xs leading-relaxed text-slate-500">Barang dikirim sekitar H-{{ $rentalLeadDays }} dan dikembalikan maksimal H+{{ $rentalReturnDays }} setelah acara. Ketersediaan dihitung untuk masa sewa tersebut.</p>

                    <div class="rounded-2xl border border-navy-100 bg-navy-50/60 p-4">
                        <div class="flex items-center justify-between gap-3">
                            <p class="text-xs font-semibold text-navy-900" x-text="rangeChecked ? 'Sisa stok untuk tanggal terpilih' : 'Stok saat ini per ukuran'"></p>
                            <span x-show="rangeLoading" x-cloak class="text-[11px] text-slate-500">Memeriksa stok...</span>
                        </div>
                        <p x-show="rangeError" x-cloak x-text="rangeError" class="mt-2 text-xs text-rose-600"></p>
                        <div class="mt-3 overflow-x-auto">
                            <table class="min-w-full divide-y divide-slate-200 text-xs">
                                <thead class="text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                                    <tr>
                                        <th class="py-2 pr-3">Ukuran / Warna</th>
                                        <th class="px-3 py-2">SKU</th>
                                        <th class="px-3 py-2 text-right">Stok total</th>
                                        <th class="py-2 pl-3 text-right">Sisa</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-200">
                                    <template x-for="variant in variants" :key="variant.id">
                                        <tr>
                                            <td class="py-2 pr-3 font-medium text-navy-900" x-text="variantLabel(variant)"></td>
                                            <td class="px-3 py-2 font-mono text-slate-500" x-text="variant.sku"></td>
                                            <td class="px-3 py-2 text-right text-slate-600" x-text="variant.stock_total"></td>
                                            <td class="py-2 pl-3 text-right font-semibold" :class="variant.available > 0 ? 'text-emerald-700' : 'text-rose-600'" x-text="variant.available"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="qty_note" class="block text-sm font-medium text-navy-800">Jumlah &amp; ukuran yang dibutuhkan</label>
                            <input id="qty_note" name="qty_note" type="text" maxlength="100" x-model="qtyNote" value="{{ old('qty_note') }}" placeholder="Contoh: 10 pcs ukuran M"
                                   class="mt-1.5 w-full rounded-xl border border-navy-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 placeholder:text-slate-400 focus:border-navy-500 focus:ring-navy-500">
                        </div>
                        <div>
                            <label for="email" class="block text-sm font-medium text-navy-800">Email (opsional)</label>
                            <input id="email" name="email" type="email" maxlength="100" value="{{ old('email') }}"
                                   class="mt-1.5 w-full rounded-xl border border-navy-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 placeholder:text-slate-400 focus:border-navy-500 focus:ring-navy-500">
                        </div>
                    </div>

                    <div>
                        <label for="message" class="block text-sm font-medium text-navy-800">Pesan / catatan tambahan</label>
                        <textarea id="message" name="message" rows="3" maxlength="1000"
                                  class="mt-1.5 w-full rounded-xl border border-navy-200 bg-white px-3.5 py-2.5 text-sm text-slate-800 placeholder:text-slate-400 focus:border-navy-500 focus:ring-navy-500">{{ old('message') }}</textarea>
                    </div>

                    <div class="flex flex-col gap-3 pt-1 sm:flex-row">
                        <button type="submit" class="inline-flex items-center justify-center gap-2 rounded-xl bg-navy-950 px-6 py-3 text-sm font-semibold text-white transition hover:bg-navy-800">
                            Kirim ajuan sewa
                        </button>
                        @if (! empty($whatsapp))
                            <a :href="waLink" target="_blank" rel="noopener"
                               class="inline-flex items-center justify-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-6 py-3 text-sm font-semibold text-emerald-800 transition hover:bg-emerald-100">
                                Tanya via WhatsApp
                            </a>
                        @endif
                    </div>
                </form>
            </div>

            <aside class="space-y-4">
                <div class="rounded-3xl bg-navy-950 p-6 text-white sm:p-8">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.24em] text-gold-400">Ringkasan produk</p>
                    <h3 class="mt-3 text-xl font-semibold">{{ $product->name }}</h3>
                    <dl class="mt-5 space-y-3 text-sm">
                        <div class="flex items-center justify-between gap-4 border-b border-white/10 pb-3">
                            <dt class="text-navy-300">Kategori</dt>
                            <dd class="font-medium">{{ $product->category?->name ?? '-' }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 border-b border-white/10 pb-3">
                            <dt class="text-navy-300">{{ $pricingMode === 'per_day' ? 'Harga / hari' : 'Harga / paket' }}</dt>
                            <dd class="font-medium">{{ rupiah($product->price_per_day) }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 border-b border-white/10 pb-3">
                            <dt class="text-navy-300">Deposit</dt>
                            <dd class="font-medium">{{ rupiah($product->deposit) }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4">
                            <dt class="text-navy-300">Varian aktif</dt>
                            <dd class="font-medium">{{ $product->variants->count() }} pilihan</dd>
                        </div>
                    </dl>
                </div>

                <div class="rounded-3xl border border-navy-100 bg-white p-6 text-sm leading-relaxed text-slate-600">
                    <p class="font-semibold text-navy-950">Catatan penyewaan</p>
                    <ul class="mt-3 list-inside list-disc space-y-1.5">
                        <li>{{ $pricingMode === 'per_day' ? 'Harga dihitung per hari selama tanggal acara.' : 'Harga dihitung per paket penyewaan.' }}</li>
                        <li>Barang dikirim sekitar H-{{ $rentalLeadDays }} dan dikembalikan maksimal H+{{ $rentalReturnDays }} setelah acara.</li>
                        <li>Deposit dikembalikan setelah atribut kembali dalam kondisi baik.</li>
                        <li>Keterlambatan pengembalian dikenakan denda harian.</li>
                        <li>Ajuan belum mengunci stok sampai dikonfirmasi oleh tim.</li>
                    </ul>
                </div>
            </aside>
        </div>
    </section>
@endsection
