@extends('admin.layouts.app')

@section('title', 'Pengembalian '.$rental->code)
@section('eyebrow', 'Penyewaan')

@section('content')
    @php
        $returnConfig = [
            'endDate' => $rental->end_date->toDateString(),
            'items' => $items,
            'returned_at' => $suggestedReturnedAt,
            'condition_notes' => old('condition_notes', ''),
            'penalty_amount' => old('penalty_amount', $calculated['penalty_amount']),
            'penaltyTouched' => old('penalty_amount') !== null,
        ];
    @endphp

    <div class="max-w-4xl">
        <a href="{{ route('admin.rentals.show', $rental) }}" class="text-xs font-semibold text-slate-500 hover:text-navy-900">← Kembali ke detail sewa</a>
        <h2 class="mt-2 text-xl font-semibold text-navy-950">Catat pengembalian {{ $rental->code }}</h2>
        <p class="mt-1 text-sm text-slate-500">
            {{ $rental->customer?->name }} · Acara {{ $rental->event_start_date?->translatedFormat('d M Y') }} — {{ $rental->event_end_date?->translatedFormat('d M Y') }}
            · Batas kembali <strong class="text-navy-900">{{ $rental->end_date?->translatedFormat('d M Y') }}</strong>
        </p>
        <p class="mt-1 text-xs text-slate-400">Pengembalian selalu dicatat penuh untuk seluruh item. Kembali lebih awal dari batas kembali tidak dikenakan denda dan langsung membebaskan stok.</p>

        <form method="POST" action="{{ route('admin.rentals.return.store', $rental) }}" x-data="returnForm(@js($returnConfig))" class="mt-6 grid gap-6 lg:grid-cols-[1.4fr_0.8fr]">
            @csrf

            <div class="space-y-5 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div>
                    <label for="returned_at" class="block text-sm font-medium text-navy-800">Tanggal & jam kembali <span class="text-brand-600">*</span></label>
                    <input id="returned_at" name="returned_at" type="datetime-local" required x-model="returned_at" @change="onReturnedAtChange()"
                           class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500 sm:max-w-sm">
                    <p class="mt-1 text-xs text-slate-500">Telat: <strong x-text="lateDays() + ' hari'"></strong> (dihitung dari batas kembali {{ $rental->end_date?->translatedFormat('d M Y') }})</p>
                </div>

                <div>
                    <label for="condition_notes" class="block text-sm font-medium text-navy-800">Kondisi barang & catatan</label>
                    <textarea id="condition_notes" name="condition_notes" rows="4" maxlength="2000" x-model="condition_notes" placeholder="Contoh: lengkap, tidak ada kerusakan; atau catat kerusakan ringan."
                              class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500"></textarea>
                </div>

                <div>
                    <label for="penalty_amount" class="block text-sm font-medium text-navy-800">Denda (Rp) — dapat diedit manual</label>
                    <input id="penalty_amount" name="penalty_amount" type="number" min="0" step="1" x-model.number="penalty_amount" @input="onPenaltyInput()"
                           class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500 sm:max-w-xs">
                    <div class="mt-2 flex flex-wrap items-center gap-3 text-xs text-slate-500">
                        <span>Denda otomatis: <strong x-text="rupiah(autoPenalty())"></strong></span>
                        <button type="button" @click="resetPenalty()" class="font-semibold text-navy-700 underline hover:text-navy-950">Pakai denda otomatis</button>
                    </div>
                    <p class="mt-1 text-[11px] text-slate-400">Denda otomatis = hari telat × tarif denda harian produk × qty. Ubah manual untuk denda kerusakan atau kondisi lain.</p>
                </div>

                <div class="flex flex-wrap gap-3 border-t border-slate-100 pt-5">
                    <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-emerald-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">
                        Simpan pengembalian & bebaskan stok
                    </button>
                    <a href="{{ route('admin.rentals.show', $rental) }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 px-5 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">Batal</a>
                </div>
            </div>

            <aside class="space-y-4">
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h3 class="text-sm font-semibold text-navy-950">Item yang dikembalikan</h3>
                    <ul class="mt-3 space-y-3 text-sm">
                        @foreach ($items as $item)
                            <li class="border-b border-slate-100 pb-3 last:border-0 last:pb-0">
                                <p class="font-medium text-navy-950">{{ $item['product_name'] }}</p>
                                <p class="text-xs text-slate-500">{{ $item['variant'] }} · {{ $item['qty'] }} pcs</p>
                                <p class="mt-1 text-[11px] text-slate-400">Denda {{ rupiah($item['late_fee_per_day']) }} / hari / unit</p>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div class="rounded-2xl bg-navy-950 p-5 text-white">
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-gold-400">Perhitungan denda</h3>
                    <dl class="mt-3 space-y-2 text-sm">
                        <div class="flex justify-between gap-3"><dt class="text-navy-300">Hari telat</dt><dd class="font-medium"><span x-text="lateDays()"></span> hari</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-navy-300">Denda otomatis</dt><dd class="font-medium" x-text="rupiah(autoPenalty())"></dd></div>
                        <div class="flex justify-between gap-3 border-t border-white/10 pt-2"><dt class="text-navy-200">Denda disimpan</dt><dd class="text-lg font-semibold text-gold-300" x-text="rupiah(penalty_amount)"></dd></div>
                    </dl>
                    <p class="mt-3 text-[11px] leading-relaxed text-navy-300">Grand total sewa = subtotal − diskon + denda. Nilai denda final memperbarui grand total sewa.</p>
                </div>
            </aside>
        </form>
    </div>
@endsection
