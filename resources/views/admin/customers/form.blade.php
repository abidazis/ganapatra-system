@extends('admin.layouts.app')

@section('title', $customer->exists ? 'Ubah Pelanggan' : 'Tambah Pelanggan')
@section('eyebrow', 'Pelanggan')

@section('content')
    <div class="max-w-3xl">
        <div class="flex items-center justify-between gap-4">
            <div>
                <h2 class="text-xl font-semibold text-navy-950">{{ $customer->exists ? 'Ubah data pelanggan' : 'Tambah pelanggan baru' }}</h2>
                <p class="mt-1 text-sm text-slate-500">Nomor KTP disimpan terenkripsi dan hanya ditampilkan termasking.</p>
            </div>
            <a href="{{ route('admin.customers.index') }}" class="text-xs font-semibold text-slate-500 hover:text-navy-900">← Kembali</a>
        </div>

        <form method="POST" action="{{ $customer->exists ? route('admin.customers.update', $customer) : route('admin.customers.store') }}" class="mt-6 space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            @csrf
            @if ($customer->exists)
                @method('PUT')
            @endif

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="name" class="block text-sm font-medium text-navy-800">Nama lengkap <span class="text-brand-600">*</span></label>
                    <input id="name" name="name" type="text" required maxlength="150" value="{{ old('name', $customer->name) }}"
                           class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                </div>
                <div>
                    <label for="institution" class="block text-sm font-medium text-navy-800">Institusi / sekolah / instansi</label>
                    <input id="institution" name="institution" type="text" maxlength="150" value="{{ old('institution', $customer->institution) }}"
                           class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="phone" class="block text-sm font-medium text-navy-800">Nomor telepon / WhatsApp <span class="text-brand-600">*</span></label>
                    <input id="phone" name="phone" type="text" required maxlength="20" value="{{ old('phone', $customer->phone) }}" placeholder="0812-3456-7890"
                           class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                    <p class="mt-1 text-[11px] text-slate-400">Jika nomor sudah terdaftar, sistem memberi peringatan tanpa memblokir penyimpanan.</p>
                </div>
                <div>
                    <label for="email" class="block text-sm font-medium text-navy-800">Email</label>
                    <input id="email" name="email" type="email" maxlength="100" value="{{ old('email', $customer->email) }}"
                           class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                </div>
            </div>

            <div>
                <label for="address" class="block text-sm font-medium text-navy-800">Alamat</label>
                <textarea id="address" name="address" rows="3" maxlength="1000"
                          class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">{{ old('address', $customer->address) }}</textarea>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="id_card_no" class="block text-sm font-medium text-navy-800">Nomor KTP (opsional)</label>
                    <input id="id_card_no" name="id_card_no" type="text" maxlength="32" value="{{ old('id_card_no', $customer->id_card_no) }}"
                           class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                </div>
                <div>
                    <label for="notes" class="block text-sm font-medium text-navy-800">Catatan</label>
                    <textarea id="notes" name="notes" rows="2" maxlength="1000"
                              class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">{{ old('notes', $customer->notes) }}</textarea>
                </div>
            </div>

            <div class="flex flex-wrap gap-3 border-t border-slate-100 pt-5">
                <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-navy-950 px-5 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">
                    Simpan pelanggan
                </button>
                <a href="{{ route('admin.customers.index') }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 px-5 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">Batal</a>
            </div>
        </form>
    </div>
@endsection
