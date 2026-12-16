@extends('admin.layouts.app')

@section('title', 'Kategori Keuangan')
@section('eyebrow', 'Keuangan')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-xl font-semibold text-navy-950">Kategori Keuangan</h2>
            <p class="mt-1 text-sm text-slate-500">Kategori sistem terkunci. Kategori yang sudah dipakai transaksi tidak dapat dihapus, cukup dinonaktifkan.</p>
        </div>
        @can('transaction.manage')
            <a href="{{ route('admin.finance.categories.create') }}" class="inline-flex items-center justify-center rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">Tambah kategori</a>
        @endcan
    </div>

    <div class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Nama kategori</th>
                        <th class="px-4 py-3">Tipe</th>
                        <th class="px-4 py-3">Memengaruhi laba</th>
                        <th class="px-4 py-3">Transaksi manual</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Jumlah transaksi</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($categories as $category)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-5 py-3 font-medium text-navy-950">
                                {{ $category->name }}
                                @if ($category->is_system)
                                    <span class="ml-1 inline-flex rounded-full bg-slate-100 px-2 py-0.5 text-[9px] font-semibold uppercase tracking-wide text-slate-500">Sistem</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600">{{ $category->type?->label() }}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">{{ $category->affects_profit ? 'Ya' : 'Tidak (titipan)' }}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">{{ $category->allow_manual ? 'Boleh' : 'Hanya otomatis' }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-full px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide {{ $category->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                                    {{ $category->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600">{{ $category->transactions_count }}</td>
                            <td class="px-5 py-3 text-right">
                                @if (! $category->is_system)
                                    @can('transaction.manage')
                                        <div class="inline-flex items-center gap-3">
                                            <a href="{{ route('admin.finance.categories.edit', $category) }}" class="text-xs font-semibold text-navy-700 hover:text-navy-950">Ubah</a>
                                            <form method="POST" action="{{ route('admin.finance.categories.destroy', $category) }}" onsubmit="return confirm('Hapus kategori ini?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-xs font-semibold text-rose-700 hover:text-rose-900">Hapus</button>
                                            </form>
                                        </div>
                                    @endcan
                                @else
                                    <span class="text-xs text-slate-400">Terkunci</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-8 text-center text-sm text-slate-400">Belum ada kategori keuangan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
