@extends('admin.layouts.app')

@section('title', $mode === 'edit' ? 'Ubah Sewa' : 'Buat Sewa')
@section('eyebrow', 'Penyewaan')

@section('content')
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <a href="{{ $mode === 'edit' ? route('admin.rentals.show', $rental) : route('admin.rentals.index') }}" class="text-xs font-semibold text-slate-500 hover:text-navy-900">← Kembali</a>
            <h2 class="mt-2 text-xl font-semibold text-navy-950">{{ $mode === 'edit' ? 'Ubah sewa '.$rental->code : 'Buat sewa baru' }}</h2>
            <p class="mt-1 text-sm text-slate-500">Sewa baru tersimpan sebagai draft. Stok baru terkunci setelah tombol “Pesan” dijalankan.</p>
        </div>
    </div>

    @include('admin.rentals.partials.form-fields')
@endsection
