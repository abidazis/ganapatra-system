<?php

namespace App\Services;

use App\Enums\MemberRole;
use App\Enums\RentalSource;
use App\Enums\RentalStatus;
use App\Models\Customer;
use App\Models\Member;
use App\Models\ProductVariant;
use App\Models\Rental;
use App\Models\RentalItem;
use App\Models\RentalMember;
use App\Models\RentalReturn;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RentalService
{
    public function __construct(
        private AvailabilityService $availability,
        private NumberSequenceService $sequence,
        private ActivityLogger $logger,
        private CustomerService $customers,
        private InvoiceService $invoices,
        private DepositService $deposits,
    ) {}

    public function maxDays(): int
    {
        return max(1, (int) Setting::get('rental.max_days', 14));
    }

    public function pricingMode(): string
    {
        $mode = (string) Setting::get('rental.pricing_mode', 'per_package');

        return in_array($mode, ['per_package', 'per_day'], true) ? $mode : 'per_package';
    }

    /**
     * Tanggal kirim & batas kembali otomatis dari tanggal acara dan setting.
     *
     * @return array{start_date: string, end_date: string}
     */
    public function defaultDatesForEvent(CarbonInterface $eventStart, CarbonInterface $eventEnd): array
    {
        $start = CarbonImmutable::parse($eventStart->format('Y-m-d'))->subDays($this->availability->leadDays());
        $end = CarbonImmutable::parse($eventEnd->format('Y-m-d'))->addDays($this->availability->returnDays());

        return [
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Rental
    {
        return DB::transaction(function () use ($data): Rental {
            [$customer, $items, $eventStart, $eventEnd, $start, $end] = $this->preparePayload($data);
            $totals = $this->calculateTotals($items, (int) ($data['discount'] ?? 0), $this->resolveDeposit($data, $items));

            $rental = Rental::query()->create([
                'code' => $this->sequence->nextRental(),
                'customer_id' => $customer->id,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'event_start_date' => $eventStart->toDateString(),
                'event_end_date' => $eventEnd->toDateString(),
                'pricing_mode' => $this->pricingMode(),
                'status' => RentalStatus::Draft->value,
                'subtotal' => $totals['subtotal'],
                'discount' => $totals['discount'],
                'deposit' => $totals['deposit'],
                'penalty_total' => 0,
                'grand_total' => $totals['grand_total'],
                'paid_total' => 0,
                'notes' => $this->nullableTrim($data['notes'] ?? null),
                'source' => $data['source'] ?? RentalSource::Manual->value,
                'booking_request_id' => $data['booking_request_id'] ?? null,
                'created_by' => Auth::id(),
            ]);

            $this->storeItems($rental, $items);

            [$referrerId, $preparers] = $this->normalizeMemberInput($data);
            $this->syncMembers($rental, $referrerId, $preparers, false);

            $this->logger->log('rental.created', $rental, null, [
                'code' => $rental->code,
                'status' => RentalStatus::Draft->value,
                'event_start_date' => $rental->event_start_date?->toDateString(),
                'event_end_date' => $rental->event_end_date?->toDateString(),
                'subtotal' => $rental->subtotal,
                'discount' => $rental->discount,
                'deposit' => $rental->deposit,
                'grand_total' => $rental->grand_total,
            ]);

            $this->forgetProducts($this->productIdsFromItems($items));

            return $rental->refresh();
        });
    }

    /**
     * Ubah data sewa (tanggal, item, diskon, deposit, catatan, pengurus). Hanya draft/booked.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Rental $rental, array $data): Rental
    {
        return DB::transaction(function () use ($rental, $data): Rental {
            $rental = $this->lockRental($rental->id);

            if (! in_array($rental->status, [RentalStatus::Draft, RentalStatus::Booked], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Item, tanggal, diskon, dan deposit hanya dapat diubah saat sewa berstatus draft atau dipesan.',
                ]);
            }

            $oldProductIds = $this->productIdsForRental($rental);
            $oldSnapshot = $this->rentalSnapshot($rental);

            [$customer, $items, $eventStart, $eventEnd, $start, $end] = $this->preparePayload($data, $rental);
            $totals = $this->calculateTotals($items, (int) ($data['discount'] ?? 0), $this->resolveDeposit($data, $items, $rental));

            if ($rental->status === RentalStatus::Booked) {
                $activePaid = $this->invoices->activePaidTotal($rental);

                if ($totals['grand_total'] < $activePaid) {
                    throw ValidationException::withMessages([
                        'items' => 'Total sewa baru ('.rupiah($totals['grand_total']).') lebih kecil dari jumlah yang sudah dibayar ('.rupiah($activePaid).'). Void pembayaran terlebih dahulu atau sesuaikan total.',
                    ]);
                }
                $oldVariantIds = $rental->items()
                    ->pluck('product_variant_id')
                    ->map(fn ($id): int => (int) $id)
                    ->all();
                $this->lockVariants(array_merge($oldVariantIds, array_keys($items)));
                $this->availability->assertAvailable(
                    $this->itemsForAvailability($items),
                    $start,
                    $end,
                    $rental->id,
                );
            }

            $rental->update([
                'customer_id' => $customer->id,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'event_start_date' => $eventStart->toDateString(),
                'event_end_date' => $eventEnd->toDateString(),
                'subtotal' => $totals['subtotal'],
                'discount' => $totals['discount'],
                'deposit' => $totals['deposit'],
                'grand_total' => $totals['grand_total'],
                'notes' => $this->nullableTrim($data['notes'] ?? null),
            ]);

            $rental->items()->delete();
            $this->storeItems($rental, $items);

            if (array_key_exists('referrer_id', $data) || array_key_exists('preparers', $data)) {
                [$referrerId, $preparers] = $this->normalizeMemberInput($data);
                $this->syncMembers($rental, $referrerId, $preparers, true);
            }

            $this->logger->log('rental.updated', $rental, $oldSnapshot, $this->rentalSnapshot($rental->refresh()));

            if ($rental->status === RentalStatus::Booked) {
                $this->invoices->sync($rental->refresh());
            }

            $newProductIds = $this->productIdsFromItems($items);
            $this->forgetProducts(array_merge($oldProductIds, $newProductIds));

            return $rental->refresh();
        });
    }

    /**
     * Ubah referrer/penyiap saja. Diizinkan sampai status returned (sebelum completed).
     *
     * @param  array<int, mixed>  $preparers
     */
    public function updateMembers(Rental $rental, ?int $referrerId, array $preparers): Rental
    {
        return DB::transaction(function () use ($rental, $referrerId, $preparers): Rental {
            $rental = $this->lockRental($rental->id);

            if (in_array($rental->status, [RentalStatus::Completed, RentalStatus::Cancelled], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Referrer dan penyiap tidak dapat diubah setelah sewa selesai atau dibatalkan.',
                ]);
            }

            [$normalizedReferrer, $normalizedPreparers] = $this->normalizeMemberInput([
                'referrer_id' => $referrerId,
                'preparers' => $preparers,
            ]);
            $this->syncMembers($rental, $normalizedReferrer, $normalizedPreparers, true);
            $this->forgetProducts($this->productIdsForRental($rental));

            return $rental->refresh();
        });
    }

    public function book(Rental $rental): Rental
    {
        return DB::transaction(function () use ($rental): Rental {
            $rental = $this->lockRental($rental->id);

            if ($rental->status !== RentalStatus::Draft) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya sewa berstatus draft yang dapat dipesan.',
                ]);
            }

            $items = $rental->items()->with('variant.product')->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages([
                    'items' => 'Sewa harus memiliki minimal satu item sebelum dipesan.',
                ]);
            }

            $variantIds = $items->pluck('product_variant_id')->map(fn ($id): int => (int) $id)->unique()->sort()->values()->all();
            $this->lockVariants($variantIds);

            $this->availability->assertAvailable(
                $items->map(fn (RentalItem $item): array => [
                    'variant_id' => $item->product_variant_id,
                    'qty' => $item->qty,
                ])->all(),
                $rental->start_date,
                $rental->end_date,
            );

            $oldStatus = $rental->status;
            $rental->update(['status' => RentalStatus::Booked->value]);

            $this->logger->log('rental.status_changed', $rental, [
                'status' => $oldStatus->value,
            ], [
                'status' => RentalStatus::Booked->value,
            ]);

            $this->invoices->issueFor($rental);

            $this->forgetProducts($this->productIdsForRental($rental));

            return $rental->refresh();
        });
    }

    public function pickUp(Rental $rental): Rental
    {
        return DB::transaction(function () use ($rental): Rental {
            $rental = $this->lockRental($rental->id);

            if ($rental->status !== RentalStatus::Booked) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya sewa berstatus dipesan yang dapat ditandai dikirim/diserahkan.',
                ]);
            }

            $oldStatus = $rental->status;
            $rental->update([
                'status' => RentalStatus::PickedUp->value,
                'picked_up_at' => now(),
                'picked_up_by' => Auth::id(),
            ]);

            $this->logger->log('rental.status_changed', $rental, [
                'status' => $oldStatus->value,
            ], [
                'status' => RentalStatus::PickedUp->value,
                'picked_up_at' => $rental->picked_up_at?->toDateTimeString(),
                'picked_up_by' => $rental->picked_up_by,
            ]);

            $this->forgetProducts($this->productIdsForRental($rental));

            return $rental->refresh();
        });
    }

    public function complete(Rental $rental): Rental
    {
        return DB::transaction(function () use ($rental): Rental {
            $rental = $this->lockRental($rental->id);

            if ($rental->status !== RentalStatus::Returned) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya sewa berstatus dikembalikan yang dapat diselesaikan.',
                ]);
            }

            $oldStatus = $rental->status;
            $rental->update(['status' => RentalStatus::Completed->value]);

            $this->logger->log('rental.status_changed', $rental, [
                'status' => $oldStatus->value,
            ], [
                'status' => RentalStatus::Completed->value,
            ]);

            $this->forgetProducts($this->productIdsForRental($rental));

            return $rental->refresh();
        });
    }

    public function cancel(Rental $rental, string $reason): Rental
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages([
                'cancel_reason' => 'Alasan pembatalan wajib diisi.',
            ]);
        }

        return DB::transaction(function () use ($rental, $reason): Rental {
            $rental = $this->lockRental($rental->id);

            if (! in_array($rental->status, [RentalStatus::Draft, RentalStatus::Booked], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Sewa yang sudah dikirim/diserahkan atau selesai tidak dapat dibatalkan.',
                ]);
            }

            if ($this->invoices->activePaidTotal($rental) > 0) {
                throw ValidationException::withMessages([
                    'status' => 'Sewa memiliki pembayaran aktif. Void pembayaran terlebih dahulu sebelum membatalkan sewa.',
                ]);
            }

            if ($this->deposits->heldBalance($rental) > 0) {
                throw ValidationException::withMessages([
                    'status' => 'Sewa masih memiliki saldo deposit yang ditahan. Kembalikan deposit terlebih dahulu.',
                ]);
            }

            $this->invoices->voidFor($rental, $reason);

            $oldStatus = $rental->status;
            $rental->update([
                'status' => RentalStatus::Cancelled->value,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);

            $this->logger->log('rental.cancelled', $rental, [
                'status' => $oldStatus->value,
            ], [
                'status' => RentalStatus::Cancelled->value,
                'cancel_reason' => $reason,
                'cancelled_at' => $rental->cancelled_at?->toDateTimeString(),
            ]);

            $this->forgetProducts($this->productIdsForRental($rental));

            return $rental->refresh();
        });
    }

    /**
     * Hapus fisik hanya untuk sewa draft.
     */
    public function deleteDraft(Rental $rental): void
    {
        DB::transaction(function () use ($rental): void {
            $rental = $this->lockRental($rental->id);

            if ($rental->status !== RentalStatus::Draft) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya sewa berstatus draft yang dapat dihapus. Gunakan pembatalan untuk sewa lainnya.',
                ]);
            }

            $productIds = $this->productIdsForRental($rental);
            $snapshot = $this->rentalSnapshot($rental);

            $rental->forceDelete();

            $this->logger->log('rental.deleted', $rental, $snapshot, null);
            $this->forgetProducts($productIds);
        });
    }

    /**
     * Catat pengembalian penuh untuk sewa berstatus picked_up.
     *
     * @param  array<string, mixed>  $data
     */
    public function returnRental(Rental $rental, array $data): Rental
    {
        return DB::transaction(function () use ($rental, $data): Rental {
            $rental = $this->lockRental($rental->id);

            if ($rental->status !== RentalStatus::PickedUp) {
                throw ValidationException::withMessages([
                    'status' => 'Pengembalian hanya dapat dicatat untuk sewa berstatus Dikirim/Diserahkan.',
                ]);
            }

            $returnedAt = CarbonImmutable::parse((string) ($data['returned_at'] ?? ''));
            $returnedDate = $returnedAt->startOfDay();
            $startDate = CarbonImmutable::parse($rental->start_date->format('Y-m-d'))->startOfDay();

            if ($returnedDate->lt($startDate)) {
                throw ValidationException::withMessages([
                    'returned_at' => 'Tanggal kembali tidak boleh sebelum tanggal kirim.',
                ]);
            }

            if ($returnedAt->gt(CarbonImmutable::now())) {
                throw ValidationException::withMessages([
                    'returned_at' => 'Tanggal kembali tidak boleh di masa depan.',
                ]);
            }

            $pickedUpDate = $rental->picked_up_at
                ? CarbonImmutable::parse($rental->picked_up_at->format('Y-m-d'))->startOfDay()
                : null;

            if ($pickedUpDate && $returnedDate->lt($pickedUpDate)) {
                throw ValidationException::withMessages([
                    'returned_at' => 'Tanggal kembali tidak boleh sebelum tanggal serah terima.',
                ]);
            }

            $calculated = $this->calculateLateFee($rental, $returnedAt);
            $hasOverride = array_key_exists('penalty_amount', $data)
                && $data['penalty_amount'] !== null
                && $data['penalty_amount'] !== '';
            $penalty = $hasOverride ? (int) $data['penalty_amount'] : $calculated['penalty_amount'];

            if ($penalty < 0) {
                throw ValidationException::withMessages([
                    'penalty_amount' => 'Denda tidak boleh negatif.',
                ]);
            }

            $oldStatus = $rental->status;
            $grandTotal = (int) $rental->subtotal - (int) $rental->discount + $penalty;
            $conditionNotes = isset($data['condition_notes']) && trim((string) $data['condition_notes']) !== ''
                ? trim((string) $data['condition_notes'])
                : null;

            $rental->update([
                'status' => RentalStatus::Returned->value,
                'penalty_total' => $penalty,
                'grand_total' => $grandTotal,
            ]);

            RentalReturn::query()->create([
                'rental_id' => $rental->id,
                'returned_at' => $returnedAt,
                'condition_notes' => $conditionNotes,
                'late_days' => $calculated['late_days'],
                'penalty_amount' => $penalty,
                'received_by' => Auth::id(),
            ]);

            $this->logger->log('rental.returned', $rental, [
                'status' => $oldStatus->value,
            ], [
                'status' => RentalStatus::Returned->value,
                'returned_at' => $returnedAt->toDateTimeString(),
                'late_days' => $calculated['late_days'],
                'penalty_amount' => $penalty,
                'grand_total' => $grandTotal,
            ]);

            $this->invoices->sync($rental->refresh());

            $this->forgetProducts($this->productIdsForRental($rental));

            return $rental->refresh();
        });
    }

    /**
     * @return array{late_days: int, penalty_amount: int}
     */
    public function calculateLateFee(Rental $rental, CarbonInterface $returnedAt): array
    {
        $rental->loadMissing('items.variant.product');

        $returnedDate = CarbonImmutable::parse($returnedAt->format('Y-m-d'))->startOfDay();
        $endDate = CarbonImmutable::parse($rental->end_date->format('Y-m-d'))->startOfDay();
        $lateDays = $returnedDate->gt($endDate) ? (int) $endDate->diffInDays($returnedDate) : 0;
        $penalty = 0;

        if ($lateDays > 0) {
            foreach ($rental->items as $item) {
                $lateFee = (int) ($item->variant?->product?->late_fee_per_day ?? 0);
                $penalty += $lateDays * $lateFee * (int) $item->qty;
            }
        }

        return [
            'late_days' => $lateDays,
            'penalty_amount' => $penalty,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: Customer, 1: list<array<string, int>>, 2: CarbonImmutable, 3: CarbonImmutable, 4: CarbonImmutable, 5: CarbonImmutable}
     */
    private function preparePayload(array $data, ?Rental $rental = null): array
    {
        $customer = $this->resolveCustomer($data);

        $eventStart = CarbonImmutable::parse((string) ($data['event_start_date'] ?? ''))->startOfDay();
        $eventEnd = CarbonImmutable::parse((string) ($data['event_end_date'] ?? ''))->startOfDay();
        $start = CarbonImmutable::parse((string) ($data['start_date'] ?? ''))->startOfDay();
        $end = CarbonImmutable::parse((string) ($data['end_date'] ?? ''))->startOfDay();

        $this->validateDateOrder($start, $eventStart, $eventEnd, $end);

        $eventDays = (int) $eventStart->diffInDays($eventEnd) + 1;
        $rawItems = $data['items'] ?? [];

        if (! is_array($rawItems) || $rawItems === []) {
            throw ValidationException::withMessages([
                'items' => 'Tambahkan minimal satu item sewa.',
            ]);
        }

        $normalized = [];

        foreach ($rawItems as $row) {
            if (! is_array($row)) {
                continue;
            }

            $variantId = (int) ($row['product_variant_id'] ?? $row['variant_id'] ?? 0);
            $qty = (int) ($row['qty'] ?? 0);
            $price = array_key_exists('price_per_day', $row) && $row['price_per_day'] !== null && $row['price_per_day'] !== ''
                ? (int) $row['price_per_day']
                : null;

            if ($variantId <= 0) {
                throw ValidationException::withMessages([
                    'items' => 'Varian produk tidak valid.',
                ]);
            }

            if ($qty < 1) {
                throw ValidationException::withMessages([
                    'items' => 'Jumlah setiap item minimal 1.',
                ]);
            }

            if ($price !== null && $price < 0) {
                throw ValidationException::withMessages([
                    'items' => 'Harga item tidak boleh negatif.',
                ]);
            }

            if (isset($normalized[$variantId])) {
                throw ValidationException::withMessages([
                    'items' => 'Varian yang sama tidak boleh dipilih lebih dari satu baris.',
                ]);
            }

            $normalized[$variantId] = [
                'product_variant_id' => $variantId,
                'qty' => $qty,
                'price_per_day' => $price,
            ];
        }

        if ($normalized === []) {
            throw ValidationException::withMessages([
                'items' => 'Tambahkan minimal satu item sewa.',
            ]);
        }

        $variants = ProductVariant::query()
            ->with('product')
            ->whereIn('id', array_keys($normalized))
            ->get()
            ->keyBy('id');

        $existingPrices = [];

        if ($rental) {
            $existingPrices = $rental->items->mapWithKeys(
                fn (RentalItem $item): array => [(int) $item->product_variant_id => (int) $item->price_per_day],
            )->all();
        }

        $pricingMode = $rental
            ? (in_array($rental->pricing_mode, ['per_package', 'per_day'], true) ? $rental->pricing_mode : $this->pricingMode())
            : $this->pricingMode();
        $itemDays = $pricingMode === 'per_day' ? $eventDays : 1;
        $items = [];

        foreach ($normalized as $variantId => $row) {
            $variant = $variants->get($variantId);

            if (! $variant) {
                throw ValidationException::withMessages([
                    'items' => 'Varian produk yang dipilih tidak ditemukan.',
                ]);
            }

            if (! $variant->is_active) {
                throw ValidationException::withMessages([
                    'items' => "Varian {$variant->sku} sedang nonaktif.",
                ]);
            }

            $price = $row['price_per_day']
                ?? $existingPrices[$variantId]
                ?? (int) $variant->product->price_per_day;

            $items[] = [
                'product_variant_id' => $variantId,
                'product_id' => (int) $variant->product_id,
                'qty' => (int) $row['qty'],
                'price_per_day' => (int) $price,
                'days' => $itemDays,
                'line_total' => (int) $row['qty'] * (int) $price * $itemDays,
            ];
        }

        return [$customer, $items, $eventStart, $eventEnd, $start, $end];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveCustomer(array $data): Customer
    {
        $customerId = $data['customer_id'] ?? null;

        if ($customerId !== null && $customerId !== '') {
            $customer = Customer::query()->find((int) $customerId);

            if (! $customer) {
                throw ValidationException::withMessages([
                    'customer_id' => 'Pelanggan yang dipilih tidak ditemukan.',
                ]);
            }

            return $customer;
        }

        $newCustomer = $data['new_customer'] ?? null;

        if (is_array($newCustomer) && trim((string) ($newCustomer['name'] ?? '')) !== '' && trim((string) ($newCustomer['phone'] ?? '')) !== '') {
            return $this->customers->create($newCustomer);
        }

        throw ValidationException::withMessages([
            'customer_id' => 'Pilih pelanggan atau isi data pelanggan baru.',
        ]);
    }

    private function validateDateOrder(CarbonImmutable $start, CarbonImmutable $eventStart, CarbonImmutable $eventEnd, CarbonImmutable $end): void
    {
        if ($start->gt($eventStart)) {
            throw ValidationException::withMessages([
                'start_date' => 'Tanggal kirim harus sama dengan atau sebelum tanggal acara mulai.',
            ]);
        }

        if ($eventStart->gt($eventEnd)) {
            throw ValidationException::withMessages([
                'event_end_date' => 'Tanggal acara selesai harus sama dengan atau setelah tanggal acara mulai.',
            ]);
        }

        if ($eventEnd->gt($end)) {
            throw ValidationException::withMessages([
                'end_date' => 'Batas kembali harus sama dengan atau setelah tanggal acara selesai.',
            ]);
        }

        $rentalDays = (int) $start->diffInDays($end) + 1;
        $maxDays = $this->maxDays();

        if ($rentalDays > $maxDays) {
            throw ValidationException::withMessages([
                'end_date' => "Masa sewa maksimal {$maxDays} hari.",
            ]);
        }
    }

    /**
     * @param  list<array<string, int>>  $items
     * @param  array<string, mixed>  $data
     */
    private function resolveDeposit(array $data, array $items, ?Rental $rental = null): int
    {
        if (array_key_exists('deposit', $data) && $data['deposit'] !== null && $data['deposit'] !== '') {
            $deposit = (int) $data['deposit'];

            if ($deposit < 0) {
                throw ValidationException::withMessages([
                    'deposit' => 'Deposit tidak boleh negatif.',
                ]);
            }

            return $deposit;
        }

        if ($rental) {
            return (int) $rental->deposit;
        }

        $variantIds = array_column($items, 'product_variant_id');
        $variants = ProductVariant::query()->with('product')->whereIn('id', $variantIds)->get()->keyBy('id');
        $deposit = 0;

        foreach ($items as $item) {
            $product = $variants->get($item['product_variant_id'])?->product;
            $deposit += (int) ($product?->deposit ?? 0) * (int) $item['qty'];
        }

        return $deposit;
    }

    /**
     * @param  list<array<string, int>>  $items
     * @return array{subtotal: int, discount: int, deposit: int, grand_total: int}
     */
    private function calculateTotals(array $items, int $discount, int $deposit): array
    {
        $subtotal = array_sum(array_map(fn (array $item): int => (int) $item['line_total'], $items));

        if ($discount < 0) {
            throw ValidationException::withMessages([
                'discount' => 'Diskon tidak boleh negatif.',
            ]);
        }

        if ($discount > $subtotal) {
            throw ValidationException::withMessages([
                'discount' => 'Diskon tidak boleh melebihi subtotal.',
            ]);
        }

        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'deposit' => $deposit,
            'grand_total' => $subtotal - $discount,
        ];
    }

    /**
     * @param  list<array<string, int>>  $items
     */
    private function storeItems(Rental $rental, array $items): void
    {
        foreach ($items as $item) {
            $rental->items()->create([
                'product_variant_id' => $item['product_variant_id'],
                'qty' => $item['qty'],
                'price_per_day' => $item['price_per_day'],
                'days' => $item['days'],
                'line_total' => $item['line_total'],
            ]);
        }
    }

    /**
     * @param  list<array<string, int>>  $items
     * @return list<array{variant_id: int, qty: int}>
     */
    private function itemsForAvailability(array $items): array
    {
        return array_map(fn (array $item): array => [
            'variant_id' => $item['product_variant_id'],
            'qty' => $item['qty'],
        ], $items);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: int|null, 1: array<int, int>}
     */
    private function normalizeMemberInput(array $data): array
    {
        $referrerId = $data['referrer_id'] ?? null;
        $referrerId = ($referrerId === null || $referrerId === '' || (int) $referrerId <= 0) ? null : (int) $referrerId;

        $preparers = [];

        foreach (($data['preparers'] ?? []) as $key => $value) {
            if (is_array($value)) {
                $memberId = (int) ($value['member_id'] ?? $value['id'] ?? 0);
                $weight = (int) ($value['weight'] ?? 1);
            } else {
                $memberId = (int) $key;
                $weight = (int) $value;
            }

            if ($memberId <= 0) {
                continue;
            }

            if ($weight < 1) {
                throw ValidationException::withMessages([
                    'preparers' => 'Bobot penyiap minimal 1.',
                ]);
            }

            if (isset($preparers[$memberId])) {
                throw ValidationException::withMessages([
                    'preparers' => 'Penyiap yang sama tidak boleh dipilih lebih dari sekali.',
                ]);
            }

            $preparers[$memberId] = $weight;
        }

        return [$referrerId, $preparers];
    }

    /**
     * @param  array<int, int>  $preparers
     */
    private function syncMembers(Rental $rental, ?int $referrerId, array $preparers, bool $writeLog): void
    {
        $selectedIds = array_values(array_unique(array_filter(array_merge(
            [$referrerId],
            array_keys($preparers),
        ))));

        $members = $selectedIds === []
            ? collect()
            : Member::query()
                ->whereIn('id', $selectedIds)
                ->where('is_active', true)
                ->get()
                ->keyBy('id');

        if ($referrerId !== null && ! $members->has($referrerId)) {
            throw ValidationException::withMessages([
                'referrer_id' => 'Referrer yang dipilih tidak ditemukan atau tidak aktif.',
            ]);
        }

        foreach (array_keys($preparers) as $memberId) {
            if (! $members->has($memberId)) {
                throw ValidationException::withMessages([
                    'preparers' => 'Penyiap yang dipilih tidak ditemukan atau tidak aktif.',
                ]);
            }
        }

        $oldMembers = $rental->members()->with('member:id,name')->get();
        $oldSnapshot = $this->membersSnapshot($oldMembers);

        $desired = [];

        if ($referrerId !== null) {
            $desired[] = [
                'member_id' => $referrerId,
                'role' => MemberRole::Referrer->value,
                'weight' => 1,
            ];
        }

        foreach ($preparers as $memberId => $weight) {
            $desired[] = [
                'member_id' => $memberId,
                'role' => MemberRole::Preparer->value,
                'weight' => $weight,
            ];
        }

        $newSnapshot = $this->membersSnapshotFromRows($desired, $members);

        if ($oldSnapshot === $newSnapshot) {
            return;
        }

        RentalMember::query()->where('rental_id', $rental->id)->delete();

        foreach ($desired as $row) {
            RentalMember::query()->create([
                'rental_id' => $rental->id,
                'member_id' => $row['member_id'],
                'role' => $row['role'],
                'weight' => $row['weight'],
            ]);
        }

        if ($writeLog) {
            $this->logger->log('rental.members_updated', $rental, [
                'members' => $oldSnapshot,
            ], [
                'members' => $newSnapshot,
            ]);
        }
    }

    /**
     * @return list<array{member_id: int, role: string, weight: int, name: string}>
     */
    private function membersSnapshot($members): array
    {
        return $members
            ->map(fn (RentalMember $row): array => [
                'member_id' => (int) $row->member_id,
                'role' => $row->role instanceof MemberRole ? $row->role->value : (string) $row->role,
                'weight' => (int) $row->weight,
                'name' => (string) ($row->member?->name ?? ''),
            ])
            ->sortBy(fn (array $row): string => $row['role'].'-'.$row['member_id'])
            ->values()
            ->all();
    }

    /**
     * @param  list<array{member_id: int, role: string, weight: int}>  $rows
     * @return list<array{member_id: int, role: string, weight: int, name: string}>
     */
    private function membersSnapshotFromRows(array $rows, Collection $members): array
    {
        // $members dapat berupa Eloquent Collection atau Support Collection saat kosong.
        return $this->buildMembersSnapshot($rows, $members);
    }

    /**
     * @param  list<array{member_id: int, role: string, weight: int}>  $rows
     * @return list<array{member_id: int, role: string, weight: int, name: string}>
     */
    private function buildMembersSnapshot(array $rows, Collection $members): array
    {
        return collect($rows)
            ->map(fn (array $row): array => [
                'member_id' => (int) $row['member_id'],
                'role' => (string) $row['role'],
                'weight' => (int) $row['weight'],
                'name' => (string) ($members->get($row['member_id'])?->name ?? ''),
            ])
            ->sortBy(fn (array $row): string => $row['role'].'-'.$row['member_id'])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function rentalSnapshot(Rental $rental): array
    {
        $rental->load(['items', 'members.member']);

        return [
            'customer_id' => $rental->customer_id,
            'start_date' => $rental->start_date?->toDateString(),
            'end_date' => $rental->end_date?->toDateString(),
            'event_start_date' => $rental->event_start_date?->toDateString(),
            'event_end_date' => $rental->event_end_date?->toDateString(),
            'subtotal' => $rental->subtotal,
            'discount' => $rental->discount,
            'deposit' => $rental->deposit,
            'grand_total' => $rental->grand_total,
            'items' => $rental->items->map(fn (RentalItem $item): array => [
                'product_variant_id' => (int) $item->product_variant_id,
                'qty' => (int) $item->qty,
                'price_per_day' => (int) $item->price_per_day,
                'days' => (int) $item->days,
                'line_total' => (int) $item->line_total,
            ])->all(),
            'members' => $this->membersSnapshot($rental->members),
        ];
    }

    /**
     * @param  array<int, int>  $variantIds
     */
    private function lockVariants(array $variantIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $variantIds)));
        sort($ids);

        if ($ids === []) {
            return;
        }

        ProductVariant::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private function lockRental(int $rentalId): Rental
    {
        return Rental::query()
            ->whereKey($rentalId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * @param  list<array<string, int>>  $items
     * @return list<int>
     */
    private function productIdsFromItems(array $items): array
    {
        return array_values(array_unique(array_map(fn (array $item): int => (int) $item['product_id'], $items)));
    }

    /**
     * @return list<int>
     */
    private function productIdsForRental(Rental $rental): array
    {
        return $rental->items()
            ->join('product_variants', 'product_variants.id', '=', 'rental_items.product_variant_id')
            ->pluck('product_variants.product_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $productIds
     */
    private function forgetProducts(array $productIds): void
    {
        $this->availability->forgetProducts($productIds);
    }

    private function nullableTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
