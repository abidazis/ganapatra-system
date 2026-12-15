@extends('admin.layouts.app')

@section('title', 'Detail Jadwal '.$rental['code'])
@section('eyebrow', 'Jadwal Sewa')

@section('content')
    <div class="max-w-3xl">
        <a href="{{ route('admin.schedule.index') }}" class="text-xs font-semibold text-slate-500 hover:text-navy-900">← Kembali ke jadwal</a>
        <div class="mt-2 flex flex-wrap items-center gap-3">
            <h2 class="font-mono text-xl font-semibold text-navy-950">{{ $rental['code'] }}</h2>
            <span class="inline-flex rounded-full bg-slate-100 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide text-slate-600">{{ $rental['status_label'] }}</span>
        </div>
        <p class="mt-1 text-xs text-slate-500">Tampilan ringkas jadwal tanpa data pelanggan dan nominal.</p>

        <div class="mt-6 grid gap-4 sm:grid-cols-3">
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Tanggal kirim</p>
                <p class="mt-1 text-sm font-semibold text-navy-950">{{ \Carbon\Carbon::parse($rental['start_date'])->translatedFormat('d M Y') }}</p>
            </div>
            <div class="rounded-2xl border border-navy-200 bg-navy-50 p-4 shadow-sm">
                <p class="text-[10px] font-semibold uppercase tracking-wide text-navy-500">Acara</p>
                <p class="mt-1 text-sm font-semibold text-navy-950">
                    {{ \Carbon\Carbon::parse($rental['event_start_date'])->translatedFormat('d M Y') }} —
                    {{ \Carbon\Carbon::parse($rental['event_end_date'])->translatedFormat('d M Y') }}
                </p>
            </div>
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
                <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Batas kembali</p>
                <p class="mt-1 text-sm font-semibold text-navy-950">{{ \Carbon\Carbon::parse($rental['end_date'])->translatedFormat('d M Y') }}</p>
            </div>
        </div>

        <section class="mt-6 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h3 class="text-sm font-semibold text-navy-950">Produk & qty</h3>
            <ul class="mt-4 divide-y divide-slate-100 text-sm">
                @foreach ($rental['items'] as $item)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2.5">
                        <div>
                            <p class="font-medium text-navy-950">{{ $item['product_name'] }}</p>
                            <p class="text-xs text-slate-500">{{ $item['variant'] }} @if ($item['sku']) · {{ $item['sku'] }} @endif</p>
                        </div>
                        <span class="text-sm font-semibold text-navy-950">{{ $item['qty'] }} pcs</span>
                    </li>
                @endforeach
            </ul>

            <dl class="mt-5 grid gap-4 border-t border-slate-100 pt-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-xs text-slate-400">Referrer</dt>
                    <dd class="mt-0.5 font-medium text-navy-950">{{ $rental['referrer'] ?? 'Tanpa referrer' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-slate-400">Penyiap</dt>
                    <dd class="mt-0.5 font-medium text-navy-950">
                        {{ $rental['preparers'] !== [] ? implode(', ', $rental['preparers']) : 'Tanpa penyiap' }}
                    </dd>
                </div>
            </dl>

            @can('rental.view')
                <div class="mt-5 border-t border-slate-100 pt-4">
                    <a href="{{ route('admin.rentals.show', $rental['id']) }}" class="text-xs font-semibold text-navy-700 hover:text-navy-950">Buka detail sewa lengkap →</a>
                </div>
            @endcan
        </section>
    </div>
@endsection
