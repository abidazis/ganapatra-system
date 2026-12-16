@extends('admin.layouts.app')

@section('title', $mode === 'create' ? 'Tambah Akun Kas' : 'Ubah Akun Kas')
@section('eyebrow', 'Keuangan')

@section('content')
    <div>
        <a href="{{ route('admin.finance.accounts.index') }}" class="text-xs font-semibold text-slate-500 hover:text-navy-900">← Daftar akun kas</a>
        <h2 class="mt-2 text-xl font-semibold text-navy-950">{{ $mode === 'create' ? 'Tambah akun kas' : 'Ubah akun kas' }}</h2>
    </div>

    <form method="POST" action="{{ $formAction }}"
          class="mt-6 max-w-2xl space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"
          @if ($mode === 'edit' && $isOwner) onsubmit="return confirm('Simpan perubahan akun kas? Perubahan saldo awal akan dicatat di log aktivitas.')" @endif>
        @csrf
        @if ($method !== 'POST')
            @method($method)
        @endif

        <div>
            <label for="name" class="block text-xs font-semibold text-slate-600">Nama akun <span class="text-brand-600">*</span></label>
            <input id="name" name="name" type="text" required maxlength="100" value="{{ old('name', $account->name) }}"
                   class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
            @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="type" class="block text-xs font-semibold text-slate-600">Tipe akun <span class="text-brand-600">*</span></label>
                <select id="type" name="type" class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                    @foreach ($types as $type)
                        <option value="{{ $type->value }}" @selected(old('type', $account->type?->value) === $type->value)>{{ $type->label() }}</option>
                    @endforeach
                </select>
                @error('type') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="account_number" class="block text-xs font-semibold text-slate-600">Nomor rekening (opsional)</label>
                <input id="account_number" name="account_number" type="text" maxlength="60" value="{{ old('account_number', $account->account_number) }}"
                       class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                @error('account_number') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <div>
            <label for="opening_balance" class="block text-xs font-semibold text-slate-600">Saldo awal (Rp)</label>
            @if ($isOwner)
                <input id="opening_balance" name="opening_balance" type="number" min="0" step="1"
                       value="{{ old('opening_balance', $account->opening_balance ?? 0) }}"
                       class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                <p class="mt-1 text-xs text-slate-400">Perubahan saldo awal hanya dapat dilakukan owner dan tercatat di log aktivitas.</p>
            @else
                <p class="mt-1 rounded-xl bg-slate-50 px-4 py-2.5 text-sm text-slate-700">{{ rupiah($account->opening_balance ?? 0) }}</p>
                <p class="mt-1 text-xs text-slate-400">Hanya owner yang dapat mengubah saldo awal.</p>
            @endif
            @if ($mode === 'edit' && isset($balance))
                <p class="mt-2 text-xs text-slate-500">Saldo terhitung saat ini: <strong class="text-navy-900">{{ rupiah($balance) }}</strong></p>
            @endif
            @error('opening_balance') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            @error('is_active') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
        </div>

        <div>
            <input type="hidden" name="is_active" value="0">
            <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="is_active" value="1" @checked((bool) old('is_active', $account->is_active ?? true))
                       class="rounded border-slate-300 text-navy-700 focus:ring-navy-500">
                Akun aktif
            </label>
            <p class="mt-1 text-xs text-slate-400">Akun hanya dapat dinonaktifkan bila saldonya nol. Akun nonaktif tetap muncul di laporan/riwayat.</p>
        </div>

        <div class="flex items-center gap-3 pt-2">
            <button type="submit" class="rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">Simpan</button>
            <a href="{{ route('admin.finance.accounts.index') }}" class="text-sm font-medium text-slate-500 hover:text-navy-900">Batal</a>
        </div>
    </form>
@endsection
