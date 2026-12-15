@extends('admin.layouts.app')

@section('title', $category->exists ? 'Edit Kategori' : 'Tambah Kategori')
@section('eyebrow', 'Katalog')

@section('content')
    <div>
        <a href="{{ route('admin.catalog.categories.index') }}" class="text-xs font-medium text-slate-500 hover:text-navy-900">&larr; Kembali ke kategori</a>
        <h2 class="mt-1 text-xl font-semibold text-navy-950">{{ $category->exists ? 'Edit kategori' : 'Tambah kategori' }}</h2>
    </div>

    <form method="POST" action="{{ $category->exists ? route('admin.catalog.categories.update', $category) : route('admin.catalog.categories.store') }}"
          class="mt-6 max-w-2xl rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        @if ($category->exists)
            @method('PUT')
        @endif

        <div class="space-y-5">
            <div>
                <label for="name" class="block text-sm font-medium text-navy-800">Nama kategori <span class="text-brand-600">*</span></label>
                <input id="name" name="name" type="text" required maxlength="100" value="{{ old('name', $category->name) }}"
                       class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                @error('name') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="slug" class="block text-sm font-medium text-navy-800">Slug</label>
                <input id="slug" name="slug" type="text" maxlength="120" value="{{ old('slug', $category->slug) }}" placeholder="otomatis dari nama"
                       class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                @error('slug') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div>
                    <label for="type" class="block text-sm font-medium text-navy-800">Tipe <span class="text-brand-600">*</span></label>
                    <select id="type" name="type" required class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                        @foreach ($types as $type)
                            <option value="{{ $type->value }}" @selected(old('type', $category->type?->value) === $type->value)>{{ $type->label() }}</option>
                        @endforeach
                    </select>
                    @error('type') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="sort" class="block text-sm font-medium text-navy-800">Urutan</label>
                    <input id="sort" name="sort" type="number" min="0" max="9999" value="{{ old('sort', $category->sort ?? 0) }}"
                           class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                    @error('sort') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <label class="inline-flex items-center gap-2.5 text-sm text-slate-700">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $category->is_active)) class="rounded border-slate-300 text-navy-900 focus:ring-navy-500">
                Kategori aktif
            </label>
        </div>

        <div class="mt-6 flex justify-end border-t border-slate-100 pt-5">
            <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-navy-950 px-5 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">
                {{ $category->exists ? 'Simpan perubahan' : 'Buat kategori' }}
            </button>
        </div>
    </form>
@endsection
