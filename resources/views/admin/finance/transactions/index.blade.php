@extends('admin.layouts.app')

@section('title', 'Transaksi Keuangan')
@section('eyebrow', 'Keuangan')

@section('content')
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h2 class="text-xl font-semibold text-navy-950">Transaksi Keuangan</h2>
            <p class="mt-1 text-sm text-slate-500">Pemasukan, pengeluaran, dan transfer antar akun kas. Transaksi otomatis (sistem) hanya dapat dilihat; koreksi lewat modul sumbernya.</p>
        </div>
        @if ($canManage)
            <a href="{{ route('admin.finance.transactions.create') }}" class="inline-flex items-center justify-center rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">Tambah transaksi</a>
        @endif
    </div>

    <form method="GET" action="{{ route('admin.finance.transactions.index') }}" class="mt-6 grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-4">
        <input type="search" name="q" value="{{ $filters['q'] }}" maxlength="100" placeholder="Cari kode atau deskripsi"
               class="rounded-xl border-slate-200 text-sm text-slate-800 placeholder:text-slate-400 focus:border-navy-500 focus:ring-navy-500 lg:col-span-2">
        <select name="type" class="rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
            <option value="">Semua tipe</option>
            @foreach ($types as $type)
                <option value="{{ $type->value }}" @selected($filters['type'] === $type->value)>{{ $type->label() }}</option>
            @endforeach
        </select>
        <select name="source" class="rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
            <option value="">Semua sumber</option>
            <option value="manual" @selected($filters['source'] === 'manual')>Manual</option>
            <option value="system" @selected($filters['source'] === 'system')>Sistem (otomatis)</option>
        </select>
        <select name="account_id" class="rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
            <option value="">Semua akun kas</option>
            @foreach ($accounts as $account)
                <option value="{{ $account->id }}" @selected($filters['account_id'] === (string) $account->id)>{{ $account->name }}{{ $account->is_active ? '' : ' (nonaktif)' }}</option>
            @endforeach
        </select>
        <select name="category_id" class="rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
            <option value="">Semua kategori</option>
            @foreach ($categories as $category)
                <option value="{{ $category->id }}" @selected($filters['category_id'] === (string) $category->id)>{{ $category->name }} ({{ $category->type?->label() }})</option>
            @endforeach
        </select>
        <input type="date" name="date_from" value="{{ $filters['date_from'] }}" title="Dari tanggal"
               class="rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
        <div class="flex gap-2">
            <input type="date" name="date_to" value="{{ $filters['date_to'] }}" title="Sampai tanggal"
                   class="min-w-0 flex-1 rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
            <button type="submit" class="rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">Filter</button>
        </div>
        <div class="lg:col-span-4">
            <a href="{{ route('admin.finance.transactions.index') }}" class="text-xs font-medium text-slate-500 underline hover:text-navy-900">Reset filter</a>
        </div>
    </form>

    <div class="mt-5 grid gap-3 sm:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Pemasukan (hasil filter, non-void)</p>
            <p class="mt-1 text-base font-semibold text-emerald-700">{{ rupiah($totals['income']) }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Pengeluaran (hasil filter, non-void)</p>
            <p class="mt-1 text-base font-semibold text-rose-700">{{ rupiah($totals['expense']) }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white px-4 py-3 shadow-sm">
            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Selisih</p>
            <p class="mt-1 text-base font-semibold {{ $totals['net'] < 0 ? 'text-rose-700' : 'text-navy-950' }}">{{ rupiah($totals['net']) }}</p>
        </div>
    </div>

    <div class="mt-6 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-100 text-sm">
                <thead class="bg-slate-50 text-left text-[10px] font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Tanggal</th>
                        <th class="px-4 py-3">Kode</th>
                        <th class="px-4 py-3">Tipe &amp; kategori</th>
                        <th class="px-4 py-3">Akun kas</th>
                        <th class="px-4 py-3">Deskripsi</th>
                        <th class="px-4 py-3 text-right">Nominal</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($transactions as $transaction)
                        @php
                            $isExpenseManual = ! $transaction->is_system
                                && $transaction->type === \App\Enums\TransactionType::Expense;
                            $withoutProof = $isExpenseManual && $transaction->attachments_count === 0;
                            $typeClass = match ($transaction->type) {
                                \App\Enums\TransactionType::Income => 'text-emerald-700',
                                \App\Enums\TransactionType::Expense => 'text-rose-700',
                                default => 'text-navy-700',
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/60 {{ $transaction->isVoided() ? 'opacity-60' : '' }}">
                            <td class="px-5 py-3 text-xs text-slate-600">{{ $transaction->date?->translatedFormat('d M Y') }}</td>
                            <td class="px-4 py-3 font-mono text-xs font-semibold">
                                <a href="{{ route('admin.finance.transactions.show', $transaction) }}" class="text-navy-800 hover:underline {{ $transaction->isVoided() ? 'line-through' : '' }}">{{ $transaction->code }}</a>
                            </td>
                            <td class="px-4 py-3 text-xs">
                                <span class="font-semibold {{ $typeClass }}">{{ $transaction->type?->label() }}</span>
                                <span class="block text-slate-500">{{ $transaction->financeCategory?->name ?? 'Transfer antar akun' }}</span>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                @if ($transaction->type === \App\Enums\TransactionType::Transfer)
                                    {{ $transaction->cashAccount?->name ?? '-' }} → {{ $transaction->transferAccount?->name ?? '-' }}
                                @else
                                    {{ $transaction->cashAccount?->name ?? '-' }}
                                @endif
                            </td>
                            <td class="max-w-xs truncate px-4 py-3 text-xs text-slate-600">{{ $transaction->description }}</td>
                            <td class="px-4 py-3 text-right text-xs font-semibold {{ $transaction->isVoided() ? 'text-slate-400 line-through' : 'text-navy-950' }}">{{ rupiah($transaction->amount) }}</td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-1">
                                    @if ($transaction->isVoided())
                                        <span class="inline-flex rounded-full bg-rose-50 px-2 py-0.5 text-[9px] font-semibold uppercase tracking-wide text-rose-700">Void</span>
                                    @endif
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-[9px] font-semibold uppercase tracking-wide {{ $transaction->is_system ? 'bg-slate-100 text-slate-600' : 'bg-sky-50 text-sky-700' }}">{{ $transaction->is_system ? 'Sistem' : 'Manual' }}</span>
                                    @if ($withoutProof && ! $transaction->isVoided())
                                        <span class="inline-flex rounded-full bg-amber-50 px-2 py-0.5 text-[9px] font-semibold uppercase tracking-wide text-amber-700">Tanpa bukti</span>
                                    @endif
                                    @if ($transaction->attachments_count > 0)
                                        <span class="inline-flex rounded-full bg-emerald-50 px-2 py-0.5 text-[9px] font-semibold uppercase tracking-wide text-emerald-700">{{ $transaction->attachments_count }} bukti</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-5 py-3 text-right">
                                <div class="inline-flex items-center gap-3">
                                    <a href="{{ route('admin.finance.transactions.show', $transaction) }}" class="text-xs font-semibold text-navy-700 hover:text-navy-950">Detail</a>
                                    @if ($canManage && ! $transaction->is_system && ! $transaction->isVoided())
                                        <a href="{{ route('admin.finance.transactions.edit', $transaction) }}" class="text-xs font-semibold text-navy-700 hover:text-navy-950">Ubah</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-5 py-8 text-center text-sm text-slate-400">Belum ada transaksi sesuai filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="mt-5">{{ $transactions->links() }}</div>
@endsection
