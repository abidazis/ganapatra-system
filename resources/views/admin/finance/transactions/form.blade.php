@extends('admin.layouts.app')

@section('title', $mode === 'create' ? 'Tambah Transaksi' : 'Ubah Transaksi')
@section('eyebrow', 'Keuangan')

@section('content')
    <div>
        <a href="{{ route('admin.finance.transactions.index') }}" class="text-xs font-semibold text-slate-500 hover:text-navy-900">← Daftar transaksi</a>
        <h2 class="mt-2 text-xl font-semibold text-navy-950">{{ $mode === 'create' ? 'Tambah transaksi manual' : 'Ubah transaksi manual' }}</h2>
        <p class="mt-1 text-sm text-slate-500">Nominal dalam Rupiah tanpa desimal. Tanggal transaksi tidak boleh di masa depan.</p>
    </div>

    @php($currentType = old('type', $transaction->type?->value ?? 'expense'))

    <form method="POST" action="{{ $formAction }}" enctype="multipart/form-data"
          class="mt-6 max-w-3xl space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm"
          x-data="{ type: '{{ $currentType }}' }">
        @csrf
        @if ($method !== 'POST')
            @method($method)
        @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="type" class="block text-xs font-semibold text-slate-600">Tipe transaksi <span class="text-brand-600">*</span></label>
                <select id="type" name="type" x-model="type" class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                    @foreach ($types as $type)
                        <option value="{{ $type->value }}" @selected($currentType === $type->value)>{{ $type->label() }}</option>
                    @endforeach
                </select>
                @error('type') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="date" class="block text-xs font-semibold text-slate-600">Tanggal <span class="text-brand-600">*</span></label>
                <input id="date" name="date" type="date" required max="{{ now()->toDateString() }}"
                       value="{{ old('date', $transaction->date?->format('Y-m-d')) }}"
                       class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                @error('date') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label for="amount" class="block text-xs font-semibold text-slate-600">Nominal (Rp) <span class="text-brand-600">*</span></label>
                <input id="amount" name="amount" type="number" min="1" step="1" required
                       value="{{ old('amount', $transaction->amount) }}"
                       class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                @error('amount') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="cash_account_id" class="block text-xs font-semibold text-slate-600">
                    <span x-text="type === 'transfer' ? 'Akun kas asal' : 'Akun kas'"></span> <span class="text-brand-600">*</span>
                </label>
                <select id="cash_account_id" name="cash_account_id" required class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                    <option value="">Pilih akun kas</option>
                    @foreach ($accounts as $account)
                        <option value="{{ $account->id }}" @selected((string) old('cash_account_id', $transaction->cash_account_id) === (string) $account->id)>{{ $account->name }} ({{ $account->type?->label() }})</option>
                    @endforeach
                </select>
                @error('cash_account_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <div x-show="type !== 'transfer'">
            <label for="finance_category_id" class="block text-xs font-semibold text-slate-600">Kategori keuangan <span class="text-brand-600">*</span></label>
            <select id="finance_category_id" name="finance_category_id" class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                <option value="">Pilih kategori</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) old('finance_category_id', $transaction->finance_category_id) === (string) $category->id)>
                        {{ $category->name }} — {{ $category->type?->label() }}{{ $category->affects_profit ? '' : ' (titipan/non-laba)' }}
                    </option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-slate-400">Hanya kategori manual yang aktif. Kategori sistem yang hanya otomatis tidak tersedia.</p>
            @error('finance_category_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
        </div>

        <div x-show="type === 'transfer'" x-cloak>
            <label for="transfer_account_id" class="block text-xs font-semibold text-slate-600">Akun kas tujuan transfer <span class="text-brand-600">*</span></label>
            <select id="transfer_account_id" name="transfer_account_id" class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                <option value="">Pilih akun tujuan</option>
                @foreach ($accounts as $account)
                    <option value="{{ $account->id }}" @selected((string) old('transfer_account_id', $transaction->transfer_account_id) === (string) $account->id)>{{ $account->name }} ({{ $account->type?->label() }})</option>
                @endforeach
            </select>
            <p class="mt-1 text-xs text-slate-400">Transfer tidak dihitung sebagai pemasukan/pengeluaran dan tidak membutuhkan kategori.</p>
            @error('transfer_account_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="description" class="block text-xs font-semibold text-slate-600">Deskripsi <span class="text-brand-600">*</span></label>
            <textarea id="description" name="description" rows="3" required minlength="10" maxlength="1000"
                      class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">{{ old('description', $transaction->description) }}</textarea>
            <p class="mt-1 text-xs text-slate-400">Minimal 10 karakter. Untuk transaksi koreksi refund, sebutkan kode sewa terkait.</p>
            @error('description') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="attachments" class="block text-xs font-semibold text-slate-600">Lampiran bukti (opsional)</label>
            <input id="attachments" name="attachments[]" type="file" multiple accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                   class="mt-1 block w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 file:mr-3 file:rounded-lg file:border-0 file:bg-navy-50 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-navy-800">
            <p class="mt-1 text-xs text-slate-400">JPG/PNG/PDF, maksimal 2 MB per file, maksimal 5 file per transaksi, disimpan di penyimpanan privat.</p>
            @error('attachments') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            @error('attachments.*') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
            @error('proof') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
        </div>

        <div class="flex items-center gap-3 pt-2">
            <button type="submit" class="rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white hover:bg-navy-800">Simpan</button>
            <a href="{{ route('admin.finance.transactions.index') }}" class="text-sm font-medium text-slate-500 hover:text-navy-900">Batal</a>
        </div>
    </form>
@endsection
