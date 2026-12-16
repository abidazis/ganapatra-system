@extends('admin.layouts.app')

@section('title', 'Akun Kas')
@section('eyebrow', 'Keuangan')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-xl font-semibold text-navy-950">Akun Kas</h2>
            <p class="mt-1 text-sm text-slate-500">Saldo selalu dihitung dari saldo awal ditambah transaksi non-void. Akun yang sudah dipakai tidak dapat dihapus, cukup dinonaktifkan.</p>
        </div>
        <div class="flex items-center gap-3">
            <div class="rounded-2xl border border-slate-200 bg-white px-5 py-3 shadow-sm">
                <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Total saldo aktif</p>
                <p class="mt-0.5 text-lg font-semibold text-navy-950">{{ rupiah($total) }}</p>
            </div>
            @can('cashaccount.manage')
                <a href="{{ route('admin.finance.accounts.create') }}" class="inline-flex items-center justify-center rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">Tambah akun</a>
            @endcan
        </div>
    </div>

    <div class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Nama akun</th>
                        <th class="px-4 py-3">Tipe</th>
                        <th class="px-4 py-3">Nomor rekening</th>
                        <th class="px-4 py-3 text-right">Saldo awal</th>
                        <th class="px-4 py-3 text-right">Saldo terhitung</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($rows as $row)
                        @php($account = $row['account'])
                        <tr class="hover:bg-slate-50/60 {{ $account->is_active ? '' : 'opacity-70' }}">
                            <td class="px-5 py-3 font-medium text-navy-950">{{ $account->name }}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">{{ $account->type?->label() }}</td>
                            <td class="px-4 py-3 font-mono text-xs text-slate-600">{{ $row['display_number'] }}</td>
                            <td class="px-4 py-3 text-right text-xs text-slate-600">{{ rupiah($account->opening_balance) }}</td>
                            <td class="px-4 py-3 text-right font-semibold {{ $row['balance'] < 0 ? 'text-rose-600' : 'text-navy-950' }}">{{ rupiah($row['balance']) }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-full px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide {{ $account->is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">
                                    {{ $account->is_active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="px-5 py-3 text-right">
                                @can('cashaccount.manage')
                                    <div class="inline-flex items-center gap-3">
                                        <a href="{{ route('admin.finance.accounts.edit', $account) }}" class="text-xs font-semibold text-navy-700 hover:text-navy-950">Ubah</a>
                                        <form method="POST" action="{{ route('admin.finance.accounts.destroy', $account) }}" onsubmit="return confirm('Hapus akun kas ini? Akun yang sudah dipakai transaksi tidak dapat dihapus.')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-xs font-semibold text-rose-700 hover:text-rose-900">Hapus</button>
                                        </form>
                                    </div>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-8 text-center text-sm text-slate-400">Belum ada akun kas.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
