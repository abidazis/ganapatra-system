@extends('admin.layouts.app')

@section('title', 'Invoice & Pembayaran')
@section('eyebrow', 'Keuangan')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-xl font-semibold text-navy-950">Daftar invoice</h2>
            <p class="mt-1 text-sm text-slate-500">Invoice terbit otomatis saat sewa dipesan. Pantau status pembayaran dan jatuh tempo.</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white px-5 py-3 shadow-sm">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Total piutang</p>
            <p class="mt-0.5 text-lg font-semibold text-navy-950">{{ rupiah($totalReceivable) }}</p>
        </div>
    </div>

    <form method="GET" action="{{ route('admin.invoices.index') }}" class="mt-6 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-6">
        <input type="search" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="Cari nomor invoice"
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
        <input type="date" name="date_from" value="{{ $filters['date_from'] }}" title="Dari tanggal terbit" class="rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
        <div class="flex gap-2">
            <input type="date" name="date_to" value="{{ $filters['date_to'] }}" title="Sampai tanggal terbit" class="min-w-0 flex-1 rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
            <button type="submit" class="rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">Filter</button>
        </div>
        @if ($filters['q'] !== '' || $filters['status'] !== '' || $filters['customer_id'] !== '' || $filters['date_from'] !== '' || $filters['date_to'] !== '')
            <div class="lg:col-span-6">
                <a href="{{ route('admin.invoices.index') }}" class="text-xs font-medium text-slate-500 underline hover:text-navy-900">Reset filter</a>
            </div>
        @endif
    </form>

    <div class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Nomor</th>
                        <th class="px-4 py-3">Sewa & pelanggan</th>
                        <th class="px-4 py-3">Terbit / Jatuh tempo</th>
                        <th class="px-4 py-3 text-right">Total</th>
                        <th class="px-4 py-3 text-right">Dibayar</th>
                        <th class="px-4 py-3 text-right">Sisa</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($invoices as $invoice)
                        @php
                            $statusClass = match ($invoice->status) {
                                \App\Enums\InvoiceStatus::Paid => 'bg-emerald-100 text-emerald-800',
                                \App\Enums\InvoiceStatus::Partial => 'bg-amber-50 text-amber-700',
                                \App\Enums\InvoiceStatus::Void => 'bg-rose-50 text-rose-700',
                                default => 'bg-slate-100 text-slate-700',
                            };
                            $overdue = $invoice->isOverdue();
                        @endphp
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-5 py-3 font-mono text-xs font-semibold text-navy-950">{{ $invoice->number }}</td>
                            <td class="px-4 py-3">
                                <p class="font-medium text-navy-950">{{ $invoice->rental?->customer?->name ?? '-' }}</p>
                                <p class="font-mono text-xs text-slate-400">{{ $invoice->rental?->code ?? '-' }}</p>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                {{ $invoice->issue_date?->translatedFormat('d M Y') }}
                                <br>
                                <span class="{{ $overdue ? 'font-semibold text-rose-600' : 'text-slate-400' }}">
                                    {{ $invoice->due_date?->translatedFormat('d M Y') }}
                                    @if ($overdue)
                                        · Jatuh tempo
                                    @endif
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right font-medium text-navy-950">{{ rupiah($invoice->total) }}</td>
                            <td class="px-4 py-3 text-right text-slate-600">{{ rupiah($invoice->paid) }}</td>
                            <td class="px-4 py-3 text-right font-medium {{ $invoice->remaining() > 0 ? 'text-rose-600' : 'text-slate-400' }}">{{ rupiah($invoice->remaining()) }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-full px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide {{ $statusClass }}">{{ $invoice->status?->label() }}</span>
                            </td>
                            <td class="px-5 py-3 text-right">
                                <div class="inline-flex items-center gap-3">
                                    <a href="{{ route('admin.rentals.show', $invoice->rental_id) }}" class="text-xs font-semibold text-navy-700 hover:text-navy-950">Detail sewa</a>
                                    <a href="{{ route('admin.invoices.pdf', $invoice) }}" target="_blank" class="text-xs font-semibold text-navy-700 hover:text-navy-950">PDF</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-5 py-8 text-center text-sm text-slate-400">Belum ada invoice.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-5">{{ $invoices->links() }}</div>
@endsection
