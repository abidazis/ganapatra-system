@extends('admin.layouts.app')

@section('title', 'Pelanggan')
@section('eyebrow', 'Operasional')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-xl font-semibold text-navy-950">Data pelanggan</h2>
            <p class="mt-1 text-sm text-slate-500">Kelola data pelanggan dan lihat riwayat penyewaan.</p>
        </div>
        @can('customer.manage')
            <a href="{{ route('admin.customers.create') }}" class="inline-flex items-center justify-center rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-navy-800">
                Tambah pelanggan
            </a>
        @endcan
    </div>

    <form method="GET" action="{{ route('admin.customers.index') }}" class="mt-6 flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:flex-row">
        <input type="search" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="Cari nama, institusi, atau nomor telepon"
               class="flex-1 rounded-xl border-slate-200 text-sm text-slate-800 placeholder:text-slate-400 focus:border-navy-500 focus:ring-navy-500">
        <div class="flex gap-2">
            <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">Cari</button>
            <a href="{{ route('admin.customers.index') }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">Reset</a>
        </div>
    </form>

    <div class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Nama</th>
                        <th class="px-4 py-3">Institusi</th>
                        <th class="px-4 py-3">Telepon</th>
                        <th class="px-4 py-3">Email</th>
                        <th class="px-4 py-3 text-center">Sewa</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($customers as $customer)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-5 py-3 font-semibold text-navy-950">{{ $customer->name }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $customer->institution ?: '-' }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $customer->phone }}</td>
                            <td class="px-4 py-3 text-slate-500">{{ $customer->email ?: '-' }}</td>
                            <td class="px-4 py-3 text-center text-slate-600">{{ $customer->rentals_count }}</td>
                            <td class="px-5 py-3 text-right">
                                <a href="{{ route('admin.customers.show', $customer) }}" class="text-xs font-semibold text-navy-700 hover:text-navy-950">Detail</a>
                                @can('customer.manage')
                                    <a href="{{ route('admin.customers.edit', $customer) }}" class="ml-3 text-xs font-semibold text-navy-700 hover:text-navy-950">Ubah</a>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-8 text-center text-sm text-slate-400">Belum ada pelanggan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-5">{{ $customers->links() }}</div>
@endsection
