@extends('admin.layouts.app')

@section('title', 'Ajuan Sewa')
@section('eyebrow', 'Operasional')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-xl font-semibold text-navy-950">Ajuan sewa dari landing page</h2>
            <p class="mt-1 text-sm text-slate-500">Tindak lanjuti ajuan, ubah status, dan konversi menjadi sewa draft.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('admin.booking-requests.index') }}" class="mt-6 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-4">
        <input type="search" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="Cari nama, telepon, atau email"
               class="rounded-xl border-slate-200 text-sm text-slate-800 placeholder:text-slate-400 focus:border-navy-500 focus:ring-navy-500 lg:col-span-2">
        <select name="status" class="rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
            <option value="">Semua status</option>
            @foreach ($statuses as $status)
                <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
            @endforeach
        </select>
        <div class="flex gap-2">
            <button type="submit" class="flex-1 rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">Filter</button>
            <a href="{{ route('admin.booking-requests.index') }}" class="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">Reset</a>
        </div>
    </form>

    <div class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Masuk</th>
                        <th class="px-4 py-3">Pemohon</th>
                        <th class="px-4 py-3">Produk & kebutuhan</th>
                        <th class="px-4 py-3">Tanggal acara</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($bookingRequests as $booking)
                        @php
                            $statusClass = match ($booking->status) {
                                \App\Enums\BookingRequestStatus::Baru => 'bg-amber-50 text-amber-700',
                                \App\Enums\BookingRequestStatus::Contacted => 'bg-sky-50 text-sky-700',
                                \App\Enums\BookingRequestStatus::Converted => 'bg-emerald-50 text-emerald-700',
                                \App\Enums\BookingRequestStatus::Rejected => 'bg-rose-50 text-rose-700',
                            };
                            $canConvert = in_array($booking->status, [\App\Enums\BookingRequestStatus::Baru, \App\Enums\BookingRequestStatus::Contacted], true)
                                && $booking->converted_rental_id === null;
                        @endphp
                        <tr class="align-top hover:bg-slate-50/60">
                            <td class="px-5 py-3 text-xs text-slate-500">
                                {{ $booking->created_at?->translatedFormat('d M Y') }}<br>{{ $booking->created_at?->format('H:i') }}
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-navy-950">{{ $booking->name }}</p>
                                <p class="text-xs text-slate-500">{{ $booking->phone }}</p>
                                @if ($booking->email)
                                    <p class="text-xs text-slate-400">{{ $booking->email }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <p class="text-slate-700">{{ $booking->product?->name ?? '-' }}</p>
                                @if ($booking->qty_note)
                                    <p class="text-xs text-slate-500">Kebutuhan: {{ $booking->qty_note }}</p>
                                @endif
                                @if ($booking->message)
                                    <p class="mt-1 max-w-xs text-xs text-slate-400">{{ \Illuminate\Support\Str::limit($booking->message, 120) }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                {{ $booking->start_date?->translatedFormat('d M Y') }}<br>
                                <span class="text-slate-400">s/d {{ $booking->end_date?->translatedFormat('d M Y') }}</span>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-full px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide {{ $statusClass }}">{{ $booking->status?->label() }}</span>
                                @if ($booking->converted_rental_id)
                                    <p class="mt-1.5 text-[11px] text-slate-500">Sewa #{{ $booking->converted_rental_id }}</p>
                                    @can('rental.view')
                                        <a href="{{ route('admin.rentals.show', $booking->converted_rental_id) }}" class="text-[11px] font-semibold text-navy-700 hover:text-navy-950">Lihat sewa →</a>
                                    @endcan
                                @endif
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex flex-col items-end gap-2">
                                    @if ($booking->status !== \App\Enums\BookingRequestStatus::Converted)
                                        <form method="POST" action="{{ route('admin.booking-requests.status.update', $booking) }}" class="flex items-center gap-1.5">
                                            @csrf
                                            @method('PATCH')
                                            <select name="status" class="rounded-lg border-slate-200 py-1.5 pl-2 pr-6 text-xs text-slate-700 focus:border-navy-500 focus:ring-navy-500">
                                                @foreach ($statuses as $status)
                                                    @if ($status !== \App\Enums\BookingRequestStatus::Converted)
                                                        <option value="{{ $status->value }}" @selected($booking->status === $status)>{{ $status->label() }}</option>
                                                    @endif
                                                @endforeach
                                            </select>
                                            <button type="submit" class="rounded-lg border border-slate-200 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Simpan</button>
                                        </form>
                                    @endif
                                    @if ($canConvert)
                                        <a href="{{ route('admin.booking-requests.convert.create', $booking) }}" class="inline-flex items-center justify-center rounded-xl bg-navy-950 px-3.5 py-2 text-xs font-semibold text-white hover:bg-navy-800">Jadikan Sewa</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-8 text-center text-sm text-slate-400">Belum ada ajuan sewa.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-5">{{ $bookingRequests->links() }}</div>
@endsection
