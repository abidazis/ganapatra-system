@extends('admin.layouts.app')

@section('title', 'Detail Pelanggan')
@section('eyebrow', 'Pelanggan')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <a href="{{ route('admin.customers.index') }}" class="text-xs font-semibold text-slate-500 hover:text-navy-900">← Daftar pelanggan</a>
            <h2 class="mt-2 text-xl font-semibold text-navy-950">{{ $customer->name }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ $customer->institution ?: 'Tanpa institusi' }}</p>
        </div>
        @can('customer.manage')
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('admin.customers.edit', $customer) }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">Ubah</a>
                <form method="POST" action="{{ route('admin.customers.destroy', $customer) }}" onsubmit="return confirm('Hapus pelanggan ini? Penghapusan ditolak bila pelanggan memiliki riwayat sewa.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="inline-flex items-center justify-center rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-sm font-semibold text-rose-700 hover:bg-rose-100">Hapus</button>
                </form>
            </div>
        @endcan
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h3 class="text-sm font-semibold text-navy-950">Kontak & data</h3>
            <dl class="mt-4 space-y-3 text-sm">
                <div>
                    <dt class="text-xs text-slate-400">Telepon / WhatsApp</dt>
                    <dd class="mt-0.5 font-medium text-navy-950">{{ $customer->phone }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-400">Email</dt>
                    <dd class="mt-0.5 text-slate-700">{{ $customer->email ?: '-' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-400">Alamat</dt>
                    <dd class="mt-0.5 whitespace-pre-line text-slate-700">{{ $customer->address ?: '-' }}</dd>
                </div>
                @if ($canManageIdentity)
                    <div>
                        <dt class="text-xs text-slate-400">Nomor KTP</dt>
                        <dd class="mt-0.5 font-mono text-slate-700">{{ $customer->maskedIdCardNo() ?: '-' }}</dd>
                    </div>
                @endif
                <div>
                    <dt class="text-xs text-slate-400">Catatan</dt>
                    <dd class="mt-0.5 whitespace-pre-line text-slate-700">{{ $customer->notes ?: '-' }}</dd>
                </div>
            </dl>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm lg:col-span-2">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-semibold text-navy-950">Riwayat sewa</h3>
                    <p class="mt-1 text-xs text-slate-500">{{ $customer->rentals->count() }} sewa tercatat.</p>
                </div>
                @can('rental.manage')
                    <a href="{{ route('admin.rentals.create', ['customer_id' => $customer->id]) }}" class="rounded-xl bg-navy-950 px-3.5 py-2 text-xs font-semibold text-white hover:bg-navy-800">Buat sewa</a>
                @endcan
            </div>

            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-100 text-sm">
                    <thead class="text-left text-[10px] font-semibold uppercase tracking-wide text-slate-400">
                        <tr>
                            <th class="pb-2 pr-3">Kode</th>
                            <th class="px-3 pb-2">Acara</th>
                            <th class="px-3 pb-2">Kirim — Kembali</th>
                            <th class="px-3 pb-2">Status</th>
                            <th class="pb-2 pl-3 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($customer->rentals as $rental)
                            <tr>
                                <td class="py-2.5 pr-3 font-semibold text-navy-950">
                                    @can('rental.view')
                                        <a href="{{ route('admin.rentals.show', $rental) }}" class="hover:underline">{{ $rental->code }}</a>
                                    @else
                                        {{ $rental->code }}
                                    @endcan
                                </td>
                                <td class="px-3 py-2.5 text-xs text-slate-600">
                                    {{ $rental->event_start_date?->translatedFormat('d M Y') }} — {{ $rental->event_end_date?->translatedFormat('d M Y') }}
                                </td>
                                <td class="px-3 py-2.5 text-xs text-slate-600">
                                    {{ $rental->start_date?->translatedFormat('d M Y') }} — {{ $rental->end_date?->translatedFormat('d M Y') }}
                                </td>
                                <td class="px-3 py-2.5 text-xs text-slate-600">{{ $rental->status?->label() }}</td>
                                <td class="py-2.5 pl-3 text-right font-medium text-navy-950">{{ rupiah($rental->grand_total) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-6 text-center text-xs text-slate-400">Belum ada riwayat sewa.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
@endsection
