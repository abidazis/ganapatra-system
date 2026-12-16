@extends('admin.layouts.app')

@section('title', $mode === 'create' ? 'Tambah Kategori Keuangan' : 'Ubah Kategori Keuangan')
@section('eyebrow', 'Keuangan')

@section('content')
    <div>
        <a href="{{ route('admin.finance.categories.index') }}" class="text-xs font-semibold text-slate-500 hover:text-navy-900">← Daftar kategori</a>
        <h2 class="mt-2 text-xl font-semibold text-navy-950">{{ $mode === 'create' ? 'Tambah kategori keuangan' : 'Ubah kategori keuangan' }}</h2>
    </div>

    <form method="POST" action="{{ $formAction }}" class="mt-6 max-w-2xl space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        @if ($method !== 'POST')
            @method($method)
        @endif

        <div>
            <label for="name" class="block text-xs font-semibold text-slate-600">Nama kategori <span class="text-brand-600">*</span></label>
            <input id="name" name="name" type="text" required maxlength="100" value="{{ old('name', $category->name) }}"
                   class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
            @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            @error('category') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="type" class="block text-xs font-semibold text-slate-600">Tipe <span class="text-brand-600">*</span></label>
            <select id="type" name="type" class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                @foreach ($types as $type)
                    <option value="{{ $type->value }}" @selected(old('type', $category->type?->value) === $type->value)>{{ $type->label() }}</option>
                @endforeach
            </select>
            @error('type') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
        </div>

        <div class="space-y-2">
            <input type="hidden" name="affects_profit" value="0">
            <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="affects_profit" value="1" @checked((bool) old('affects_profit', $category->affects_profit ?? true))
                       class="rounded border-slate-300 text-navy-700 focus:ring-navy-500">
                Memengaruhi laba (matikan untuk titipan seperti deposit)
            </label>

            <input type="hidden" name="is_active" value="0">
            <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="is_active" value="1" @checked((bool) old('is_active', $category->is_active ?? true))
                       class="rounded border-slate-300 text-navy-700 focus:ring-navy-500">
                Kategori aktif
            </label>
        </div>

        <div class="flex items-center gap-3 pt-2">
            <button type="submit" class="rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">Simpan</button>
            <a href="{{ route('admin.finance.categories.index') }}" class="text-sm font-medium text-slate-500 hover:text-navy-900">Batal</a>
        </div>
    </form>
@endsection
