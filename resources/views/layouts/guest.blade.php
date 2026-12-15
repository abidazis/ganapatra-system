<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Ganapatra') }} — Masuk</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-cream font-sans text-slate-800">
        <div class="grid min-h-screen lg:grid-cols-[1.05fr_1fr]">
            <aside class="relative hidden overflow-hidden bg-navy-950 px-12 py-14 text-white lg:flex lg:flex-col lg:justify-between">
                <div class="pointer-events-none absolute -right-24 -top-24 h-80 w-80 rounded-full bg-gold-500/10 blur-3xl"></div>
                <div class="pointer-events-none absolute -bottom-32 -left-16 h-96 w-96 rounded-full bg-brand-600/20 blur-3xl"></div>

                <div class="relative">
                    <a href="{{ route('landing.home') }}" class="inline-flex items-center gap-3">
                        <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-gold-400 text-xl font-bold text-navy-950">G</span>
                        <span>
                            <span class="block text-lg font-semibold tracking-wide">Ganapatra</span>
                            <span class="block text-[10px] uppercase tracking-[0.24em] text-navy-300">Manajemen Penyewaan</span>
                        </span>
                    </a>

                    <div class="mt-20 max-w-md">
                        <p class="text-xs font-semibold uppercase tracking-[0.3em] text-gold-400">Ruang Kerja Internal</p>
                        <h1 class="mt-4 text-4xl font-semibold leading-tight">Satu tempat untuk sewa, atribut, dan bagi hasil.</h1>
                        <p class="mt-5 text-sm leading-relaxed text-navy-200">Kelola penyewaan kostum, seragam, dan atribut paskibra dengan catatan yang rapi dan transparan.</p>
                    </div>

                    <ul class="mt-10 space-y-4 text-sm text-navy-200">
                        <li class="flex items-start gap-3"><span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-gold-400"></span>Jadwal dan ketersediaan barang real-time</li>
                        <li class="flex items-start gap-3"><span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-gold-400"></span>Invoice, kwitansi, dan kas organisasi</li>
                        <li class="flex items-start gap-3"><span class="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-gold-400"></span>Perhitungan V (bagi hasil) yang transparan</li>
                    </ul>
                </div>

                <p class="relative text-xs text-navy-400">&copy; {{ date('Y') }} Ganapatra. Sistem internal.</p>
            </aside>

            <main class="flex items-center justify-center px-5 py-10 sm:px-8">
                <div class="w-full max-w-md">
                    <a href="{{ route('landing.home') }}" class="mb-8 flex items-center justify-center gap-3 lg:hidden">
                        <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-navy-950 text-lg font-bold text-gold-400">G</span>
                        <span>
                            <span class="block text-base font-semibold text-navy-950">Ganapatra</span>
                            <span class="block text-[10px] uppercase tracking-[0.24em] text-slate-400">Manajemen Penyewaan</span>
                        </span>
                    </a>

                    <div class="rounded-[2rem] border border-navy-100 bg-white p-7 shadow-[0_25px_60px_-30px_rgba(13,22,38,0.35)] sm:p-9">
                        {{ $slot }}
                    </div>

                    <p class="mt-6 text-center text-xs leading-relaxed text-slate-500">
                        Akses khusus pengurus Ganapatra.<br>
                        Butuh akun? Hubungi owner organisasi.
                    </p>
                </div>
            </main>
        </div>
    </body>
</html>
