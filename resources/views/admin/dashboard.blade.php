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
                    Panel internal Ganapatra sudah siap. Modul operasional, keuangan, dan perhitungan V akan aktif bertahap sesuai fase pengerjaan.
                </p>
                <div class="mt-5 flex flex-wrap items-center gap-2 text-xs">
                    <span class="rounded-full bg-white/10 px-3 py-1 font-medium text-gold-300">{{ $roleLabel }}</span>
                    <span class="rounded-full bg-white/5 px-3 py-1 text-navy-200">{{ now()->translatedFormat('l, d F Y') }}</span>
                </div>
            </div>

            <div class="flex shrink-0 gap-3">
                <a href="{{ route('landing.home') }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-xl bg-gold-400 px-4 py-2.5 text-sm font-semibold text-navy-950 transition hover:bg-gold-300">
                    Lihat landing page
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h4m0 0v4m0-4L10 14M7 17h10a2 2 0 002-2V7" /></svg>
                </a>
            </div>
        </div>
    </section>

    <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            ['label' => 'Sewa aktif', 'value' => '0', 'hint' => 'Aktif setelah Fase 3', 'accent' => 'bg-navy-900'],
            ['label' => 'Kembali ≤ 7 hari', 'value' => '0', 'hint' => 'Aktif setelah Fase 3', 'accent' => 'bg-gold-500'],
            ['label' => 'Ajuan baru', 'value' => '0', 'hint' => 'Aktif setelah Fase 2', 'accent' => 'bg-brand-600'],
            ['label' => 'Stok menipis', 'value' => '0', 'hint' => 'Aktif setelah Fase 2', 'accent' => 'bg-emerald-600'],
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
                    <h3 class="text-sm font-semibold text-navy-950">Fondasi sistem</h3>
                    <p class="mt-1 text-xs text-slate-500">Yang sudah selesai pada Fase 1.</p>
                </div>
                <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide text-emerald-700">Siap</span>
            </div>

            <ul class="mt-5 grid gap-3 sm:grid-cols-2">
                @foreach ([
                    'Skema database lengkap',
                    'Role & permission default',
                    'Akun owner awal',
                    'Kategori keuangan & kas',
                    'Pengaturan default',
                    'Layout admin & landing',
                ] as $item)
                    <li class="flex items-center gap-3 rounded-xl bg-slate-50 px-3.5 py-3 text-sm text-slate-700">
                        <span class="flex h-5 w-5 items-center justify-center rounded-full bg-emerald-100 text-emerald-700">
                            <svg class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7" /></svg>
                        </span>
                        {{ $item }}
                    </li>
                @endforeach
            </ul>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h3 class="text-sm font-semibold text-navy-950">Akses cepat</h3>
            <p class="mt-1 text-xs text-slate-500">Pintasan yang tersedia saat ini.</p>

            <div class="mt-5 space-y-2">
                <a href="{{ route('landing.home') }}" target="_blank" rel="noopener" class="flex items-center justify-between rounded-xl border border-slate-200 px-3.5 py-3 text-sm text-slate-700 transition hover:border-navy-200 hover:bg-slate-50">
                    Landing page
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
