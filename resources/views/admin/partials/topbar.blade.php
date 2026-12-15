<header class="sticky top-0 z-20 border-b border-slate-200/80 bg-white/85 backdrop-blur">
    <div class="flex h-16 items-center justify-between gap-3 px-4 sm:px-6 lg:px-8">
        <div class="flex items-center gap-3">
            <button type="button" class="rounded-xl border border-slate-200 p-2 text-slate-500 transition hover:bg-slate-50 hover:text-navy-900 lg:hidden" @click="sidebarOpen = true" aria-label="Buka menu">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" /></svg>
            </button>

            <div>
                <p class="text-[10px] font-semibold uppercase tracking-[0.22em] text-slate-400">@yield('eyebrow', 'Panel Admin')</p>
                <h1 class="text-lg font-semibold text-navy-950">@yield('title', 'Dashboard')</h1>
            </div>
        </div>

        <div class="flex items-center gap-2 sm:gap-3">
            <a href="{{ route('landing.home') }}" target="_blank" rel="noopener"
               class="hidden items-center gap-1.5 rounded-xl border border-slate-200 px-3 py-2 text-xs font-medium text-slate-600 transition hover:border-navy-200 hover:text-navy-900 sm:inline-flex">
                Lihat situs
                <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h4m0 0v4m0-4L10 14M7 17h10a2 2 0 002-2V7" /></svg>
            </a>

            <div x-data="{ open: false }" class="relative">
                <button type="button" @click="open = !open" @click.outside="open = false"
                        class="flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 text-left transition hover:border-navy-200">
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-navy-950 text-xs font-semibold text-gold-400">
                        {{ mb_substr(auth()->user()->name, 0, 1) }}
                    </span>
                    <span class="hidden sm:block">
                        <span class="block max-w-[10rem] truncate text-xs font-semibold text-navy-950">{{ auth()->user()->name }}</span>
                        <span class="block max-w-[10rem] truncate text-[10px] text-slate-500">{{ auth()->user()->getRoleNames()->first() ?? 'Tanpa role' }}</span>
                    </span>
                    <svg class="h-4 w-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" /></svg>
                </button>

                <div x-cloak x-show="open" x-transition class="absolute right-0 mt-2 w-52 overflow-hidden rounded-2xl border border-slate-200 bg-white py-1 shadow-xl">
                    <a href="{{ route('profile.edit') }}" class="block px-4 py-2.5 text-sm text-slate-600 hover:bg-slate-50 hover:text-navy-900">Profil saya</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="block w-full px-4 py-2.5 text-left text-sm text-brand-600 hover:bg-red-50">Keluar</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</header>
