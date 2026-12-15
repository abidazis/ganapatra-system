@extends('admin.layouts.app')

@section('title', 'Dashboard')
@section('eyebrow', 'Ringkasan')

@section('content')
    <section class="overflow-hidden rounded-3xl bg-navy-950 px-6 py-7 text-white shadow-xl shadow-navy-950/10 sm:px-8 sm:py-9">
        <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
            <div class="max-w-2xl">
                <p class="text-[10px] font-semibold uppercase tracking-[0.28em] text-gold-400">Selamat datang kembali</p>
                <h2 class="mt-2 text-2xl font-semibold leading-tight sm:text-3xl">{{ $user->name }}</h2>
                <p class="mt-3 max-w-xl text-sm leading-relaxed text-navy-200">
                    Katalog dan landing page sudah aktif. Ajuan sewa dari pengunjung masuk ke panel ini, dan modul operasional, keuangan, serta perhitungan V akan aktif bertahap sesuai fase.
                </p>
                <div class="mt-5 flex flex-wrap items-center gap-2 text-xs">
                    <span class="rounded-full bg-white/10 px-3 py-1 font-medium text-gold-300">{{ $roleLabel }}</span>
                    <span class="rounded-full bg-white/5 px-3 py-1 text-navy-200">{{ now()->translatedFormat('l, d F Y') }}</span>
                </div>
            </div>

            <div class="flex shrink-0 gap-3">
                @can('catalog.view')
                    <a href="{{ route('admin.catalog.products.index') }}" class="inline-flex items-center gap-2 rounded-xl bg-gold-400 px-4 py-2.5 text-sm font-semibold text-navy-950 transition hover:bg-gold-300">
                        Kelola katalog
                    </a>
                @endcan
                <a href="{{ route('landing.home') }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-xl bg-white/10 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-white/20">
                    Lihat landing page
                </a>
            </div>
        </div>
    </section>

    <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        @foreach ([
            ['label' => 'Sewa aktif', 'value' => (string) $activeRentals, 'hint' => 'Status dipesan & dikirim/diserahkan', 'accent' => 'bg-navy-900'],
            ['label' => 'Kirim ≤ 7 hari', 'value' => (string) $sendDueCount, 'hint' => 'Dipesan dengan tanggal kirim ≤ 7 hari lagi', 'accent' => 'bg-sky-600'],
            ['label' => 'Kembali ≤ 7 hari', 'value' => (string) $returnDueCount, 'hint' => 'Dikirim/diserahkan dengan batas kembali ≤ 7 hari', 'accent' => 'bg-gold-500'],
            ['label' => 'Ajuan baru', 'value' => (string) $newBookingRequests, 'hint' => 'Ajuan masuk dari landing page', 'accent' => 'bg-brand-600'],
            ['label' => 'Stok menipis', 'value' => (string) $lowStockCount, 'hint' => 'Varian aktif dengan stok ≤ '.config('ganapatra.catalog.low_stock_threshold', 2), 'accent' => 'bg-emerald-600'],
        ] as $card)
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <div class="flex items-start justify-between">
                    <p class="text-xs font-medium text-slate-500">{{ $card['label'] }}</p>
                    <span class="h-2 w-2 rounded-full {{ $card['accent'] }}"></span>
                </div>
                <p class="mt-3 text-3xl font-semibold tracking-tight text-navy-950">{{ $card['value'] }}</p>
                <p class="mt-1 text-[11px] text-slate-400">{{ $card['hint'] }}</p>
            </div>
        @endforeach
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm lg:col-span-2">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-semibold text-navy-950">Ajuan sewa terbaru</h3>
                    <p class="mt-1 text-xs text-slate-500">Masuk dari formulir landing page.</p>
                </div>
                @can('booking_request.manage')
                    <span class="rounded-full bg-amber-50 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide text-amber-700">{{ $newBookingRequests }} baru</span>
                @endcan
            </div>

            @if ($recentRequests->isNotEmpty())
                <div class="mt-5 overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="text-left text-[10px] font-semibold uppercase tracking-wide text-slate-400">
                            <tr>
                                <th class="pb-2 pr-3">Pemohon</th>
                                <th class="px-3 pb-2">Produk</th>
                                <th class="px-3 pb-2">Tanggal</th>
                                <th class="pb-2 pl-3">Masuk</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($recentRequests as $bookingRequest)
                                <tr>
                                    <td class="py-2.5 pr-3">
                                        <p class="font-medium text-navy-950">{{ $bookingRequest->name }}</p>
                                        <p class="text-xs text-slate-400">{{ $bookingRequest->phone }}</p>
                                    </td>
                                    <td class="px-3 py-2.5 text-slate-600">{{ $bookingRequest->product?->name ?? '-' }}</td>
                                    <td class="px-3 py-2.5 text-xs text-slate-500">
                                        {{ $bookingRequest->start_date?->format('d M Y') }} — {{ $bookingRequest->end_date?->format('d M Y') }}
                                    </td>
                                    <td class="py-2.5 pl-3 text-xs text-slate-400">{{ $bookingRequest->created_at?->translatedFormat('d M Y H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="mt-5 text-sm text-slate-400">
                    @can('booking_request.manage')
                        Belum ada ajuan sewa yang masuk.
                    @else
                        Daftar ajuan hanya tersedia untuk pengguna dengan akses pengelolaan ajuan.
                    @endcan
                </p>
            @endif
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h3 class="text-sm font-semibold text-navy-950">Akses cepat</h3>
            <p class="mt-1 text-xs text-slate-500">Pintasan yang tersedia saat ini.</p>

            <div class="mt-5 space-y-2">
                @can('rental.schedule.view')
                    <a href="{{ route('admin.schedule.index') }}" class="flex items-center justify-between rounded-xl border border-slate-200 px-3.5 py-3 text-sm text-slate-700 transition hover:border-navy-200 hover:bg-slate-50">
                        Jadwal sewa
                        <span class="text-slate-400">→</span>
                    </a>
                @endcan
                @can('rental.view')
                    <a href="{{ route('admin.rentals.index') }}" class="flex items-center justify-between rounded-xl border border-slate-200 px-3.5 py-3 text-sm text-slate-700 transition hover:border-navy-200 hover:bg-slate-50">
                        Penyewaan
                        <span class="text-slate-400">→</span>
                    </a>
                @endcan
                @can('customer.view')
                    <a href="{{ route('admin.customers.index') }}" class="flex items-center justify-between rounded-xl border border-slate-200 px-3.5 py-3 text-sm text-slate-700 transition hover:border-navy-200 hover:bg-slate-50">
                        Pelanggan
                        <span class="text-slate-400">→</span>
                    </a>
                @endcan
                @can('catalog.view')
                    <a href="{{ route('admin.catalog.products.index') }}" class="flex items-center justify-between rounded-xl border border-slate-200 px-3.5 py-3 text-sm text-slate-700 transition hover:border-navy-200 hover:bg-slate-50">
                        Katalog produk
                        <span class="text-slate-400">→</span>
                    </a>
                @endcan
                <a href="{{ route('landing.catalog') }}" target="_blank" rel="noopener" class="flex items-center justify-between rounded-xl border border-slate-200 px-3.5 py-2.5 text-sm text-slate-700 transition hover:border-navy-200 hover:bg-slate-50">
                    Katalog publik
                    <span class="text-slate-400">↗</span>
                </a>
                <a href="{{ route('profile.edit') }}" class="flex items-center justify-between rounded-xl border border-slate-200 px-3.5 py-3 text-sm text-slate-700 transition hover:border-navy-200 hover:bg-slate-50">
                    Profil saya
                    <span class="text-slate-400">→</span>
                </a>
            </div>

            <div class="mt-5 rounded-xl bg-navy-50 p-4 text-xs leading-relaxed text-navy-700">
                <p class="font-semibold text-navy-900">Catatan privasi</p>
                <p class="mt-1">Pengurus hanya melihat jadwal, agregat keuangan, dan V miliknya sendiri. Detail pelanggan dan transaksi dibatasi oleh permission.</p>
            </div>
        </section>
    </div>
@endsection
