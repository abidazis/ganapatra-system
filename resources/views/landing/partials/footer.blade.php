<footer id="kontak" class="bg-navy-950 text-navy-200">
    <div class="mx-auto grid max-w-6xl gap-10 px-4 py-14 sm:px-6 md:grid-cols-3">
        <div>
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-gold-400 text-base font-bold text-navy-950">G</span>
                <span class="text-sm font-semibold tracking-wide text-white">{{ $companyName ?? 'Ganapatra' }}</span>
            </div>
            <p class="mt-4 max-w-sm text-sm leading-relaxed text-navy-300">
                Manajemen penyewaan kostum, seragam, dan atribut paskibra untuk sekolah, instansi, dan komunitas.
            </p>
        </div>

        <div>
            <p class="text-[10px] font-semibold uppercase tracking-[0.24em] text-gold-400">Navigasi</p>
            <ul class="mt-4 space-y-2 text-sm">
                <li><a href="#layanan" class="transition hover:text-white">Layanan</a></li>
                <li><a href="#katalog" class="transition hover:text-white">Katalog</a></li>
                <li><a href="#cara-sewa" class="transition hover:text-white">Cara Sewa</a></li>
                <li><a href="{{ route('login') }}" class="transition hover:text-white">Masuk pengurus</a></li>
            </ul>
        </div>

        <div>
            <p class="text-[10px] font-semibold uppercase tracking-[0.24em] text-gold-400">Kontak</p>
            <ul class="mt-4 space-y-3 text-sm">
                <li class="flex items-start gap-2.5">
                    <svg class="mt-0.5 h-4 w-4 shrink-0 text-gold-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a2 2 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                    <span>{{ $address ?? 'Jl. Contoh No. 1, Yogyakarta' }}</span>
                </li>
                @if (! empty($whatsapp))
                    <li class="flex items-start gap-2.5">
                        <svg class="mt-0.5 h-4 w-4 shrink-0 text-gold-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h2.28a1 1 0 01.95.68l1.2 3.6a1 1 0 01-.27 1.03l-1.6 1.6a14 14 0 006.32 6.32l1.6-1.6a1 1 0 011.03-.27l3.6 1.2a1 1 0 01.68.95V19a2 2 0 01-2 2h-1C9.16 21 3 14.84 3 7V5z" /></svg>
                        <a href="https://wa.me/{{ $whatsapp }}" target="_blank" rel="noopener" class="transition hover:text-white">+{{ $whatsapp }}</a>
                    </li>
                @endif
            </ul>
        </div>
    </div>

    <div class="border-t border-white/10">
        <div class="mx-auto flex max-w-6xl flex-col gap-2 px-4 py-5 text-xs text-navy-400 sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <p>&copy; {{ date('Y') }} {{ $companyName ?? 'Ganapatra' }}. Seluruh hak dilindungi.</p>
            <p>Sistem internal &amp; landing page Ganapatra.</p>
        </div>
    </div>
</footer>
