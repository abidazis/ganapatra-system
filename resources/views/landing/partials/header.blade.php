<header class="sticky top-0 z-40 border-b border-navy-100/70 bg-cream/85 backdrop-blur" x-data="{ open: false }">
    <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6 lg:h-20">
        <a href="{{ route('landing.home') }}" class="flex items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-navy-950 text-base font-bold text-gold-400">G</span>
            <span>
                <span class="block text-sm font-semibold tracking-wide text-navy-950">{{ $companyName ?? 'Ganapatra' }}</span>
                <span class="block text-[9px] uppercase tracking-[0.24em] text-slate-500">Kostum · Seragam · Paskibra</span>
            </span>
        </a>

        <nav class="hidden items-center gap-7 text-sm font-medium text-slate-600 md:flex">
            <a href="{{ route('landing.home') }}#layanan" class="transition hover:text-navy-950">Layanan</a>
            <a href="{{ route('landing.catalog') }}" class="transition hover:text-navy-950 {{ request()->routeIs('landing.catalog*', 'landing.product') ? 'text-navy-950' : '' }}">Katalog</a>
            <a href="{{ route('landing.home') }}#cara-sewa" class="transition hover:text-navy-950">Cara Sewa</a>
            <a href="{{ route('landing.home') }}#tentang" class="transition hover:text-navy-950">Tentang</a>
            <a href="{{ route('landing.home') }}#kontak" class="transition hover:text-navy-950">Kontak</a>
        </nav>

        <div class="hidden items-center gap-3 md:flex">
            <a href="{{ route('landing.catalog') }}"
               class="inline-flex items-center gap-2 rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-navy-800">
                Cek Katalog
                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3" /></svg>
            </a>
        </div>

        <button type="button" class="rounded-xl border border-navy-200 p-2 text-navy-800 md:hidden" @click="open = ! open" aria-label="Buka menu">
            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path x-show="! open" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                <path x-show="open" x-cloak stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>
    </div>

    <div x-cloak x-show="open" x-transition class="border-t border-navy-100 bg-cream px-4 pb-5 pt-3 md:hidden">
        <nav class="space-y-1 text-sm font-medium text-slate-700">
            <a href="{{ route('landing.home') }}#layanan" class="block rounded-xl px-3 py-2.5 hover:bg-white" @click="open = false">Layanan</a>
            <a href="{{ route('landing.catalog') }}" class="block rounded-xl px-3 py-2.5 hover:bg-white" @click="open = false">Katalog</a>
            <a href="{{ route('landing.home') }}#cara-sewa" class="block rounded-xl px-3 py-2.5 hover:bg-white" @click="open = false">Cara Sewa</a>
            <a href="{{ route('landing.home') }}#tentang" class="block rounded-xl px-3 py-2.5 hover:bg-white" @click="open = false">Tentang</a>
            <a href="{{ route('landing.home') }}#kontak" class="block rounded-xl px-3 py-2.5 hover:bg-white" @click="open = false">Kontak</a>
            @if (! empty($whatsapp))
                <a href="https://wa.me/{{ $whatsapp }}?text={{ urlencode('Halo Ganapatra, saya ingin bertanya tentang penyewaan.') }}"
                   target="_blank" rel="noopener"
                   class="mt-2 block rounded-xl bg-navy-950 px-3 py-3 text-center font-semibold text-white">
                    Hubungi via WhatsApp
                </a>
            @endif
        </nav>
    </div>
</header>
