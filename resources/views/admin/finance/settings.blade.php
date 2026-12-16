@extends('admin.layouts.app')

@section('title', 'Pengaturan Keuangan')
@section('eyebrow', 'Keuangan')

@section('content')
    <div>
        <h2 class="text-xl font-semibold text-navy-950">Pengaturan Keuangan</h2>
        <p class="mt-1 text-sm text-slate-500">Hanya owner yang dapat mengubah pengaturan ini.</p>
    </div>

    <form method="POST" action="{{ route('admin.finance.settings.update') }}" class="mt-6 max-w-2xl space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
        @csrf
        @method('PUT')

        <div>
            <label for="locked_until" class="block text-xs font-semibold text-slate-600">Kunci periode keuangan s.d. tanggal</label>
            <input id="locked_until" name="locked_until" type="date" value="{{ old('locked_until', $lockedUntil) }}"
                   class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
            <p class="mt-1 text-xs text-slate-400">Kosongkan untuk membuka kembali periode. Semua aksi finansial bertanggal pada atau sebelum tanggal ini ditolak (transaksi manual, pembayaran, void, refund, deposit).</p>
            @error('locked_until') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
        </div>

        <div>
            <input type="hidden" name="allow_negative_balance" value="0">
            <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="allow_negative_balance" value="1" @checked(old('allow_negative_balance', $allowNegativeBalance))
                       class="rounded border-slate-300 text-navy-700 focus:ring-navy-500">
                Izinkan saldo akun kas negatif
            </label>
            <p class="mt-1 text-xs text-slate-400">Jika nonaktif (default), pengeluaran, transfer, refund, deposit refund, dan void pemasukan ditolak bila membuat saldo akun negatif.</p>
        </div>

        <div>
            <input type="hidden" name="require_proof_expense" value="0">
            <label class="inline-flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="require_proof_expense" value="1" @checked(old('require_proof_expense', $requireProofExpense))
                       class="rounded border-slate-300 text-navy-700 focus:ring-navy-500">
                Wajibkan lampiran bukti untuk pengeluaran manual
            </label>
            <p class="mt-1 text-xs text-slate-400">Jika aktif, setiap pengeluaran manual harus memiliki minimal satu lampiran bukti (JPG/PNG/PDF ≤ 2 MB).</p>
        </div>

        <div class="flex items-center gap-3 pt-2">
            <button type="submit" class="rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-800" onclick="return confirm('Simpan pengaturan keuangan?')">Simpan pengaturan</button>
            <a href="{{ route('admin.finance.dashboard') }}" class="text-sm font-medium text-slate-500 hover:text-navy-900">Kembali</a>
        </div>
    </form>
@endsection
