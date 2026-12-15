@extends('admin.layouts.app')

@section('title', 'Konversi Ajuan Sewa')
@section('eyebrow', 'Ajuan Sewa')

@php
    $rental = new \App\Models\Rental(['discount' => 0, 'deposit' => 0]);
    $mode = 'convert';
    $formAction = route('admin.booking-requests.convert.store', $bookingRequest);
    $method = 'POST';
    $customers = collect();
    $defaultEventStart = $defaultEventStart ?? $bookingRequest->start_date->toDateString();
    $defaultEventEnd = $defaultEventEnd ?? $bookingRequest->end_date->toDateString();
    $defaultStartDate = $defaultStartDate ?? null;
    $defaultEndDate = $defaultEndDate ?? null;
@endphp

@section('content')
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <a href="{{ route('admin.booking-requests.index') }}" class="text-xs font-semibold text-slate-500 hover:text-navy-900">← Daftar ajuan</a>
            <h2 class="mt-2 text-xl font-semibold text-navy-950">Konversi ajuan menjadi sewa draft</h2>
            <p class="mt-1 text-sm text-slate-500">
                Ajuan #{{ $bookingRequest->id }} · {{ $bookingRequest->name }} · produk: {{ $bookingRequest->product?->name ?? '-' }}
                @if ($bookingRequest->qty_note)
                    · kebutuhan: {{ $bookingRequest->qty_note }}
                @endif
            </p>
            <p class="mt-1 text-xs text-slate-400">Tanggal ajuan menjadi tanggal acara. Tanggal kirim & batas kembali dihitung otomatis dari pengaturan dan boleh diubah. Satu ajuan hanya bisa dikonversi sekali.</p>
        </div>
    </div>

    @include('admin.rentals.partials.form-fields')
@endsection
