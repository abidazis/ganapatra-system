@extends('admin.layouts.app')

@section('title', 'Detail Sewa '.$rental->code)
@section('eyebrow', 'Penyewaan')

@section('content')
    @php
        $statusClass = match ($rental->status) {
            \App\Enums\RentalStatus::Draft => 'bg-slate-100 text-slate-700',
            \App\Enums\RentalStatus::Booked => 'bg-sky-50 text-sky-700',
            \App\Enums\RentalStatus::PickedUp => 'bg-amber-50 text-amber-700',
            \App\Enums\RentalStatus::Returned => 'bg-emerald-50 text-emerald-700',
            \App\Enums\RentalStatus::Completed => 'bg-emerald-100 text-emerald-800',
            \App\Enums\RentalStatus::Cancelled => 'bg-rose-50 text-rose-700',
        };
        $preparerRows = $preparers->map(fn ($row) => [
            'member_id' => (int) $row->member_id,
            'weight' => (int) $row->weight,
        ])->values()->all();
    @endphp

    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <a href="{{ route('admin.rentals.index') }}" class="text-xs font-semibold text-slate-500 hover:text-navy-900">← Daftar penyewaan</a>
            <div class="mt-2 flex flex-wrap items-center gap-3">
                <h2 class="font-mono text-xl font-semibold text-navy-950">{{ $rental->code }}</h2>
                <span class="inline-flex rounded-full px-2.5 py-1 text-[10px] font-semibold uppercase tracking-wide {{ $statusClass }}">{{ $rental->status?->label() }}</span>
                <span class="text-xs text-slate-400">Sumber: {{ $rental->source?->label() }}</span>
            </div>
            <p class="mt-1 text-sm text-slate-500">Dibuat oleh {{ $rental->creator?->name ?? 'Sistem' }} · {{ $rental->created_at?->translatedFormat('d M Y H:i') }}</p>
        </div>

        <div class="flex flex-wrap gap-2">
            @if ($canUpdate)
                <a href="{{ route('admin.rentals.edit', $rental) }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Ubah</a>
            @endif
            @if ($canBook)
                <form method="POST" action="{{ route('admin.rentals.book', $rental) }}" onsubmit="return confirm('Pesan sewa ini? Stok akan dikunci untuk masa sewa.')">
                    @csrf
                    <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-navy-950 px-3.5 py-2 text-xs font-semibold text-white hover:bg-navy-800">Pesan (kunci stok)</button>
                </form>
            @endif
            @if ($canPickUp)
                <form method="POST" action="{{ route('admin.rentals.pick-up', $rental) }}" onsubmit="return confirm(@js($dpShortfallWarning ? 'Tandai barang sudah dikirim/diserahkan? Peringatan: '.$dpShortfallWarning : 'Tandai barang sudah dikirim/diserahkan?'))">
                    @csrf
                    <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-amber-500 px-3.5 py-2 text-xs font-semibold text-white hover:bg-amber-600">Dikirim / Diserahkan</button>
                </form>
            @endif
            @if ($canReturn)
                <a href="{{ route('admin.rentals.return.create', $rental) }}" class="inline-flex items-center justify-center rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white hover:bg-emerald-700">Catat pengembalian</a>
            @endif
            @if ($canComplete)
                <form method="POST" action="{{ route('admin.rentals.complete', $rental) }}" onsubmit="return confirm('Tandai sewa selesai (maintenance beres)?')">
                    @csrf
                    <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-emerald-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-emerald-800">Selesai (maintenance beres)</button>
                </form>
            @endif
            @if ($canDelete)
                <form method="POST" action="{{ route('admin.rentals.destroy', $rental) }}" onsubmit="return confirm('Hapus permanen sewa draft ini?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="inline-flex items-center justify-center rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-100">Hapus draft</button>
                </form>
            @endif
        </div>
    </div>

    @if ($rental->status === \App\Enums\RentalStatus::Cancelled)
        <div class="mt-5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
            Sewa dibatalkan pada {{ $rental->cancelled_at?->translatedFormat('d M Y H:i') }}. Alasan: {{ $rental->cancel_reason ?: '-' }}
            @if (($rental->refunded_amount ?? 0) > 0 || ($rental->forfeited_amount ?? 0) > 0)
                <p class="mt-1 text-xs text-rose-700">
                    Pembayaran aktif: dikembalikan <strong>{{ rupiah($rental->refunded_amount) }}</strong>,
                    DP hangus (masuk Kas Umum) <strong>{{ rupiah($rental->forfeited_amount) }}</strong>.
                </p>
            @endif
        </div>
    @endif

    @if ($dpShortfallWarning)
        <div class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <strong>Peringatan DP:</strong> {{ $dpShortfallWarning }}
        </div>
    @endif

    @if ($depositPendingWarning)
        <div class="mt-5 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <strong>Deposit belum dikembalikan.</strong> Masih ada saldo deposit ditahan sebesar {{ rupiah($heldDeposit) }}.
        </div>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-[1.55fr_0.85fr]">
        <div class="space-y-6">
            <section class="grid gap-4 sm:grid-cols-2">
                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-400">Pelanggan</h3>
                    <p class="mt-2 text-base font-semibold text-navy-950">{{ $rental->customer?->name ?? '-' }}</p>
                    @if ($rental->customer?->institution)
                        <p class="text-xs text-slate-500">{{ $rental->customer->institution }}</p>
                    @endif
                    <dl class="mt-3 space-y-1.5 text-xs text-slate-600">
                        <div><span class="text-slate-400">Telepon:</span> {{ $rental->customer?->phone ?? '-' }}</div>
                        <div><span class="text-slate-400">Email:</span> {{ $rental->customer?->email ?: '-' }}</div>
                        <div><span class="text-slate-400">Alamat:</span> {{ $rental->customer?->address ?: '-' }}</div>
                    </dl>
                    @can('customer.view')
                        <a href="{{ route('admin.customers.show', $rental->customer) }}" class="mt-3 inline-block text-xs font-semibold text-navy-700 hover:text-navy-950">Lihat pelanggan →</a>
                    @endcan
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-slate-400">Tanggal</h3>
                    <dl class="mt-3 space-y-2 text-sm">
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-slate-500">Acara</dt>
                            <dd class="text-right font-medium text-navy-950">
                                {{ $rental->event_start_date?->translatedFormat('d M Y') }} — {{ $rental->event_end_date?->translatedFormat('d M Y') }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-slate-500">Tanggal kirim</dt>
                            <dd class="font-medium text-navy-950">{{ $rental->start_date?->translatedFormat('d M Y') }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-slate-500">Batas kembali</dt>
                            <dd class="font-medium text-navy-950">{{ $rental->end_date?->translatedFormat('d M Y') }}</dd>
                        </div>
                        @if ($rental->picked_up_at)
                            <div class="flex items-center justify-between gap-3 border-t border-slate-100 pt-2">
                                <dt class="text-slate-500">Dikirim/diserahkan</dt>
                                <dd class="text-right text-xs text-slate-700">{{ $rental->picked_up_at->translatedFormat('d M Y H:i') }} · {{ $rental->pickedUpBy?->name ?? '-' }}</dd>
                            </div>
                        @endif
                    </dl>
                </div>
            </section>

            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold text-navy-950">Item sewa</h3>
                    <span class="text-xs text-slate-500">{{ $pricingMode === 'per_day' ? 'Harga per hari (jumlah hari acara)' : 'Harga per paket' }}</span>
                </div>
                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-100 text-sm">
                        <thead class="text-left text-[10px] font-semibold uppercase tracking-wide text-slate-400">
                            <tr>
                                <th class="pb-2 pr-3">Produk / varian</th>
                                <th class="px-3 pb-2">SKU</th>
                                <th class="px-3 pb-2 text-center">Qty</th>
                                <th class="px-3 pb-2 text-right">{{ $pricingMode === 'per_day' ? 'Harga / hari' : 'Harga / paket' }}</th>
                                <th class="px-3 pb-2 text-center">Hari</th>
                                <th class="pb-2 pl-3 text-right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($rental->items as $item)
                                <tr>
                                    <td class="py-2.5 pr-3">
                                        <p class="font-medium text-navy-950">{{ $item->variant?->product?->name ?? '-' }}</p>
                                        <p class="text-xs text-slate-400">{{ collect([$item->variant?->size, $item->variant?->color])->filter()->implode(' / ') ?: '-' }}</p>
                                    </td>
                                    <td class="px-3 py-2.5 font-mono text-xs text-slate-500">{{ $item->variant?->sku ?? '-' }}</td>
                                    <td class="px-3 py-2.5 text-center text-slate-700">{{ $item->qty }}</td>
                                    <td class="px-3 py-2.5 text-right text-slate-700">{{ rupiah($item->price_per_day) }}</td>
                                    <td class="px-3 py-2.5 text-center text-slate-600">{{ $pricingMode === 'per_day' ? $item->days : '—' }}</td>
                                    <td class="py-2.5 pl-3 text-right font-semibold text-navy-950">{{ rupiah($item->line_total) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-6 text-center text-xs text-slate-400">Belum ada item.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <dl class="mt-5 ml-auto max-w-sm space-y-2 border-t border-slate-100 pt-4 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Subtotal</dt><dd class="font-medium text-navy-950">{{ rupiah($rental->subtotal) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Diskon</dt><dd class="font-medium text-rose-600">- {{ rupiah($rental->discount) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Denda</dt><dd class="font-medium text-navy-950">{{ rupiah($rental->penalty_total) }}</dd></div>
                    <div class="flex justify-between gap-3 border-t border-slate-100 pt-2"><dt class="font-semibold text-navy-900">Grand total</dt><dd class="text-base font-semibold text-navy-950">{{ rupiah($rental->grand_total) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Deposit (terpisah)</dt><dd class="font-medium text-slate-700">{{ rupiah($rental->deposit) }}</dd></div>
                </dl>

                @if ($rental->notes)
                    <div class="mt-4 rounded-xl bg-slate-50 p-3 text-xs leading-relaxed text-slate-600">
                        <span class="font-semibold text-slate-700">Catatan:</span> {{ $rental->notes }}
                    </div>
                @endif
            </section>

            @if ($rental->latestReturn)
                <section class="rounded-2xl border border-emerald-200 bg-emerald-50/60 p-6">
                    <h3 class="text-sm font-semibold text-navy-950">Data pengembalian</h3>
                    <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                        <div><dt class="text-xs text-slate-500">Tanggal kembali</dt><dd class="font-medium text-navy-950">{{ $rental->latestReturn->returned_at?->translatedFormat('d M Y H:i') }}</dd></div>
                        <div><dt class="text-xs text-slate-500">Telat</dt><dd class="font-medium text-navy-950">{{ $rental->latestReturn->late_days }} hari</dd></div>
                        <div><dt class="text-xs text-slate-500">Denda</dt><dd class="font-medium text-navy-950">{{ rupiah($rental->latestReturn->penalty_amount) }}</dd></div>
                        <div><dt class="text-xs text-slate-500">Diterima oleh</dt><dd class="font-medium text-navy-950">{{ $rental->latestReturn->receiver?->name ?? '-' }}</dd></div>
                        <div class="sm:col-span-2"><dt class="text-xs text-slate-500">Kondisi / catatan</dt><dd class="mt-0.5 whitespace-pre-line text-slate-700">{{ $rental->latestReturn->condition_notes ?: '-' }}</dd></div>
                    </dl>
                </section>
            @endif

            @if ($canViewInvoice || $canManagePayments)
                <section id="invoice-pembayaran" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-sm font-semibold text-navy-950">Invoice &amp; pembayaran</h3>
                        @if ($invoice)
                            <div class="flex flex-wrap gap-2">
                                <a href="{{ route('admin.invoices.pdf', $invoice) }}" target="_blank" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Lihat Invoice PDF</a>
                                <a href="{{ route('admin.invoices.pdf', ['invoice' => $invoice, 'download' => 1]) }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">Unduh PDF</a>
                            </div>
                        @endif
                    </div>

                    @if (! $invoice)
                        <p class="mt-3 text-xs leading-relaxed text-slate-500">Invoice belum terbit. Invoice akan dibuat otomatis saat sewa berstatus dipesan (booked).</p>
                    @else
                        @php
                            $invStatusClass = match ($invoice->status) {
                                \App\Enums\InvoiceStatus::Paid => 'bg-emerald-100 text-emerald-800',
                                \App\Enums\InvoiceStatus::Partial => 'bg-amber-50 text-amber-700',
                                \App\Enums\InvoiceStatus::Void => 'bg-rose-50 text-rose-700',
                                default => 'bg-slate-100 text-slate-700',
                            };
                        @endphp
                        <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                            <div class="rounded-xl border border-slate-100 bg-slate-50 p-3">
                                <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Nomor invoice</p>
                                <p class="mt-1 font-mono text-xs font-semibold text-navy-950">{{ $invoice->number }}</p>
                                <span class="mt-1.5 inline-flex rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide {{ $invStatusClass }}">{{ $invoice->status?->label() }}</span>
                            </div>
                            <div class="rounded-xl border border-slate-100 bg-slate-50 p-3">
                                <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Terbit / jatuh tempo</p>
                                <p class="mt-1 text-xs font-medium text-navy-950">{{ $invoice->issue_date?->translatedFormat('d M Y') }}</p>
                                <p class="text-xs {{ $invoice->isOverdue() ? 'font-semibold text-rose-600' : 'text-slate-500' }}">
                                    {{ $invoice->due_date?->translatedFormat('d M Y') }}{{ $invoice->isOverdue() ? ' · Jatuh tempo' : '' }}
                                </p>
                            </div>
                            <div class="rounded-xl border border-slate-100 bg-slate-50 p-3">
                                <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Total / sudah dibayar</p>
                                <p class="mt-1 text-sm font-semibold text-navy-950">{{ rupiah($invoice->total) }}</p>
                                <p class="text-xs text-slate-500">{{ rupiah($invoice->paid) }} dibayar</p>
                            </div>
                            <div class="rounded-xl border border-slate-100 bg-slate-50 p-3">
                                <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">Sisa tagihan</p>
                                <p class="mt-1 text-sm font-semibold {{ $invoice->remaining() > 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ rupiah($invoice->remaining()) }}</p>
                                <p class="text-xs text-slate-500">DP min {{ $dpMinPercent }}% = {{ rupiah((int) ceil($invoice->total * $dpMinPercent / 100)) }}</p>
                            </div>
                        </div>

                        @if ($canManagePayments && $invoice->status !== \App\Enums\InvoiceStatus::Void && $invoice->remaining() > 0)
                            <form method="POST" action="{{ route('admin.invoices.payments.store', $invoice) }}" enctype="multipart/form-data"
                                  class="mt-5 space-y-4 border-t border-slate-100 pt-4">
                                @csrf
                                <input type="hidden" name="client_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                                <p class="text-xs font-semibold text-navy-900">Catat pembayaran baru</p>
                                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                    <div>
                                        <label for="payment_amount" class="block text-xs font-medium text-slate-600">Nominal (Rp) <span class="text-brand-600">*</span></label>
                                        <input id="payment_amount" name="amount" type="number" min="1" max="{{ $invoice->remaining() }}" step="1" required
                                               value="{{ old('amount', $invoice->remaining()) }}"
                                               class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                                        <p class="mt-1 text-[11px] text-slate-400">Maksimal sisa tagihan {{ rupiah($invoice->remaining()) }}.</p>
                                    </div>
                                    <div>
                                        <label for="payment_method" class="block text-xs font-medium text-slate-600">Metode <span class="text-brand-600">*</span></label>
                                        <select id="payment_method" name="method" required class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                                            @foreach ([\App\Enums\PaymentMethod::Cash, \App\Enums\PaymentMethod::Transfer, \App\Enums\PaymentMethod::Qris, \App\Enums\PaymentMethod::Other] as $methodOption)
                                                <option value="{{ $methodOption->value }}" @selected(old('method') === $methodOption->value)>{{ $methodOption->label() }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label for="payment_paid_at" class="block text-xs font-medium text-slate-600">Tanggal &amp; jam bayar <span class="text-brand-600">*</span></label>
                                        <input id="payment_paid_at" name="paid_at" type="datetime-local" required
                                               value="{{ old('paid_at', now()->format('Y-m-d\TH:i')) }}"
                                               class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                                    </div>
                                    <div>
                                        <label for="payment_cash_account" class="block text-xs font-medium text-slate-600">Akun kas <span class="text-brand-600">*</span></label>
                                        <select id="payment_cash_account" name="cash_account_id" required class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                                            <option value="">— Pilih akun —</option>
                                            @foreach ($cashAccounts as $account)
                                                <option value="{{ $account->id }}" @selected((string) old('cash_account_id') === (string) $account->id)>{{ $account->name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label for="payment_proof" class="block text-xs font-medium text-slate-600">Bukti (opsional)</label>
                                        <input id="payment_proof" name="proof" type="file" accept=".jpg,.jpeg,.png,.pdf"
                                               class="mt-1 w-full rounded-xl border border-slate-200 px-3 py-2 text-xs text-slate-700 file:mr-2 file:rounded-lg file:border-0 file:bg-slate-100 file:px-2 file:py-1 file:text-xs">
                                        <p class="mt-1 text-[11px] text-slate-400">JPG/PNG/PDF maks. 2 MB, disimpan privat.</p>
                                    </div>
                                    <div>
                                        <label for="payment_note" class="block text-xs font-medium text-slate-600">Catatan</label>
                                        <input id="payment_note" name="note" type="text" maxlength="1000" value="{{ old('note') }}"
                                               class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                                    </div>
                                </div>
                                <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-navy-950 px-4 py-2 text-xs font-semibold text-white hover:bg-navy-800">Simpan pembayaran &amp; terbitkan kwitansi</button>
                            </form>
                        @endif

                        <div class="mt-5 overflow-x-auto border-t border-slate-100 pt-4">
                            <p class="text-xs font-semibold text-navy-900">Riwayat pembayaran</p>
                            <table class="mt-2 min-w-full divide-y divide-slate-100 text-sm">
                                <thead class="text-left text-[10px] font-semibold uppercase tracking-wide text-slate-400">
                                    <tr>
                                        <th class="pb-2 pr-3">Tanggal</th>
                                        <th class="px-3 pb-2">Metode</th>
                                        <th class="px-3 pb-2">Akun</th>
                                        <th class="px-3 pb-2 text-right">Nominal</th>
                                        <th class="px-3 pb-2">Catatan / bukti</th>
                                        <th class="px-3 pb-2">Status</th>
                                        <th class="pb-2 pl-3 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @forelse ($invoice->payments->sortBy('id') as $payment)
                                        <tr class="{{ $payment->isVoided() ? 'bg-rose-50/40 text-slate-400' : '' }}">
                                            <td class="py-2.5 pr-3 text-xs text-slate-600">{{ $payment->paid_at?->translatedFormat('d M Y H:i') }}</td>
                                            <td class="px-3 py-2.5 text-xs text-slate-700">{{ $payment->method?->label() ?? '-' }}</td>
                                            <td class="px-3 py-2.5 text-xs text-slate-600">{{ $payment->cashAccount?->name ?? '-' }}</td>
                                            <td class="px-3 py-2.5 text-right font-medium {{ $payment->isVoided() ? 'line-through text-slate-400' : 'text-navy-950' }}">{{ rupiah($payment->amount) }}</td>
                                            <td class="px-3 py-2.5 text-xs text-slate-500">
                                                {{ $payment->note ?: '-' }}
                                                @if ($payment->proof_path && $canViewProof)
                                                    <a href="{{ route('admin.payments.proof', $payment) }}" target="_blank" class="ml-1 font-semibold text-navy-700 underline hover:text-navy-950">Bukti</a>
                                                @endif
                                            </td>
                                            <td class="px-3 py-2.5 text-xs">
                                                @if ($payment->isVoided())
                                                    <span class="inline-flex rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-rose-700">Batal</span>
                                                    <p class="mt-1 max-w-[12rem] text-[10px] text-rose-600">{{ $payment->void_reason }}</p>
                                                @else
                                                    <span class="inline-flex rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-emerald-700">Aktif</span>
                                                @endif
                                            </td>
                                            <td class="py-2.5 pl-3 text-right">
                                                <div class="flex flex-col items-end gap-1.5">
                                                    @if ($payment->receipt && ($canViewInvoice || $canManagePayments))
                                                        <a href="{{ route('admin.payments.receipt', $payment) }}" target="_blank" class="text-xs font-semibold text-navy-700 hover:text-navy-950">Kwitansi {{ $payment->receipt->number }}</a>
                                                    @endif
                                                    @if ($canManagePayments && ! $payment->isVoided())
                                                        <details class="text-right">
                                                            <summary class="cursor-pointer text-xs font-semibold text-rose-600 hover:text-rose-800">Void</summary>
                                                            <form method="POST" action="{{ route('admin.payments.void', $payment) }}" class="mt-2 w-48 space-y-2 text-left" onsubmit="return confirm('Void pembayaran ini? Status invoice dan saldo kas akan dihitung ulang.')">
                                                                @csrf
                                                                <textarea name="void_reason" rows="2" required maxlength="500" placeholder="Alasan void (wajib)"
                                                                          class="w-full rounded-lg border-rose-200 text-xs text-slate-800 focus:border-rose-500 focus:ring-rose-500"></textarea>
                                                                <button type="submit" class="w-full rounded-lg bg-rose-700 px-2 py-1.5 text-[11px] font-semibold text-white hover:bg-rose-800">Void pembayaran</button>
                                                            </form>
                                                        </details>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="7" class="py-4 text-center text-xs text-slate-400">Belum ada pembayaran.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>

                <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-sm font-semibold text-navy-950">Deposit (uang jaminan)</h3>
                        <div class="flex flex-wrap gap-4 text-xs">
                            <span class="text-slate-500">Deposit sewa: <strong class="text-navy-950">{{ rupiah($rental->deposit) }}</strong></span>
                            <span class="text-slate-500">Ditahan: <strong class="{{ $heldDeposit > 0 ? 'text-amber-700' : 'text-emerald-700' }}">{{ rupiah($heldDeposit) }}</strong></span>
                        </div>
                    </div>
                    <p class="mt-1 text-[11px] text-slate-400">Deposit dicatat terpisah dari invoice. Dikembalikan setelah barang kembali atau dapat dipakai untuk membayar tagihan.</p>

                    <div class="mt-4 overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="text-left text-[10px] font-semibold uppercase tracking-wide text-slate-400">
                                <tr>
                                    <th class="pb-2 pr-3">Tanggal</th>
                                    <th class="px-3 pb-2">Jenis</th>
                                    <th class="px-3 pb-2">Akun</th>
                                    <th class="px-3 pb-2 text-right">Nominal</th>
                                    <th class="px-3 pb-2">Catatan / bukti</th>
                                    <th class="px-3 pb-2">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @forelse ($rental->depositMovements->sortBy('id') as $movement)
                                    <tr class="{{ $movement->isVoided() ? 'bg-rose-50/40 text-slate-400' : '' }}">
                                        <td class="py-2.5 pr-3 text-xs text-slate-600">{{ $movement->moved_at?->translatedFormat('d M Y H:i') }}</td>
                                        <td class="px-3 py-2.5 text-xs text-slate-700">{{ $movement->type?->label() ?? '-' }}</td>
                                        <td class="px-3 py-2.5 text-xs text-slate-600">{{ $movement->cashAccount?->name ?? '-' }}</td>
                                        <td class="px-3 py-2.5 text-right font-medium {{ $movement->isVoided() ? 'line-through text-slate-400' : 'text-navy-950' }}">{{ rupiah($movement->amount) }}</td>
                                        <td class="px-3 py-2.5 text-xs text-slate-500">
                                            {{ $movement->note ?: '-' }}
                                            @if ($movement->proof_path && $canViewProof)
                                                <a href="{{ route('admin.deposits.proof', $movement) }}" target="_blank" class="ml-1 font-semibold text-navy-700 underline hover:text-navy-950">Bukti</a>
                                            @endif
                                        </td>
                                        <td class="px-3 py-2.5 text-xs">
                                            @if ($movement->isVoided())
                                                <span class="inline-flex rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-rose-700">Batal</span>
                                                <p class="mt-1 max-w-[12rem] text-[10px] text-rose-600">{{ $movement->void_reason }}</p>
                                            @else
                                                <span class="inline-flex rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-emerald-700">Aktif</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="py-4 text-center text-xs text-slate-400">Belum ada mutasi deposit.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if ($canManagePayments)
                        <div class="mt-5 grid gap-4 border-t border-slate-100 pt-4 lg:grid-cols-3">
                            @if ($rental->status !== \App\Enums\RentalStatus::Cancelled && $rental->deposit > 0)
                                <details class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                                    <summary class="cursor-pointer text-xs font-semibold text-navy-900">Terima deposit</summary>
                                    <form method="POST" action="{{ route('admin.rentals.deposits.receive', $rental) }}" enctype="multipart/form-data" class="mt-3 space-y-2">
                                        @csrf
                                        <input name="amount" type="number" min="1" max="{{ $rental->deposit }}" step="1" required placeholder="Nominal (Rp)" class="w-full rounded-lg border-slate-200 text-xs text-slate-800">
                                        <input name="moved_at" type="datetime-local" value="{{ now()->format('Y-m-d\TH:i') }}" required class="w-full rounded-lg border-slate-200 text-xs text-slate-800">
                                        <select name="cash_account_id" required class="w-full rounded-lg border-slate-200 text-xs text-slate-800">
                                            <option value="">— Akun kas —</option>
                                            @foreach ($cashAccounts as $account)
                                                <option value="{{ $account->id }}">{{ $account->name }}</option>
                                            @endforeach
                                        </select>
                                        <select name="method" class="w-full rounded-lg border-slate-200 text-xs text-slate-800">
                                            <option value="">— Metode (opsional) —</option>
                                            @foreach ([\App\Enums\PaymentMethod::Cash, \App\Enums\PaymentMethod::Transfer, \App\Enums\PaymentMethod::Qris, \App\Enums\PaymentMethod::Other] as $methodOption)
                                                <option value="{{ $methodOption->value }}">{{ $methodOption->label() }}</option>
                                            @endforeach
                                        </select>
                                        <input name="note" type="text" maxlength="1000" placeholder="Catatan" class="w-full rounded-lg border-slate-200 text-xs text-slate-800">
                                        <input name="proof" type="file" accept=".jpg,.jpeg,.png,.pdf" class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-[11px] text-slate-700">
                                        <button type="submit" class="w-full rounded-lg bg-navy-950 px-3 py-2 text-xs font-semibold text-white hover:bg-navy-800">Simpan penerimaan</button>
                                    </form>
                                </details>
                            @endif

                            @if (in_array($rental->status, [\App\Enums\RentalStatus::Returned, \App\Enums\RentalStatus::Completed], true) && $heldDeposit > 0)
                                <details class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                                    <summary class="cursor-pointer text-xs font-semibold text-navy-900">Kembalikan deposit</summary>
                                    <form method="POST" action="{{ route('admin.rentals.deposits.refund', $rental) }}" enctype="multipart/form-data" class="mt-3 space-y-2">
                                        @csrf
                                        <input name="amount" type="number" min="1" max="{{ $heldDeposit }}" step="1" required value="{{ $heldDeposit }}" class="w-full rounded-lg border-slate-200 text-xs text-slate-800">
                                        <input name="moved_at" type="datetime-local" value="{{ now()->format('Y-m-d\TH:i') }}" required class="w-full rounded-lg border-slate-200 text-xs text-slate-800">
                                        <select name="cash_account_id" required class="w-full rounded-lg border-slate-200 text-xs text-slate-800">
                                            <option value="">— Akun kas —</option>
                                            @foreach ($cashAccounts as $account)
                                                <option value="{{ $account->id }}">{{ $account->name }}</option>
                                            @endforeach
                                        </select>
                                        <select name="method" class="w-full rounded-lg border-slate-200 text-xs text-slate-800">
                                            <option value="">— Metode (opsional) —</option>
                                            @foreach ([\App\Enums\PaymentMethod::Cash, \App\Enums\PaymentMethod::Transfer, \App\Enums\PaymentMethod::Qris, \App\Enums\PaymentMethod::Other] as $methodOption)
                                                <option value="{{ $methodOption->value }}">{{ $methodOption->label() }}</option>
                                            @endforeach
                                        </select>
                                        <input name="note" type="text" maxlength="1000" placeholder="Catatan" class="w-full rounded-lg border-slate-200 text-xs text-slate-800">
                                        <input name="proof" type="file" accept=".jpg,.jpeg,.png,.pdf" class="w-full rounded-lg border border-slate-200 px-2 py-1.5 text-[11px] text-slate-700">
                                        <button type="submit" class="w-full rounded-lg bg-emerald-700 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-800">Simpan pengembalian</button>
                                    </form>
                                </details>
                            @endif

                            @if ($rental->status !== \App\Enums\RentalStatus::Cancelled && $invoice && $invoice->status !== \App\Enums\InvoiceStatus::Void && $invoice->remaining() > 0 && $heldDeposit > 0)
                                <details class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                                    <summary class="cursor-pointer text-xs font-semibold text-navy-900">Pakai deposit untuk tagihan</summary>
                                    <form method="POST" action="{{ route('admin.rentals.deposits.apply', $rental) }}" class="mt-3 space-y-2">
                                        @csrf
                                        <input name="amount" type="number" min="1" max="{{ min($heldDeposit, $invoice->remaining()) }}" step="1" required value="{{ min($heldDeposit, $invoice->remaining()) }}" class="w-full rounded-lg border-slate-200 text-xs text-slate-800">
                                        <input name="moved_at" type="datetime-local" value="{{ now()->format('Y-m-d\TH:i') }}" required class="w-full rounded-lg border-slate-200 text-xs text-slate-800">
                                        <select name="cash_account_id" required class="w-full rounded-lg border-slate-200 text-xs text-slate-800">
                                            <option value="">— Akun kas —</option>
                                            @foreach ($cashAccounts as $account)
                                                <option value="{{ $account->id }}">{{ $account->name }}</option>
                                            @endforeach
                                        </select>
                                        <input name="note" type="text" maxlength="1000" placeholder="Catatan" class="w-full rounded-lg border-slate-200 text-xs text-slate-800">
                                        <p class="text-[10px] leading-relaxed text-slate-400">Membuat pembayaran bermetode deposit pada invoice dan pengeluaran titipan senilai sama; saldo kas tidak berubah.</p>
                                        <button type="submit" class="w-full rounded-lg bg-amber-600 px-3 py-2 text-xs font-semibold text-white hover:bg-amber-700">Pakai deposit</button>
                                    </form>
                                </details>
                            @endif
                        </div>
                    @endif
                </section>
            @endif

            <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-semibold text-navy-950">Referrer & penyiap</h3>
                        <p class="mt-1 text-xs text-slate-500">Dapat diubah sampai status sewa selesai (completed).</p>
                    </div>
                </div>

                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-slate-400">Referrer</dt>
                        <dd class="mt-0.5 font-medium text-navy-950">{{ $referrer?->member?->name ?? 'Tanpa referrer' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-400">Penyiap</dt>
                        <dd class="mt-0.5 font-medium text-navy-950">
                            @forelse ($preparers as $row)
                                <span class="mr-1 inline-flex rounded-lg bg-slate-100 px-2 py-0.5 text-xs">{{ $row->member?->name ?? '-' }} (bobot {{ $row->weight }})</span>
                            @empty
                                Tanpa penyiap
                            @endforelse
                        </dd>
                    </div>
                </dl>

                @if ($canUpdateMembers)
                    <form method="POST" action="{{ route('admin.rentals.members.update', $rental) }}" class="mt-5 space-y-4 border-t border-slate-100 pt-4"
                          x-data="{ rows: @js($preparerRows) }">
                        @csrf
                        @method('PATCH')
                        <div>
                            <label for="referrer_id" class="block text-xs font-medium text-slate-600">Referrer</label>
                            <select id="referrer_id" name="referrer_id" class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500 sm:max-w-md">
                                <option value="">— Tanpa referrer —</option>
                                @foreach ($members as $member)
                                    <option value="{{ $member->id }}" @selected((int) $referrer?->member_id === (int) $member->id)>{{ $member->name }}{{ $member->position ? ' · '.$member->position : '' }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="space-y-2">
                            <p class="text-xs font-medium text-slate-600">Penyiap & bobot</p>
                            <template x-for="(row, index) in rows" :key="index">
                                <div class="grid gap-2 sm:grid-cols-[1fr_7rem_auto] sm:items-end">
                                    <select :name="`preparers[${index}][member_id]`" x-model="row.member_id" required
                                            class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                                        <option value="">— Pilih penyiap —</option>
                                        @foreach ($members as $member)
                                            <option value="{{ $member->id }}">{{ $member->name }}{{ $member->position ? ' · '.$member->position : '' }}</option>
                                        @endforeach
                                    </select>
                                    <input type="number" min="1" step="1" required :name="`preparers[${index}][weight]`" x-model.number="row.weight"
                                           class="w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                                    <button type="button" @click="rows.splice(index, 1)" class="rounded-xl border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50">Hapus</button>
                                </div>
                            </template>
                            <button type="button" @click="rows.push({ member_id: '', weight: 1 })" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">+ Tambah penyiap</button>
                        </div>

                        <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-navy-950 px-4 py-2 text-xs font-semibold text-white hover:bg-navy-800">Simpan referrer & penyiap</button>
                    </form>
                @endif
            </section>
        </div>

        <aside class="space-y-4">
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                <h3 class="text-sm font-semibold text-navy-950">Timeline status</h3>
                <ol class="mt-4 space-y-4">
                    @forelse ($timeline as $entry)
                        <li class="relative border-l border-slate-200 pl-4">
                            <span class="absolute -left-1.5 top-1 h-3 w-3 rounded-full border-2 border-white bg-gold-400"></span>
                            <p class="text-xs font-medium text-navy-950">{{ $entry['description'] }}</p>
                            <p class="mt-0.5 text-[11px] text-slate-400">{{ $entry['user'] }} · {{ $entry['created_at']?->translatedFormat('d M Y H:i') }}</p>
                        </li>
                    @empty
                        <li class="text-xs text-slate-400">Belum ada aktivitas.</li>
                    @endforelse
                </ol>
            </section>

            @if ($canViewInvoice || $canManagePayments)
                <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
                    <h3 class="text-sm font-semibold text-navy-950">Invoice &amp; deposit</h3>
                    @if ($invoice)
                        <dl class="mt-3 space-y-2 text-xs">
                            <div class="flex justify-between gap-2"><dt class="text-slate-500">Invoice</dt><dd class="font-mono font-semibold text-navy-950">{{ $invoice->number }}</dd></div>
                            <div class="flex justify-between gap-2"><dt class="text-slate-500">Status</dt><dd class="font-medium text-navy-950">{{ $invoice->status?->label() }}</dd></div>
                            <div class="flex justify-between gap-2"><dt class="text-slate-500">Sisa tagihan</dt><dd class="font-semibold {{ $invoice->remaining() > 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ rupiah($invoice->remaining()) }}</dd></div>
                            <div class="flex justify-between gap-2"><dt class="text-slate-500">Deposit ditahan</dt><dd class="font-medium text-navy-950">{{ rupiah($heldDeposit) }}</dd></div>
                        </dl>
                    @else
                        <p class="mt-2 text-xs text-slate-500">Invoice belum terbit.</p>
                    @endif
                    <a href="#invoice-pembayaran" class="mt-3 inline-block text-xs font-semibold text-navy-700 hover:text-navy-950">Ke panel pembayaran ↓</a>
                </section>
            @endif

            <section class="rounded-2xl border border-dashed border-slate-300 bg-slate-50 p-5">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="text-sm font-semibold text-navy-950">Perhitungan V (Bagi Hasil)</h3>
                    <span class="rounded-full bg-white px-2 py-0.5 text-[9px] font-semibold uppercase tracking-wide text-slate-500">Fase 6</span>
                </div>
                <p class="mt-2 text-xs leading-relaxed text-slate-500">Data referrer dan penyiap sudah tersimpan. Perhitungan nominal V akan dibangun pada Fase 6.</p>
            </section>

            @if ($canCancel)
                <section class="rounded-2xl border border-rose-200 bg-rose-50/60 p-5"
                         x-data="{ open: false, refund: {{ (int) old('refund_amount', 0) }}, totalPaid: {{ (int) $activePaid }} }">
                    <div class="flex items-center justify-between gap-2">
                        <h3 class="text-sm font-semibold text-rose-800">Batalkan sewa</h3>
                        <button type="button" @click="open = !open" class="text-xs font-semibold text-rose-700 underline">Form pembatalan</button>
                    </div>

                    @if ($activePaid > 0 && ! $canCancelWithPayment)
                        <p class="mt-2 text-xs text-rose-700">Sewa ini memiliki pembayaran aktif {{ rupiah($activePaid) }}. Pembatalan dengan pengembalian dana/DP hangus membutuhkan hak akses <strong>payment.manage</strong>. Hubungi bagian keuangan.</p>
                    @else
                        <form method="POST" action="{{ route('admin.rentals.cancel', $rental) }}" enctype="multipart/form-data" class="mt-3 space-y-2" x-show="open" x-cloak
                              onsubmit="return confirm('Batalkan sewa ini? Stok akan dibebaskan dan tindakan ini tercatat di log.')">
                            @csrf
                            <label for="cancel_reason" class="block text-xs font-medium text-rose-800">Alasan pembatalan <span class="text-brand-600">*</span></label>
                            <textarea id="cancel_reason" name="cancel_reason" rows="2" required maxlength="500"
                                      class="w-full rounded-xl border-rose-200 text-sm text-slate-800 focus:border-rose-500 focus:ring-rose-500">{{ old('cancel_reason') }}</textarea>
                            @error('cancel_reason') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror

                            @if ($activePaid > 0)
                                <div class="rounded-xl bg-white/70 px-3 py-2 text-xs text-rose-800">
                                    Total pembayaran aktif: <strong>{{ rupiah($activePaid) }}</strong>
                                </div>
                                <div>
                                    <label for="refund_amount" class="block text-xs font-medium text-rose-800">Nominal pengembalian dana (Rp) <span class="text-brand-600">*</span></label>
                                    <input id="refund_amount" name="refund_amount" type="number" min="0" max="{{ $activePaid }}" step="1" required
                                           x-model.number="refund" value="{{ old('refund_amount', 0) }}"
                                           class="mt-1 w-full rounded-xl border-rose-200 text-sm text-slate-800 focus:border-rose-500 focus:ring-rose-500">
                                    <p class="mt-1 text-xs text-rose-700">
                                        DP hangus (tetap menjadi pendapatan Kas Umum):
                                        <strong x-text="'Rp ' + Math.max(0, totalPaid - (Number(refund) || 0)).toLocaleString('id-ID')">Rp {{ number_format($activePaid, 0, ',', '.') }}</strong>
                                    </p>
                                    @error('refund_amount') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                                <div class="grid gap-2 sm:grid-cols-2">
                                    <div>
                                        <label for="cash_account_id" class="block text-xs font-medium text-rose-800">Akun kas pengembalian</label>
                                        <select id="cash_account_id" name="cash_account_id" :required="Number(refund) > 0"
                                                class="mt-1 w-full rounded-xl border-rose-200 text-sm text-slate-800 focus:border-rose-500 focus:ring-rose-500">
                                            <option value="">Pilih akun</option>
                                            @foreach ($cashAccounts as $account)
                                                <option value="{{ $account->id }}" @selected((string) old('cash_account_id') === (string) $account->id)>{{ $account->name }}</option>
                                            @endforeach
                                        </select>
                                        @error('cash_account_id') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label for="refund_method" class="block text-xs font-medium text-rose-800">Metode</label>
                                        <select id="refund_method" name="method" :required="Number(refund) > 0"
                                                class="mt-1 w-full rounded-xl border-rose-200 text-sm text-slate-800 focus:border-rose-500 focus:ring-rose-500">
                                            <option value="">Pilih metode</option>
                                            @foreach (['cash' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS', 'other' => 'Lainnya'] as $value => $label)
                                                <option value="{{ $value }}" @selected(old('method') === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                        @error('method') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label for="refunded_at" class="block text-xs font-medium text-rose-800">Tanggal pengembalian dana</label>
                                        <input id="refunded_at" name="refunded_at" type="datetime-local" :required="Number(refund) > 0"
                                               value="{{ old('refunded_at', now()->format('Y-m-d\TH:i')) }}"
                                               class="mt-1 w-full rounded-xl border-rose-200 text-sm text-slate-800 focus:border-rose-500 focus:ring-rose-500">
                                        @error('refunded_at') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label for="refund_proof" class="block text-xs font-medium text-rose-800">Bukti (opsional)</label>
                                        <input id="refund_proof" name="proof" type="file" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                                               class="mt-1 block w-full rounded-xl border border-rose-200 bg-white px-2 py-1.5 text-xs text-slate-700">
                                        @error('proof') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                    </div>
                                </div>
                                <div>
                                    <label for="refund_note" class="block text-xs font-medium text-rose-800">Catatan (opsional)</label>
                                    <textarea id="refund_note" name="note" rows="2" maxlength="500"
                                              class="w-full rounded-xl border-rose-200 text-sm text-slate-800 focus:border-rose-500 focus:ring-rose-500">{{ old('note') }}</textarea>
                                    @error('note') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                                <p class="text-[11px] text-rose-700">Pembayaran yang sudah tercatat tidak di-void; invoice di-void dan transaksi pengembalian dana dicatat otomatis. Bila refund 0, seluruh pembayaran menjadi DP hangus.</p>
                            @endif

                            <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-rose-700 px-3.5 py-2 text-xs font-semibold text-white hover:bg-rose-800">Batalkan sewa</button>
                        </form>
                    @endif
                </section>
            @endif
        </aside>
    </div>
@endsection
