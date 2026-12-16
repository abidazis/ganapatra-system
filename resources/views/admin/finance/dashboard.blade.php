@extends('admin.layouts.app')

@section('title', 'Dashboard Keuangan')
@section('eyebrow', 'Keuangan')

@section('content')
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <h2 class="text-xl font-semibold text-navy-950">Dashboard Keuangan</h2>
            <p class="mt-1 text-sm text-slate-500">Ringkasan posisi kas, pendapatan, dan kewajiban organisasi. Basis kas: pendapatan diakui saat uang diterima.</p>
        </div>
        <form method="GET" action="{{ route('admin.finance.dashboard') }}" class="flex flex-wrap items-end gap-2 rounded-2xl border border-slate-200 bg-white p-3 shadow-sm">
            <div>
                <label for="period" class="block text-[10px] font-semibold uppercase tracking-wide text-slate-400">Periode</label>
                <select id="period" name="period" class="mt-1 rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                    <option value="month" @selected($filters['period'] === 'month')>Bulan ini</option>
                    <option value="last_month" @selected($filters['period'] === 'last_month')>Bulan lalu</option>
                    <option value="year" @selected($filters['period'] === 'year')>Tahun ini</option>
                    <option value="custom" @selected($filters['period'] === 'custom')>Rentang kustom</option>
                </select>
            </div>
            <div>
                <label for="from" class="block text-[10px] font-semibold uppercase tracking-wide text-slate-400">Dari</label>
                <input id="from" type="date" name="from" value="{{ $filters['from'] }}" class="mt-1 rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
            </div>
            <div>
                <label for="to" class="block text-[10px] font-semibold uppercase tracking-wide text-slate-400">Sampai</label>
                <input id="to" type="date" name="to" value="{{ $filters['to'] }}" class="mt-1 rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
            </div>
            <button type="submit" class="rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">Terapkan</button>
        </form>
    </div>

    @if ($lockedUntil)
        <div class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Periode keuangan dikunci sampai <strong>{{ $lockedUntil->translatedFormat('d M Y') }}</strong>. Transaksi bertanggal pada atau sebelum tanggal tersebut ditolak.
        </div>
    @endif

    <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Saldo Kas</p>
            <p class="mt-1 text-xl font-semibold text-navy-950">{{ rupiah($dashboard['cash']['total']) }}</p>
            <ul class="mt-3 space-y-1 text-xs text-slate-600">
                @forelse ($dashboard['cash']['accounts'] as $account)
                    <li class="flex items-center justify-between gap-2">
                        <span class="truncate">{{ $account['name'] }}</span>
                        <span class="font-medium text-navy-900">{{ rupiah($account['balance']) }}</span>
                    </li>
                @empty
                    <li class="text-slate-400">Belum ada akun kas aktif.</li>
                @endforelse
            </ul>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Pemasukan ({{ $period->label() }})</p>
            <p class="mt-1 text-xl font-semibold text-emerald-700">{{ rupiah($dashboard['summary']['income']) }}</p>
            <p class="mt-2 text-xs text-slate-400">Kategori laba, tanpa transfer &amp; titipan deposit.</p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Pengeluaran ({{ $period->label() }})</p>
            <p class="mt-1 text-xl font-semibold text-rose-700">{{ rupiah($dashboard['summary']['expense']) }}</p>
            <p class="mt-2 text-xs text-slate-400">Kategori laba, tanpa transfer &amp; titipan deposit.</p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Laba Bersih ({{ $period->label() }})</p>
            <p class="mt-1 text-xl font-semibold {{ $dashboard['summary']['net'] < 0 ? 'text-rose-700' : 'text-navy-950' }}">{{ rupiah($dashboard['summary']['net']) }}</p>
            <p class="mt-2 text-xs text-slate-400">Pemasukan − Pengeluaran periode.</p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Piutang</p>
            <p class="mt-1 text-xl font-semibold text-navy-950">{{ rupiah($dashboard['receivables']['total']) }}</p>
            <p class="mt-2 text-xs text-slate-500">
                Jatuh tempo: {{ $dashboard['receivables']['overdue_count'] }} invoice · {{ rupiah($dashboard['receivables']['overdue_total']) }}
            </p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Deposit Ditahan</p>
            <p class="mt-1 text-xl font-semibold text-navy-950">{{ rupiah($dashboard['held_deposit']) }}</p>
            <p class="mt-2 text-xs text-slate-400">Uang jaminan pelanggan yang wajib dikembalikan.</p>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Kewajiban V</p>
            <p class="mt-1 text-xl font-semibold text-navy-950">{{ rupiah($dashboard['share_liability']) }}</p>
            <p class="mt-2 text-xs text-slate-400">Perhitungan V (Bagi Hasil) aktif di Fase 6.</p>
        </div>

        <div class="rounded-2xl border border-navy-200 bg-navy-50 p-5 shadow-sm">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-navy-500">Saldo Bersih Kas Umum</p>
            <p class="mt-1 text-xl font-semibold text-navy-950">{{ rupiah($dashboard['net_common_cash']) }}</p>
            <p class="mt-2 text-xs text-navy-500">Saldo Kas − Kewajiban V − Deposit ditahan.</p>
        </div>
    </div>

    <div class="mt-6 grid gap-6 xl:grid-cols-[1.4fr_1fr]">
        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h3 class="text-sm font-semibold text-navy-950">Pemasukan vs Pengeluaran (12 bulan terakhir)</h3>
            <div class="mt-4 h-72">
                <canvas id="finance-line-chart" aria-label="Grafik garis pemasukan vs pengeluaran 12 bulan terakhir" role="img"></canvas>
            </div>
            <details class="mt-4">
                <summary class="cursor-pointer text-xs font-semibold text-navy-700">Tabel ringkas arus bulanan</summary>
                <div class="mt-3 overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs">
                        <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-3 py-2">Bulan</th>
                                <th class="px-3 py-2 text-right">Pemasukan</th>
                                <th class="px-3 py-2 text-right">Pengeluaran</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($dashboard['monthly_flow'] as $row)
                                <tr>
                                    <td class="px-3 py-2 text-slate-600">{{ $row['label'] }}</td>
                                    <td class="px-3 py-2 text-right text-emerald-700">{{ rupiah($row['income']) }}</td>
                                    <td class="px-3 py-2 text-right text-rose-700">{{ rupiah($row['expense']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h3 class="text-sm font-semibold text-navy-950">Pengeluaran per Kategori ({{ $period->label() }})</h3>
            @if (count($dashboard['expense_by_category']) > 0)
                <div class="mt-4 h-72">
                    <canvas id="finance-donut-chart" aria-label="Grafik donat pengeluaran per kategori" role="img"></canvas>
                </div>
            @else
                <p class="mt-6 rounded-xl bg-slate-50 px-4 py-6 text-center text-sm text-slate-400">Belum ada pengeluaran pada periode ini.</p>
            @endif
            <details class="mt-4" open>
                <summary class="cursor-pointer text-xs font-semibold text-navy-700">Tabel ringkas pengeluaran per kategori</summary>
                <div class="mt-3 overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-xs">
                        <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-3 py-2">Kategori</th>
                                <th class="px-3 py-2 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($dashboard['expense_by_category'] as $row)
                                <tr>
                                    <td class="px-3 py-2 text-slate-600">{{ $row['name'] }}</td>
                                    <td class="px-3 py-2 text-right text-rose-700">{{ rupiah($row['total']) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="2" class="px-3 py-3 text-center text-slate-400">Tidak ada data.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </details>
        </section>
    </div>

    @if ($canViewTransactions)
        <section class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex items-center justify-between px-5 py-4">
                <h3 class="text-sm font-semibold text-navy-950">Transaksi terbaru</h3>
                <a href="{{ route('admin.finance.transactions.index') }}" class="text-xs font-semibold text-navy-700 hover:text-navy-950">Lihat semua →</a>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-3">Tanggal</th>
                            <th class="px-4 py-3">Kode</th>
                            <th class="px-4 py-3">Kategori</th>
                            <th class="px-4 py-3">Akun</th>
                            <th class="px-4 py-3">Deskripsi</th>
                            <th class="px-5 py-3 text-right">Nominal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($dashboard['latest_transactions'] as $row)
                            <tr class="{{ $row['is_voided'] ? 'text-slate-400 line-through' : 'hover:bg-slate-50/60' }}">
                                <td class="px-5 py-3 text-xs text-slate-600">{{ \Carbon\Carbon::parse($row['date'])->translatedFormat('d M Y') }}</td>
                                <td class="px-4 py-3 font-mono text-xs font-semibold">
                                    <a href="{{ route('admin.finance.transactions.show', $row['id']) }}" class="text-navy-800 hover:underline">{{ $row['code'] }}</a>
                                </td>
                                <td class="px-4 py-3 text-xs">{{ $row['category'] }}</td>
                                <td class="px-4 py-3 text-xs">{{ $row['account'] }}</td>
                                <td class="max-w-xs truncate px-4 py-3 text-xs">{{ $row['description'] }}</td>
                                <td class="px-5 py-3 text-right text-xs font-semibold">{{ rupiah($row['amount']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-8 text-center text-sm text-slate-400">Belum ada transaksi.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    <div class="mt-6 grid gap-6 {{ ($canViewInvoices && $canViewReturns) ? 'lg:grid-cols-2' : '' }}">
        @if ($canViewInvoices)
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="flex items-center justify-between px-5 py-4">
                    <h3 class="text-sm font-semibold text-navy-950">Invoice jatuh tempo</h3>
                    <a href="{{ route('admin.invoices.index') }}" class="text-xs font-semibold text-navy-700 hover:text-navy-950">Semua invoice →</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Nomor</th>
                                <th class="px-4 py-3">Sewa &amp; pelanggan</th>
                                <th class="px-4 py-3">Jatuh tempo</th>
                                <th class="px-5 py-3 text-right">Sisa</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($dashboard['overdue_invoices'] as $row)
                                <tr class="hover:bg-slate-50/60">
                                    <td class="px-5 py-3 font-mono text-xs font-semibold text-navy-950">{{ $row['number'] }}</td>
                                    <td class="px-4 py-3 text-xs">
                                        <p class="font-medium text-navy-950">{{ $row['customer_name'] }}</p>
                                        <p class="font-mono text-slate-400">{{ $row['rental_code'] }}</p>
                                    </td>
                                    <td class="px-4 py-3 text-xs font-semibold text-rose-600">{{ \Carbon\Carbon::parse($row['due_date'])->translatedFormat('d M Y') }}</td>
                                    <td class="px-5 py-3 text-right text-xs font-semibold">{{ rupiah($row['remaining']) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="px-5 py-8 text-center text-sm text-slate-400">Tidak ada invoice jatuh tempo.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        @if ($canViewReturns)
            <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                <div class="px-5 py-4">
                    <h3 class="text-sm font-semibold text-navy-950">Sewa harus kembali (≤ 7 hari / terlambat)</h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Kode sewa</th>
                                <th class="px-4 py-3">Pelanggan</th>
                                <th class="px-5 py-3">Batas kembali</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($dashboard['upcoming_returns'] as $row)
                                <tr class="hover:bg-slate-50/60">
                                    <td class="px-5 py-3 font-mono text-xs font-semibold">
                                        <a href="{{ route('admin.rentals.show', $row['id']) }}" class="text-navy-800 hover:underline">{{ $row['code'] }}</a>
                                    </td>
                                    <td class="px-4 py-3 text-xs">{{ $row['customer_name'] }}</td>
                                    <td class="px-5 py-3 text-xs">{{ \Carbon\Carbon::parse($row['end_date'])->translatedFormat('d M Y') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="px-5 py-8 text-center text-sm text-slate-400">Tidak ada sewa yang harus kembali dalam 7 hari.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>

    <script type="application/json" id="finance-chart-data">
        {!! json_encode([
            'monthly' => [
                'labels' => collect($dashboard['monthly_flow'])->pluck('label')->values()->all(),
                'income' => collect($dashboard['monthly_flow'])->pluck('income')->values()->all(),
                'expense' => collect($dashboard['monthly_flow'])->pluck('expense')->values()->all(),
            ],
            'expenseCategories' => [
                'labels' => collect($dashboard['expense_by_category'])->pluck('name')->values()->all(),
                'values' => collect($dashboard['expense_by_category'])->pluck('total')->values()->all(),
            ],
        ], JSON_UNESCAPED_UNICODE) !!}
    </script>
@endsection

@push('scripts')
    @vite('resources/js/finance-dashboard.js')
@endpush
