@extends('admin.layouts.app')

@section('title', 'Detail Transaksi '.$transaction->code)
@section('eyebrow', 'Keuangan')

@section('content')
    @php
        $isImage = fn ($mime) => is_string($mime) && str_starts_with($mime, 'image/');
        $isPdf = fn ($mime) => $mime === 'application/pdf';
        $isManualExpense = ! $transaction->is_system && $transaction->type === \App\Enums\TransactionType::Expense;
        $withoutProof = $isManualExpense && $transaction->attachments->isEmpty();
    @endphp

    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <a href="{{ route('admin.finance.transactions.index') }}" class="text-xs font-semibold text-slate-500 hover:text-navy-900">← Daftar transaksi</a>
            <div class="mt-2 flex flex-wrap items-center gap-2">
                <h2 class="font-mono text-xl font-semibold text-navy-950">{{ $transaction->code }}</h2>
                <span class="inline-flex rounded-full px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide {{ $transaction->type === \App\Enums\TransactionType::Income ? 'bg-emerald-100 text-emerald-800' : ($transaction->type === \App\Enums\TransactionType::Expense ? 'bg-rose-50 text-rose-700' : 'bg-sky-50 text-sky-700') }}">
                    {{ $transaction->type?->label() }}
                </span>
                <span class="inline-flex rounded-full px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide {{ $transaction->is_system ? 'bg-slate-100 text-slate-600' : 'bg-sky-50 text-sky-700' }}">
                    {{ $transaction->is_system ? 'Sistem (otomatis)' : 'Manual' }}
                </span>
                @if ($transaction->isVoided())
                    <span class="inline-flex rounded-full bg-rose-50 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide text-rose-700">Void</span>
                @endif
                @if ($withoutProof)
                    <span class="inline-flex rounded-full bg-amber-50 px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide text-amber-700">Tanpa bukti</span>
                @endif
            </div>
            <p class="mt-1 text-sm text-slate-500">{{ $transaction->date?->translatedFormat('d M Y') }} · dicatat {{ $transaction->created_at?->translatedFormat('d M Y H:i') }}</p>
        </div>

        @if ($canManage)
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('admin.finance.transactions.edit', $transaction) }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Ubah</a>
            </div>
        @endif
    </div>

    @if ($transaction->isVoided())
        <div class="mt-5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
            <strong>Transaksi di-void</strong> pada {{ $transaction->voided_at?->translatedFormat('d M Y H:i') }}.
            Alasan: {{ $transaction->void_reason ?: '-' }}
            @if ($transaction->voidedBy) · oleh {{ $transaction->voidedBy->name }} @endif
        </div>
    @endif

    @if ($transaction->is_system)
        <div class="mt-5 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">
            Transaksi otomatis (sistem) hanya dapat dilihat. Koreksi dilakukan lewat modul sumbernya (pembayaran, deposit, atau pembatalan sewa).
        </div>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-[1.4fr_1fr]">
        <section class="space-y-6">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-400">Ringkasan transaksi</h3>
                <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-slate-400">Nominal</dt>
                        <dd class="mt-0.5 text-lg font-semibold {{ $transaction->isVoided() ? 'text-slate-400 line-through' : 'text-navy-950' }}">{{ rupiah($transaction->amount) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-400">Kategori</dt>
                        <dd class="mt-0.5 font-medium text-navy-950">{{ $transaction->financeCategory?->name ?? 'Transfer antar akun' }}</dd>
                        @if ($transaction->financeCategory && ! $transaction->financeCategory->affects_profit)
                            <dd class="text-xs text-slate-400">Titipan/non-laba (tidak dihitung di laba bersih)</dd>
                        @endif
                    </div>
                    <div>
                        <dt class="text-xs text-slate-400">Akun kas {{ $transaction->type === \App\Enums\TransactionType::Transfer ? 'asal' : '' }}</dt>
                        <dd class="mt-0.5 font-medium text-navy-950">{{ $transaction->cashAccount?->name ?? '-' }}</dd>
                    </div>
                    @if ($transaction->type === \App\Enums\TransactionType::Transfer)
                        <div>
                            <dt class="text-xs text-slate-400">Akun kas tujuan</dt>
                            <dd class="mt-0.5 font-medium text-navy-950">{{ $transaction->transferAccount?->name ?? '-' }}</dd>
                        </div>
                    @endif
                    <div class="sm:col-span-2">
                        <dt class="text-xs text-slate-400">Deskripsi</dt>
                        <dd class="mt-0.5 whitespace-pre-line text-slate-700">{{ $transaction->description }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-400">Sumber / referensi</dt>
                        <dd class="mt-0.5 text-slate-700">
                            @if ($reference['url'])
                                <a href="{{ $reference['url'] }}" class="font-semibold text-navy-700 hover:underline">{{ $reference['label'] }}</a>
                            @else
                                {{ $reference['label'] }}
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-400">Dicatat oleh</dt>
                        <dd class="mt-0.5 text-slate-700">{{ $transaction->creator?->name ?? 'Sistem' }}</dd>
                    </div>
                </dl>
            </div>

            @if ($canManage)
                <section class="rounded-2xl border border-rose-200 bg-rose-50/60 p-5" x-data="{ open: false }">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-sm font-semibold text-rose-800">Void transaksi</h3>
                        <button type="button" @click="open = !open" class="text-xs font-semibold text-rose-700 underline">Form void</button>
                    </div>
                    <p class="mt-1 text-xs text-rose-700">Tidak ada hapus fisik. Void dengan alasan wajib; saldo dan laporan dihitung ulang tanpa transaksi ini.</p>
                    <form method="POST" action="{{ route('admin.finance.transactions.void', $transaction) }}" class="mt-3 space-y-2" x-show="open" x-cloak
                          onsubmit="return confirm('Void transaksi ini? Tindakan ini akan tercatat di log aktivitas.')">
                        @csrf
                        <label for="void_reason" class="block text-xs font-medium text-rose-800">Alasan void <span class="text-brand-600">*</span></label>
                        <textarea id="void_reason" name="void_reason" rows="2" required maxlength="500"
                                  class="w-full rounded-xl border-rose-200 text-sm text-slate-800 focus:border-rose-500 focus:ring-rose-500">{{ old('void_reason') }}</textarea>
                        @error('void_reason') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-rose-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-rose-800">Void transaksi</button>
                    </form>
                </section>
            @endif
        </section>

        <aside class="space-y-6">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h3 class="text-sm font-semibold text-navy-950">Lampiran bukti</h3>

                @if ($canManageAttachments)
                    <form method="POST" action="{{ route('admin.finance.transactions.attachments.store', $transaction) }}" enctype="multipart/form-data" class="mt-3 space-y-2 rounded-xl bg-slate-50 p-3">
                        @csrf
                        <label for="attachments" class="block text-xs font-semibold text-slate-600">Tambah lampiran (JPG/PNG/PDF, ≤ 2 MB, maks. 5 file per transaksi)</label>
                        <input id="attachments" name="attachments[]" type="file" multiple required accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                               class="block w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs text-slate-700 file:mr-2 file:rounded-lg file:border-0 file:bg-navy-50 file:px-2.5 file:py-1 file:text-xs file:font-semibold file:text-navy-800">
                        @error('attachments') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        @error('attachments.*') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        @error('proof') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                        <button type="submit" class="rounded-xl bg-navy-950 px-3 py-2 text-xs font-semibold text-white hover:bg-navy-800">Unggah lampiran</button>
                    </form>
                @endif

                @if ($requireProofExpense && $isManualExpense)
                    <p class="mt-3 rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-800">Pengaturan keuangan mewajibkan pengeluaran manual memiliki minimal satu bukti.</p>
                @endif

                <div class="mt-4 space-y-3">
                    @forelse ($transaction->attachments as $attachment)
                        <div class="rounded-xl border border-slate-200 p-3">
                            @if ($isImage($attachment->mime))
                                <a href="{{ route('admin.finance.attachments.show', $attachment) }}" target="_blank" rel="noopener">
                                    <img src="{{ route('admin.finance.attachments.show', $attachment) }}" alt="Pratinjau {{ $attachment->original_name }}"
                                         class="h-32 w-full rounded-lg object-cover" loading="lazy">
                                </a>
                            @elseif ($isPdf($attachment->mime))
                                <div class="flex h-20 items-center justify-center rounded-lg bg-slate-50 text-xs font-semibold text-slate-500">Dokumen PDF</div>
                            @else
                                <div class="flex h-20 items-center justify-center rounded-lg bg-slate-50 text-xs font-semibold text-slate-500">Berkas</div>
                            @endif
                            <p class="mt-2 truncate text-xs font-semibold text-navy-950">{{ $attachment->original_name }}</p>
                            <p class="text-[10px] text-slate-400">{{ $attachment->mime }} · {{ number_format(((int) $attachment->size) / 1024, 0) }} KB</p>
                            <div class="mt-2 flex flex-wrap items-center gap-3">
                                <a href="{{ route('admin.finance.attachments.show', $attachment) }}" target="_blank" rel="noopener" class="text-xs font-semibold text-navy-700 hover:underline">
                                    {{ $isImage($attachment->mime) ? 'Lihat gambar' : ($isPdf($attachment->mime) ? 'Buka PDF di tab baru' : 'Lihat berkas') }}
                                </a>
                                <a href="{{ route('admin.finance.attachments.show', ['attachment' => $attachment, 'download' => 1]) }}" class="text-xs font-semibold text-slate-500 hover:underline">Unduh</a>
                                @if ($canManageAttachments)
                                    <form method="POST" action="{{ route('admin.finance.transactions.attachments.destroy', [$transaction, $attachment]) }}" onsubmit="return confirm('Hapus lampiran ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-xs font-semibold text-rose-700 hover:text-rose-900">Hapus</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="rounded-xl bg-slate-50 px-4 py-5 text-center text-xs text-slate-400">Belum ada lampiran bukti.</p>
                    @endforelse
                </div>
            </section>
        </aside>
    </div>
@endsection
