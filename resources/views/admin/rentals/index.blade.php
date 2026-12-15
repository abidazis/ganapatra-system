@extends('admin.layouts.app')

@section('title', 'Penyewaan')
@section('eyebrow', 'Operasional')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-xl font-semibold text-navy-950">Daftar penyewaan</h2>
            <p class="mt-1 text-sm text-slate-500">Kelola sewa mulai draft, pemesanan, pengiriman, hingga pengembalian.</p>
        </div>
        @can('rental.manage')
            <a href="{{ route('admin.rentals.create') }}" class="inline-flex items-center justify-center rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-navy-800">
                Buat sewa
            </a>
        @endcan
    </div>

    <form method="GET" action="{{ route('admin.rentals.index') }}" class="mt-6 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-6">
        <input type="search" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="Cari kode sewa"
               class="rounded-xl border-slate-200 text-sm text-slate-800 placeholder:text-slate-400 focus:border-navy-500 focus:ring-navy-500 lg:col-span-2">
        <select name="status" class="rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
            <option value="">Semua status</option>
            @foreach ($statuses as $status)
                <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
            @endforeach
        </select>
        <select name="customer_id" class="rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
            <option value="">Semua pelanggan</option>
            @foreach ($customers as $customer)
                <option value="{{ $customer->id }}" @selected((string) $filters['customer_id'] === (string) $customer->id)>{{ $customer->name }}</option>
            @endforeach
        </select>
        <input type="date" name="date_from" value="{{ $filters['date_from'] }}" title="Dari tanggal" class="rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
        <div class="flex gap-2">
            <input type="date" name="date_to" value="{{ $filters['date_to'] }}" title="Sampai tanggal" class="min-w-0 flex-1 rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
            <button type="submit" class="rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">Filter</button>
        </div>
        @if ($filters['q'] !== '' || $filters['status'] !== '' || $filters['customer_id'] !== '' || $filters['date_from'] !== '' || $filters['date_to'] !== '')
            <div class="lg:col-span-6">
                <a href="{{ route('admin.rentals.index') }}" class="text-xs font-medium text-slate-500 underline hover:text-navy-900">Reset filter</a>
            </div>
        @endif
    </form>

    <div class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Kode</th>
                        <th class="px-4 py-3">Pelanggan</th>
                        <th class="px-4 py-3">Acara</th>
                        <th class="px-4 py-3">Kirim — Batas kembali</th>
                        <th class="px-4 py-3 text-center">Item</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Grand total</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rentals as $rental)
                        @php
                            $statusClass = match ($rental->status) {
                                \App\Enums\RentalStatus::Draft => 'bg-slate-100 text-slate-600',
                                \App\Enums\RentalStatus::Booked => 'bg-sky-50 text-sky-700',
                                \App\Enums\RentalStatus::PickedUp => 'bg-amber-50 text-amber-700',
                                \App\Enums\RentalStatus::Returned => 'bg-emerald-50 text-emerald-700',
                                \App\Enums\RentalStatus::Completed => 'bg-emerald-100 text-emerald-800',
                                \App\Enums\RentalStatus::Cancelled => 'bg-rose-50 text-rose-700',
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-5 py-3 font-mono text-xs font-semibold text-navy-950">{{ $rental->code }}</td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-navy-950">{{ $rental->customer?->name ?? '-' }}</p>
                                <p class="text-xs text-slate-400">{{ $rental->customer?->phone }}</p>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                {{ $rental->event_start_date?->translatedFormat('d M Y') }}<br>
                                <span class="text-slate-400">s/d {{ $rental->event_end_date?->translatedFormat('d M Y') }}</span>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                {{ $rental->start_date?->translatedFormat('d M Y') }}<br>
                                <span class="text-slate-400">s/d {{ $rental->end_date?->translatedFormat('d M Y') }}</span>
                            </td>
                            <td class="px-4 py-3 text-center text-slate-600">{{ $rental->items_count }} <span class="text-xs text-slate-400">({{ (int) $rental->qty_total }} pcs)</span></td>
                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-full px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide {{ $statusClass }}">{{ $rental->status?->label() }}</span>
                            </td>
                            <td class="px-4 py-3 text-right font-medium text-navy-950">{{ rupiah($rental->grand_total) }}</td>
                            <td class="px-5 py-3 text-right">
                                <a href="{{ route('admin.rentals.show', $rental) }}" class="text-xs font-semibold text-navy-700 hover:text-navy-950">Detail</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-5 py-8 text-center text-sm text-slate-400">Belum ada sewa.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-5">{{ $rentals->links() }}</div>
@endsection
