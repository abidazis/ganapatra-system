{{-- Overlay mobile --}}
<div x-cloak x-show="sidebarOpen" class="fixed inset-0 z-30 bg-navy-950/60 backdrop-blur-sm lg:hidden" @click="sidebarOpen = false"></div>

<aside
    class="fixed inset-y-0 left-0 z-40 flex w-72 -translate-x-full flex-col bg-navy-950 text-navy-100 transition-transform duration-200 ease-out lg:translate-x-0"
    :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
>
    <div class="flex h-16 items-center justify-between border-b border-white/10 px-5">
        <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-3">
            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-gold-400 text-sm font-bold text-navy-950">G</span>
            <span>
                <span class="block text-sm font-semibold tracking-wide text-white">Ganapatra</span>
                <span class="block text-[9px] uppercase tracking-[0.22em] text-navy-400">Admin Panel</span>
            </span>
        </a>

        <button type="button" class="rounded-lg p-2 text-navy-300 hover:bg-white/10 hover:text-white lg:hidden" @click="sidebarOpen = false" aria-label="Tutup menu">
            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
        </button>
    </div>

    <nav class="flex-1 space-y-7 overflow-y-auto px-4 py-6 text-sm">
        <div>
            <p class="px-3 text-[10px] font-semibold uppercase tracking-[0.24em] text-navy-400">Utama</p>
            <a href="{{ route('admin.dashboard') }}"
               class="mt-2 flex items-center gap-3 rounded-xl px-3 py-2.5 font-medium transition {{ request()->routeIs('admin.dashboard') ? 'bg-white/10 text-white shadow-sm' : 'text-navy-200 hover:bg-white/5 hover:text-white' }}">
                <span class="h-1.5 w-1.5 rounded-full bg-gold-400"></span>
                Dashboard
            </a>
        </div>

        @canany(['rental.schedule.view', 'catalog.view', 'rental.view', 'customer.view', 'booking_request.manage'])
            <div>
                <p class="px-3 text-[10px] font-semibold uppercase tracking-[0.24em] text-navy-400">Operasional</p>
                <div class="mt-2 space-y-1">
                    @can('rental.schedule.view')
                        <a href="{{ route('admin.schedule.index') }}"
                           class="flex items-center gap-3 rounded-xl px-3 py-2.5 font-medium transition {{ request()->routeIs('admin.schedule.*') ? 'bg-white/10 text-white shadow-sm' : 'text-navy-200 hover:bg-white/5 hover:text-white' }}">
                            <span class="h-1.5 w-1.5 rounded-full bg-gold-400"></span>
                            Jadwal Sewa
                        </a>
                    @endcan
                    @can('catalog.view')
                        <a href="{{ route('admin.catalog.products.index') }}"
                           class="flex items-center gap-3 rounded-xl px-3 py-2.5 font-medium transition {{ request()->routeIs('admin.catalog.products.*') ? 'bg-white/10 text-white shadow-sm' : 'text-navy-200 hover:bg-white/5 hover:text-white' }}">
                            <span class="h-1.5 w-1.5 rounded-full bg-gold-400"></span>
                            Katalog Produk
                        </a>
                        <a href="{{ route('admin.catalog.categories.index') }}"
                           class="flex items-center gap-3 rounded-xl px-3 py-2.5 font-medium transition {{ request()->routeIs('admin.catalog.categories.*') ? 'bg-white/10 text-white shadow-sm' : 'text-navy-200 hover:bg-white/5 hover:text-white' }}">
                            <span class="h-1.5 w-1.5 rounded-full bg-navy-600"></span>
                            Kategori
                        </a>
                    @endcan
                    @can('rental.view')
                        <a href="{{ route('admin.rentals.index') }}"
                           class="flex items-center gap-3 rounded-xl px-3 py-2.5 font-medium transition {{ request()->routeIs('admin.rentals.*') ? 'bg-white/10 text-white shadow-sm' : 'text-navy-200 hover:bg-white/5 hover:text-white' }}">
                            <span class="h-1.5 w-1.5 rounded-full bg-gold-400"></span>
                            Penyewaan
                        </a>
                    @endcan
                    @can('customer.view')
                        <a href="{{ route('admin.customers.index') }}"
                           class="flex items-center gap-3 rounded-xl px-3 py-2.5 font-medium transition {{ request()->routeIs('admin.customers.*') ? 'bg-white/10 text-white shadow-sm' : 'text-navy-200 hover:bg-white/5 hover:text-white' }}">
                            <span class="h-1.5 w-1.5 rounded-full bg-navy-600"></span>
                            Pelanggan
                        </a>
                    @endcan
                    @can('booking_request.manage')
                        <a href="{{ route('admin.booking-requests.index') }}"
                           class="flex items-center gap-3 rounded-xl px-3 py-2.5 font-medium transition {{ request()->routeIs('admin.booking-requests.*') ? 'bg-white/10 text-white shadow-sm' : 'text-navy-200 hover:bg-white/5 hover:text-white' }}">
                            <span class="h-1.5 w-1.5 rounded-full bg-navy-600"></span>
                            Ajuan Sewa
                        </a>
                    @endcan
                </div>
            </div>
        @endcanany

        @canany(['finance.dashboard.view', 'invoice.view', 'transaction.view', 'cashaccount.manage', 'settings.manage'])
            <div>
                <p class="px-3 text-[10px] font-semibold uppercase tracking-[0.24em] text-navy-400">Keuangan</p>
                <div class="mt-2 space-y-1">
                    @can('finance.dashboard.view')
                        <a href="{{ route('admin.finance.dashboard') }}"
                           class="flex items-center gap-3 rounded-xl px-3 py-2.5 font-medium transition {{ request()->routeIs('admin.finance.dashboard') ? 'bg-white/10 text-white shadow-sm' : 'text-navy-200 hover:bg-white/5 hover:text-white' }}">
                            <span class="h-1.5 w-1.5 rounded-full bg-gold-400"></span>Dashboard Keuangan
                        </a>
                    @endcan
                    @can('invoice.view')
                        <a href="{{ route('admin.invoices.index') }}"
                           class="flex items-center gap-3 rounded-xl px-3 py-2.5 font-medium transition {{ request()->routeIs('admin.invoices.*') ? 'bg-white/10 text-white shadow-sm' : 'text-navy-200 hover:bg-white/5 hover:text-white' }}">
                            <span class="h-1.5 w-1.5 rounded-full bg-gold-400"></span>
                            Invoice &amp; Pembayaran
                        </a>
                    @endcan
                    @can('transaction.view')
                        <a href="{{ route('admin.finance.transactions.index') }}"
                           class="flex items-center gap-3 rounded-xl px-3 py-2.5 font-medium transition {{ request()->routeIs('admin.finance.transactions.*') ? 'bg-white/10 text-white shadow-sm' : 'text-navy-200 hover:bg-white/5 hover:text-white' }}">
                            <span class="h-1.5 w-1.5 rounded-full bg-navy-600"></span>Transaksi
                        </a>
                    @endcan
                    @canany(['transaction.view', 'transaction.manage'])
                        <a href="{{ route('admin.finance.categories.index') }}"
                           class="flex items-center gap-3 rounded-xl px-3 py-2.5 font-medium transition {{ request()->routeIs('admin.finance.categories.*') ? 'bg-white/10 text-white shadow-sm' : 'text-navy-200 hover:bg-white/5 hover:text-white' }}">
                            <span class="h-1.5 w-1.5 rounded-full bg-navy-600"></span>Kategori Keuangan
                        </a>
                    @endcanany
                    @can('cashaccount.manage')
                        <a href="{{ route('admin.finance.accounts.index') }}"
                           class="flex items-center gap-3 rounded-xl px-3 py-2.5 font-medium transition {{ request()->routeIs('admin.finance.accounts.*') ? 'bg-white/10 text-white shadow-sm' : 'text-navy-200 hover:bg-white/5 hover:text-white' }}">
                            <span class="h-1.5 w-1.5 rounded-full bg-navy-600"></span>Akun Kas
                        </a>
                    @endcan
                    @can('settings.manage')
                        <a href="{{ route('admin.finance.settings.edit') }}"
                           class="flex items-center gap-3 rounded-xl px-3 py-2.5 font-medium transition {{ request()->routeIs('admin.finance.settings.*') ? 'bg-white/10 text-white shadow-sm' : 'text-navy-200 hover:bg-white/5 hover:text-white' }}">
                            <span class="h-1.5 w-1.5 rounded-full bg-navy-600"></span>Pengaturan Keuangan
                        </a>
                    @endcan
                </div>
            </div>
        @endcanany

        @canany(['share.view.own', 'share.view.all', 'payout.manage'])
            <div>
                <p class="px-3 text-[10px] font-semibold uppercase tracking-[0.24em] text-navy-400">Bagi Hasil</p>
                <div class="mt-2 space-y-1">
                    @can('share.view.own')
                        <span class="flex items-center justify-between rounded-xl px-3 py-2.5 text-navy-300">
                            <span class="flex items-center gap-3"><span class="h-1.5 w-1.5 rounded-full bg-navy-600"></span>V Saya</span>
                            <span class="rounded-full bg-white/5 px-2 py-0.5 text-[9px] font-semibold uppercase tracking-wide text-navy-400">Fase 6</span>
                        </span>
                    @endcan
                    @can('share.view.all')
                        <span class="flex items-center justify-between rounded-xl px-3 py-2.5 text-navy-300">
                            <span class="flex items-center gap-3"><span class="h-1.5 w-1.5 rounded-full bg-navy-600"></span>Rekap V</span>
                            <span class="rounded-full bg-white/5 px-2 py-0.5 text-[9px] font-semibold uppercase tracking-wide text-navy-400">Fase 6</span>
                        </span>
                    @endcan
                    @can('payout.manage')
                        <span class="flex items-center justify-between rounded-xl px-3 py-2.5 text-navy-300">
                            <span class="flex items-center gap-3"><span class="h-1.5 w-1.5 rounded-full bg-navy-600"></span>Pencairan V</span>
                            <span class="rounded-full bg-white/5 px-2 py-0.5 text-[9px] font-semibold uppercase tracking-wide text-navy-400">Fase 6</span>
                        </span>
                    @endcan
                </div>
            </div>
        @endcanany

        @canany(['user.manage', 'settings.manage'])
            <div>
                <p class="px-3 text-[10px] font-semibold uppercase tracking-[0.24em] text-navy-400">Sistem</p>
                <div class="mt-2 space-y-1">
                    @can('user.manage')
                        <span class="flex items-center justify-between rounded-xl px-3 py-2.5 text-navy-300">
                            <span class="flex items-center gap-3"><span class="h-1.5 w-1.5 rounded-full bg-navy-600"></span>Pengguna</span>
                            <span class="rounded-full bg-white/5 px-2 py-0.5 text-[9px] font-semibold uppercase tracking-wide text-navy-400">Fase 7</span>
                        </span>
                    @endcan
                    @can('settings.manage')
                        <span class="flex items-center justify-between rounded-xl px-3 py-2.5 text-navy-300">
                            <span class="flex items-center gap-3"><span class="h-1.5 w-1.5 rounded-full bg-navy-600"></span>Pengaturan</span>
                            <span class="rounded-full bg-white/5 px-2 py-0.5 text-[9px] font-semibold uppercase tracking-wide text-navy-400">Fase 7</span>
                        </span>
                    @endcan
                </div>
            </div>
        @endcanany
    </nav>

    <div class="border-t border-white/10 p-4">
        <div class="flex items-center gap-3 rounded-2xl bg-white/5 p-3">
            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-gold-400 text-sm font-semibold text-navy-950">
                {{ mb_substr(auth()->user()->name, 0, 1) }}
            </span>
            <div class="min-w-0">
                <p class="truncate text-sm font-medium text-white">{{ auth()->user()->name }}</p>
                <p class="truncate text-[11px] text-navy-300">{{ auth()->user()->getRoleNames()->first() ?? 'Tanpa role' }}</p>
            </div>
        </div>
        <div class="mt-3 flex items-center justify-between text-xs">
            <a href="{{ route('profile.edit') }}" class="text-navy-300 hover:text-white">Profil</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="text-navy-300 hover:text-white">Keluar</button>
            </form>
        </div>
    </div>
</aside>
