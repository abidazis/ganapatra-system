@php
    $oldItems = old('items');
    if (is_array($oldItems)) {
        $initialItems = array_values(array_map(fn ($row) => [
            'product_variant_id' => $row['product_variant_id'] ?? '',
            'qty' => $row['qty'] ?? 1,
            'price_per_day' => $row['price_per_day'] ?? '',
        ], $oldItems));
    } elseif ($rental->exists) {
        $initialItems = $rental->items->map(fn ($item) => [
            'product_variant_id' => (int) $item->product_variant_id,
            'qty' => (int) $item->qty,
            'price_per_day' => (int) $item->price_per_day,
        ])->values()->all();
    } else {
        $initialItems = [];
    }

    $oldPreparers = old('preparers');
    if (is_array($oldPreparers)) {
        $initialPreparers = array_values(array_map(fn ($row) => [
            'member_id' => $row['member_id'] ?? '',
            'weight' => $row['weight'] ?? 1,
        ], $oldPreparers));
    } elseif ($rental->exists) {
        $initialPreparers = $rental->members
            ->filter(fn ($row) => $row->role === \App\Enums\MemberRole::Preparer)
            ->map(fn ($row) => [
                'member_id' => (int) $row->member_id,
                'weight' => (int) $row->weight,
            ])->values()->all();
    } else {
        $initialPreparers = [];
    }

    $initialReferrer = old('referrer_id');
    if ($initialReferrer === null && $rental->exists) {
        $referrerRow = $rental->members->first(fn ($row) => $row->role === \App\Enums\MemberRole::Referrer);
        $initialReferrer = $referrerRow?->member_id;
    }

    $initialCustomerId = old('customer_id', $rental->customer_id ?? request('customer_id'));
    $initialCustomerMode = $mode === 'convert'
        ? null
        : ($initialCustomerId ? 'existing' : (old('new_customer.name') || old('new_customer.phone') ? 'new' : ($rental->exists ? 'existing' : 'new')));

    $initialEventStart = old('event_start_date', $rental->event_start_date?->toDateString() ?? $defaultEventStart ?? '');
    $initialEventEnd = old('event_end_date', $rental->event_end_date?->toDateString() ?? $defaultEventEnd ?? '');
    $initialStart = old('start_date', $rental->start_date?->toDateString() ?? $defaultStartDate ?? '');
    $initialEnd = old('end_date', $rental->end_date?->toDateString() ?? $defaultEndDate ?? '');
    $initialDeposit = old('deposit', $rental->exists ? $rental->deposit : '');

    $rentalFormConfig = [
        'availabilityUrl' => $availabilityUrl,
        'pricingMode' => $pricingMode,
        'maxDays' => $maxDays,
        'leadDays' => $leadDays,
        'returnDays' => $returnDays,
        'bufferDays' => $bufferDays,
        'ignoreRentalId' => $rental->exists ? $rental->id : null,
        'mode' => $mode,
        'variants' => $variants,
        'members' => $members->map(fn ($member) => [
            'id' => (int) $member->id,
            'name' => $member->name,
            'position' => $member->position,
        ])->values()->all(),
        'customers' => ($customers ?? collect())->map(fn ($customer) => [
            'id' => (int) $customer->id,
            'name' => $customer->name,
            'institution' => $customer->institution,
            'phone' => $customer->phone,
        ])->values()->all(),
        'initial' => [
            'customerMode' => $initialCustomerMode,
            'customer_id' => $initialCustomerId,
            'new_customer' => [
                'name' => old('new_customer.name', ''),
                'phone' => old('new_customer.phone', ''),
                'email' => old('new_customer.email', ''),
                'institution' => old('new_customer.institution', ''),
                'address' => old('new_customer.address', ''),
                'id_card_no' => old('new_customer.id_card_no', ''),
                'notes' => old('new_customer.notes', ''),
            ],
            'event_start_date' => $initialEventStart,
            'event_end_date' => $initialEventEnd,
            'start_date' => $initialStart,
            'end_date' => $initialEnd,
            'items' => $initialItems,
            'discount' => old('discount', $rental->exists ? $rental->discount : 0),
            'deposit' => $initialDeposit,
            'deposit_touched' => old('deposit') !== null || $rental->exists,
            'notes' => old('notes', $rental->notes ?? ''),
            'referrer_id' => $initialReferrer ?? '',
            'preparers' => $initialPreparers,
        ],
    ];
@endphp

<form method="POST" action="{{ $formAction }}" x-data="rentalForm(@js($rentalFormConfig))" class="mt-6 grid gap-6 lg:grid-cols-[1.55fr_0.85fr]">
    @csrf
    @if ($method !== 'POST')
        @method($method)
    @endif

    <div class="space-y-6">
        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h3 class="text-sm font-semibold text-navy-950">Pelanggan</h3>

            @if ($mode === 'convert')
                <div class="mt-4 rounded-xl border border-sky-200 bg-sky-50 p-4 text-sm text-sky-900">
                    <p class="font-semibold">Pelanggan dari ajuan</p>
                    <p class="mt-1">{{ $bookingRequest->name }} · {{ $bookingRequest->phone }} @if ($bookingRequest->email) · {{ $bookingRequest->email }} @endif</p>
                    @if ($existingCustomer)
                        <p class="mt-2 text-xs">Pelanggan terdaftar ditemukan dan akan dipakai ulang: <strong>{{ $existingCustomer->name }}</strong> ({{ $existingCustomer->phone }}).</p>
                    @else
                        <p class="mt-2 text-xs">Belum ada pelanggan dengan nomor ini. Data pelanggan baru akan dibuat otomatis dari ajuan saat konversi.</p>
                    @endif
                </div>
            @else
                <div class="mt-3 flex flex-wrap gap-4 text-sm">
                    <label class="inline-flex items-center gap-2 font-medium text-slate-700">
                        <input type="radio" name="customer_mode" value="existing" x-model="customerMode" class="border-slate-300 text-navy-950 focus:ring-navy-500">
                        Pelanggan terdaftar
                    </label>
                    <label class="inline-flex items-center gap-2 font-medium text-slate-700">
                        <input type="radio" name="customer_mode" value="new" x-model="customerMode" class="border-slate-300 text-navy-950 focus:ring-navy-500">
                        Pelanggan baru
                    </label>
                </div>

                <div class="mt-4" x-show="customerMode === 'existing'">
                    <label for="customer_id" class="block text-xs font-medium text-slate-600">Pilih pelanggan</label>
                    <select id="customer_id" name="customer_id" x-model="form.customer_id" :disabled="customerMode !== 'existing'" :required="customerMode === 'existing'"
                            class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                        <option value="">— Pilih pelanggan —</option>
                        @foreach ($customers ?? [] as $customer)
                            <option value="{{ $customer->id }}">{{ $customer->name }} — {{ $customer->phone }}{{ $customer->institution ? ' · '.$customer->institution : '' }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="mt-4 space-y-3" x-show="customerMode === 'new'" x-cloak>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="new_customer_name" class="block text-xs font-medium text-slate-600">Nama lengkap <span class="text-brand-600">*</span></label>
                            <input id="new_customer_name" type="text" name="new_customer[name]" x-model="form.new_customer.name" :disabled="customerMode !== 'new'" :required="customerMode === 'new'" maxlength="150"
                                   class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                        </div>
                        <div>
                            <label for="new_customer_phone" class="block text-xs font-medium text-slate-600">Telepon / WhatsApp <span class="text-brand-600">*</span></label>
                            <input id="new_customer_phone" type="text" name="new_customer[phone]" x-model="form.new_customer.phone" :disabled="customerMode !== 'new'" :required="customerMode === 'new'" maxlength="20" placeholder="0812-3456-7890"
                                   class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="new_customer_institution" class="block text-xs font-medium text-slate-600">Institusi</label>
                            <input id="new_customer_institution" type="text" name="new_customer[institution]" x-model="form.new_customer.institution" :disabled="customerMode !== 'new'" maxlength="150"
                                   class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                        </div>
                        <div>
                            <label for="new_customer_email" class="block text-xs font-medium text-slate-600">Email</label>
                            <input id="new_customer_email" type="email" name="new_customer[email]" x-model="form.new_customer.email" :disabled="customerMode !== 'new'" maxlength="100"
                                   class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                        </div>
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label for="new_customer_id_card_no" class="block text-xs font-medium text-slate-600">Nomor KTP (opsional)</label>
                            <input id="new_customer_id_card_no" type="text" name="new_customer[id_card_no]" x-model="form.new_customer.id_card_no" :disabled="customerMode !== 'new'" maxlength="32"
                                   class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                        </div>
                        <div>
                            <label for="new_customer_address" class="block text-xs font-medium text-slate-600">Alamat</label>
                            <input id="new_customer_address" type="text" name="new_customer[address]" x-model="form.new_customer.address" :disabled="customerMode !== 'new'" maxlength="1000"
                                   class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                        </div>
                    </div>
                </div>
            @endif
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h3 class="text-sm font-semibold text-navy-950">Tanggal acara & masa sewa</h3>
                    <p class="mt-1 text-xs text-slate-500">Isi tanggal acara, tanggal kirim dan batas kembali terisi otomatis (H-{{ $leadDays }} / H+{{ $returnDays }}) dan boleh diubah. Maksimal masa sewa {{ $maxDays }} hari, buffer {{ $bufferDays }} hari sesudah batas kembali.</p>
                </div>
                <span class="shrink-0 rounded-full bg-slate-100 px-3 py-1 text-[10px] font-semibold uppercase tracking-wide text-slate-600">
                    {{ $pricingMode === 'per_day' ? 'Mode harga: per hari' : 'Mode harga: per paket' }}
                </span>
            </div>

            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="event_start_date" class="block text-xs font-medium text-slate-600">Tanggal acara mulai <span class="text-brand-600">*</span></label>
                    <input id="event_start_date" name="event_start_date" type="date" required x-model="form.event_start_date" @change="onEventDateChange()" @if ($mode === 'convert') readonly @endif
                           class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                </div>
                <div>
                    <label for="event_end_date" class="block text-xs font-medium text-slate-600">Tanggal acara selesai <span class="text-brand-600">*</span></label>
                    <input id="event_end_date" name="event_end_date" type="date" required x-model="form.event_end_date" @change="onEventDateChange()" :min="form.event_start_date" @if ($mode === 'convert') readonly @endif
                           class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                </div>
                <div>
                    <label for="start_date" class="block text-xs font-medium text-slate-600">Tanggal kirim <span class="text-brand-600">*</span></label>
                    <input id="start_date" name="start_date" type="date" required x-model="form.start_date" @change="refreshAvailability()" :max="form.event_start_date"
                           class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                </div>
                <div>
                    <label for="end_date" class="block text-xs font-medium text-slate-600">Batas kembali <span class="text-brand-600">*</span></label>
                    <input id="end_date" name="end_date" type="date" required x-model="form.end_date" @change="refreshAvailability()" :min="form.event_end_date"
                           class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                </div>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="text-sm font-semibold text-navy-950">Item sewa</h3>
                    <p class="mt-1 text-xs text-slate-500">Harga adalah snapshot saat sewa dibuat dan boleh diubah manual per sewa.</p>
                </div>
                <span x-show="availabilityLoading" x-cloak class="text-xs text-slate-500">Memeriksa stok...</span>
            </div>

            <p x-show="availabilityError" x-cloak x-text="availabilityError" class="mt-2 text-xs text-rose-600"></p>

            <div class="mt-4 space-y-3">
                <template x-for="(item, index) in form.items" :key="index">
                    <div class="rounded-xl border border-slate-200 p-4">
                        <div class="grid gap-3 lg:grid-cols-[1.5fr_0.5fr_0.8fr_auto] lg:items-end">
                            <div>
                                <label class="block text-[11px] font-medium text-slate-500">Varian produk</label>
                                <select :name="`items[${index}][product_variant_id]`" x-model="item.product_variant_id" @change="onVariantChange(item)" required
                                        class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                                    <option value="">— Pilih varian —</option>
                                    <template x-for="group in groupedVariants()" :key="group.name">
                                        <optgroup :label="group.name">
                                            <template x-for="variant in group.items" :key="variant.id">
                                                <option :value="variant.id" x-text="`${variantLabel(variant)} · ${variant.sku}`"></option>
                                            </template>
                                        </optgroup>
                                    </template>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-medium text-slate-500">Qty</label>
                                <input type="number" min="1" step="1" required :name="`items[${index}][qty]`" x-model.number="item.qty" @input="onQtyOrDateChange()"
                                       class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                            </div>
                            <div>
                                <label class="block text-[11px] font-medium text-slate-500">{{ $pricingMode === 'per_day' ? 'Harga per hari' : 'Harga per paket' }}</label>
                                <input type="number" min="0" step="1" :name="`items[${index}][price_per_day]`" x-model.number="item.price_per_day"
                                       class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                            </div>
                            <button type="button" @click="removeItem(index)" class="rounded-xl border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50" x-show="form.items.length > 1">Hapus</button>
                        </div>

                        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-xs text-slate-500">
                            <div class="flex flex-wrap items-center gap-3">
                                <template x-if="variantById(item.product_variant_id)">
                                    <span>
                                        Stok: <strong x-text="variantById(item.product_variant_id).stock_total"></strong>
                                        <span class="text-slate-300">·</span>
                                        Hari dihitung: <strong x-text="lineDays()"></strong>
                                    </span>
                                </template>
                                <template x-if="hasVariantAvailability(item)">
                                    <span :class="variantAvailable(item) > 0 ? 'text-emerald-700' : 'text-rose-600'">
                                        Sisa minimum: <strong x-text="variantAvailable(item)"></strong>
                                    </span>
                                </template>
                            </div>
                            <span>Subtotal baris: <strong class="text-navy-900" x-text="rupiah(lineTotal(item))"></strong></span>
                        </div>
                    </div>
                </template>
            </div>

            <button type="button" @click="addItem()" class="mt-3 inline-flex items-center gap-2 rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">+ Tambah item</button>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h3 class="text-sm font-semibold text-navy-950">Referrer & penyiap</h3>
            <p class="mt-1 text-xs text-slate-500">Opsional. Penyiap bisa lebih dari satu dengan bobot minimal 1.</p>

            <div class="mt-4">
                <label for="referrer_id" class="block text-xs font-medium text-slate-600">Referrer</label>
                <select id="referrer_id" name="referrer_id" x-model="form.referrer_id"
                        class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                    <option value="">— Tanpa referrer —</option>
                    @foreach ($members as $member)
                        <option value="{{ $member->id }}">{{ $member->name }}{{ $member->position ? ' · '.$member->position : '' }}</option>
                    @endforeach
                </select>
            </div>

            <div class="mt-4 space-y-2">
                <p class="text-xs font-medium text-slate-600">Penyiap</p>
                <template x-for="(row, index) in form.preparers" :key="index">
                    <div class="grid gap-3 sm:grid-cols-[1.5fr_0.5fr_auto] sm:items-end">
                        <div>
                            <label class="block text-[11px] text-slate-500">Pengurus</label>
                            <select :name="`preparers[${index}][member_id]`" x-model="row.member_id" required
                                    class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                                <option value="">— Pilih penyiap —</option>
                                @foreach ($members as $member)
                                    <option value="{{ $member->id }}">{{ $member->name }}{{ $member->position ? ' · '.$member->position : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] text-slate-500">Bobot</label>
                            <input type="number" min="1" step="1" required :name="`preparers[${index}][weight]`" x-model.number="row.weight"
                                   class="mt-1 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                        </div>
                        <button type="button" @click="removePreparer(index)" class="rounded-xl border border-rose-200 px-3 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50">Hapus</button>
                    </div>
                </template>
                <button type="button" @click="addPreparer()" class="inline-flex items-center gap-2 rounded-xl border border-slate-200 px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">+ Tambah penyiap</button>
            </div>
        </section>

        <section class="rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h3 class="text-sm font-semibold text-navy-950">Biaya & catatan</h3>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="discount" class="block text-xs font-medium text-slate-600">Diskon (Rp)</label>
                    <input id="discount" name="discount" type="number" min="0" step="1" x-model.number="form.discount"
                           class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                </div>
                <div>
                    <label for="deposit" class="block text-xs font-medium text-slate-600">Deposit (Rp)</label>
                    <input id="deposit" name="deposit" type="number" min="0" step="1" x-model.number="form.deposit" @input="onDepositInput()"
                           class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500">
                    <p class="mt-1 text-[11px] text-slate-400">Default dari deposit produk × qty. Deposit dicatat terpisah dan tidak masuk grand total.</p>
                </div>
            </div>
            <div class="mt-4">
                <label for="notes" class="block text-xs font-medium text-slate-600">Catatan</label>
                <textarea id="notes" name="notes" rows="3" maxlength="2000" x-model="form.notes"
                          class="mt-1.5 w-full rounded-xl border-slate-200 text-sm text-slate-800 focus:border-navy-500 focus:ring-navy-500"></textarea>
            </div>
        </section>
    </div>

    <aside class="space-y-4">
        <div class="sticky top-24 rounded-2xl border border-slate-200 bg-white p-6 shadow-sm">
            <h3 class="text-sm font-semibold text-navy-950">Ringkasan sewa</h3>
            <dl class="mt-4 space-y-2.5 text-sm">
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Durasi acara</dt>
                    <dd class="font-medium text-navy-950"><span x-text="eventDays()"></span> hari</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Subtotal</dt>
                    <dd class="font-medium text-navy-950" x-text="rupiah(subtotal())"></dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Diskon</dt>
                    <dd class="font-medium text-rose-600" x-text="'- ' + rupiah(discountValue())"></dd>
                </div>
                <div class="flex items-center justify-between gap-3 border-t border-slate-100 pt-2.5">
                    <dt class="font-semibold text-navy-900">Grand total</dt>
                    <dd class="text-base font-semibold text-navy-950" x-text="rupiah(grandTotal())"></dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-slate-500">Deposit (terpisah)</dt>
                    <dd class="font-medium text-slate-700" x-text="rupiah(form.deposit)"></dd>
                </div>
            </dl>

            <div class="mt-5 rounded-xl bg-navy-50 p-3 text-[11px] leading-relaxed text-navy-700">
                Grand total = subtotal − diskon + denda. Deposit tidak termasuk. Denda dihitung saat pengembalian.
            </div>

            <div class="mt-5 flex flex-col gap-2">
                <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-navy-950 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-navy-800">
                    {{ $mode === 'convert' ? 'Konversi menjadi sewa draft' : ($mode === 'edit' ? 'Simpan perubahan' : 'Simpan sebagai draft') }}
                </button>
                @if ($mode === 'convert')
                    <a href="{{ route('admin.booking-requests.index') }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">Batal</a>
                @elseif ($mode === 'edit')
                    <a href="{{ route('admin.rentals.show', $rental) }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">Batal</a>
                @else
                    <a href="{{ route('admin.rentals.index') }}" class="inline-flex items-center justify-center rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-medium text-slate-600 hover:bg-slate-50">Batal</a>
                @endif
            </div>
        </div>
    </aside>
</form>
