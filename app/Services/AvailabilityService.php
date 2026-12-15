<?php

namespace App\Services;

use App\Enums\AvailabilityStatus;
use App\Enums\RentalStatus;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\RentalItem;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

class AvailabilityService
{
    private const CACHE_TTL_SECONDS = 300;

    public function bufferDays(): int
    {
        return max(0, (int) Setting::get('rental.buffer_days', 0));
    }

    public function leadDays(): int
    {
        return max(0, (int) Setting::get('rental.default_lead_days', 4));
    }

    public function returnDays(): int
    {
        return max(0, (int) Setting::get('rental.default_return_days', 2));
    }

    /**
     * Jendela pendudukan stok untuk sewa yang acaranya [eventStart, eventEnd]:
     * tanggal kirim = eventStart - lead, batas kembali = eventEnd + return,
     * ditambah buffer sesudah batas kembali.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function eventOccupancyWindow(CarbonInterface $eventStart, CarbonInterface $eventEnd): array
    {
        $start = $this->toDate($eventStart)->subDays($this->leadDays());
        $end = $this->toDate($eventEnd)->addDays($this->returnDays() + $this->bufferDays());

        return [$start, $end];
    }

    /**
     * Sisa stok minimum per varian aktif bila acara berlangsung pada rentang tanggal acara.
     *
     * @return array<int, int> variant_id => sisa stok minimum
     */
    public function getEventAvailability(Product $product, CarbonInterface $eventStart, CarbonInterface $eventEnd): array
    {
        $start = $this->toDate($eventStart);
        $end = $this->toDate($eventEnd);

        if ($end->lt($start)) {
            return [];
        }

        $variants = $product->variants()->where('is_active', true)->orderBy('id')->get();

        if ($variants->isEmpty()) {
            return [];
        }

        [$windowStart, $windowEnd] = $this->eventOccupancyWindow($start, $end);

        return $this->computeVariantAvailability($variants, $windowStart, $windowEnd);
    }

    /**
     * Detail ketersediaan tiap varian aktif untuk tanggal acara (halaman detail produk).
     * Ketersediaan dihitung dari jendela masa sewa hasil perluasan tanggal acara.
     *
     * @return list<array{id: int, size: string|null, color: string|null, sku: string, stock_total: int, available: int}>
     */
    public function getEventAvailabilityDetails(Product $product, CarbonInterface $eventStart, CarbonInterface $eventEnd): array
    {
        $start = $this->toDate($eventStart);
        $end = $this->toDate($eventEnd);

        if ($end->lt($start)) {
            return [];
        }

        $variants = $product->variants()->where('is_active', true)->orderBy('id')->get();
        [$windowStart, $windowEnd] = $this->eventOccupancyWindow($start, $end);
        $availability = $this->computeVariantAvailability($variants, $windowStart, $windowEnd);

        return $variants->map(fn (ProductVariant $variant): array => [
            'id' => $variant->id,
            'size' => $variant->size,
            'color' => $variant->color,
            'sku' => $variant->sku,
            'stock_total' => (int) $variant->stock_total,
            'available' => $availability[$variant->id] ?? 0,
        ])->all();
    }

    /**
     * Sisa stok minimum per varian untuk masa sewa aktual [start_date, end_date].
     * Sewa baru akan menempati [start_date, end_date + buffer].
     *
     * @param  list<int>  $variantIds
     * @return array<int, int> variant_id => sisa stok minimum
     */
    public function getRentalPeriodAvailability(array $variantIds, CarbonInterface $startDate, CarbonInterface $endDate, ?int $ignoreRentalId = null): array
    {
        $start = $this->toDate($startDate);
        $end = $this->toDate($endDate);

        if ($end->lt($start) || $variantIds === []) {
            return [];
        }

        $variants = ProductVariant::query()
            ->whereIn('id', array_values(array_unique(array_map('intval', $variantIds))))
            ->orderBy('id')
            ->get();

        if ($variants->isEmpty()) {
            return [];
        }

        return $this->computeVariantAvailability(
            $variants,
            $start,
            $end->addDays($this->bufferDays()),
            $ignoreRentalId,
        );
    }

    /**
     * Ketersediaan agregat per hari dalam satu bulan untuk kalender produk.
     * Tanggal D pada kalender berarti ketersediaan bila acara jatuh pada tanggal D.
     *
     * Status: available bila seluruh stok bebas, limited bila sebagian terpakai,
     * full bila tidak ada unit tersisa.
     *
     * @return array{month: string, total_stock: int, days: list<array{date: string, status: string, remaining: int, total_stock: int}>}
     */
    public function monthlyAvailability(Product $product, string $month): array
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw ValidationException::withMessages([
                'month' => 'Format bulan harus YYYY-MM.',
            ]);
        }

        $monthStart = CarbonImmutable::createFromFormat('!Y-m', $month);

        if (! $monthStart || $monthStart->format('Y-m') !== $month) {
            throw ValidationException::withMessages([
                'month' => 'Format bulan harus YYYY-MM.',
            ]);
        }

        $monthStart = $monthStart->startOfDay();
        $monthEnd = $monthStart->endOfMonth()->startOfDay();
        $version = $this->version($product->id);
        $buffer = $this->bufferDays();
        $lead = $this->leadDays();
        $return = $this->returnDays();
        $cacheKey = "availability:{$product->id}:v{$version}:b{$buffer}:l{$lead}:r{$return}:{$month}";

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($product, $monthStart, $monthEnd, $month, $lead, $return, $buffer): array {
            $variants = $product->variants()->where('is_active', true)->get();
            $totalStock = (int) $variants->sum('stock_total');

            $loadStart = $monthStart->subDays($lead);
            $loadEnd = $monthEnd->addDays($return + $buffer);
            $bookings = $variants->isEmpty()
                ? collect()
                : $this->loadBookings($variants->pluck('id')->all(), $loadStart, $loadEnd);

            $days = [];
            $cursor = $monthStart->copy();

            while ($cursor->lte($monthEnd)) {
                $date = $cursor->toDateString();
                $windowStart = $cursor->subDays($lead);
                $windowEnd = $cursor->addDays($return + $buffer);
                $dayBookings = $bookings->filter(
                    fn (object $booking): bool => $booking->block_start <= $windowEnd->toDateString()
                        && $booking->block_end >= $windowStart->toDateString(),
                );

                $remaining = $this->minimumRemainingOnRange($dayBookings, $windowStart, $windowEnd, $totalStock);

                if ($totalStock <= 0 || $remaining <= 0) {
                    $status = AvailabilityStatus::Full->value;
                } elseif ($remaining < $totalStock) {
                    $status = AvailabilityStatus::Limited->value;
                } else {
                    $status = AvailabilityStatus::Available->value;
                }

                $days[] = [
                    'date' => $date,
                    'status' => $status,
                    'remaining' => $remaining,
                    'total_stock' => $totalStock,
                ];

                $cursor = $cursor->addDay();
            }

            return [
                'month' => $month,
                'total_stock' => $totalStock,
                'days' => $days,
            ];
        });
    }

    /**
     * Pastikan stok mencukupi untuk seluruh item pada masa sewa aktual [start_date, end_date].
     * Wajib dipanggil di dalam transaksi DB; baris varian dikunci berurutan id naik.
     *
     * @param  array<int|string, int|array{variant_id?: int|string, id?: int|string, qty?: int|string}|int>  $items
     *
     * @throws ValidationException
     */
    public function assertAvailable(array $items, CarbonInterface $startDate, CarbonInterface $endDate, ?int $ignoreRentalId = null): void
    {
        $requested = $this->normalizeItems($items);

        if ($requested === []) {
            return;
        }

        $start = $this->toDate($startDate);
        $end = $this->toDate($endDate);

        if ($end->lt($start)) {
            throw ValidationException::withMessages([
                'end_date' => 'Batas kembali harus sama dengan atau setelah tanggal kirim.',
            ]);
        }

        $variants = ProductVariant::query()
            ->whereIn('id', array_keys($requested))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        $existingVariantIds = $ignoreRentalId !== null
            ? RentalItem::query()
                ->where('rental_id', $ignoreRentalId)
                ->pluck('product_variant_id')
                ->map(fn ($id): int => (int) $id)
                ->all()
            : [];

        foreach ($requested as $variantId => $qty) {
            $variant = $variants->get($variantId);

            if (! $variant) {
                throw ValidationException::withMessages([
                    'items' => 'Varian produk yang dipilih tidak ditemukan.',
                ]);
            }

            if (! $variant->is_active && ! in_array((int) $variant->id, $existingVariantIds, true)) {
                throw ValidationException::withMessages([
                    'items' => "Varian {$variant->sku} sedang nonaktif.",
                ]);
            }
        }

        $availability = $this->computeVariantAvailability(
            $variants->values(),
            $start,
            $end->addDays($this->bufferDays()),
            $ignoreRentalId,
        );

        foreach ($requested as $variantId => $qty) {
            $variant = $variants->get($variantId);
            $available = $availability[$variantId] ?? 0;

            if ($qty > $available) {
                throw ValidationException::withMessages([
                    'items' => "Stok varian {$variant->sku} tidak mencukupi untuk tanggal yang dipilih (sisa minimum {$available}).",
                ]);
            }
        }
    }

    /**
     * ID produk yang memiliki setidaknya satu varian aktif dengan stok tersedia >= 1
     * bila acara berlangsung pada rentang tanggal acara.
     *
     * @param  list<int>  $productIds
     * @return list<int>
     */
    public function availableProductIds(array $productIds, CarbonInterface $eventStart, CarbonInterface $eventEnd): array
    {
        if ($productIds === []) {
            return [];
        }

        $start = $this->toDate($eventStart);
        $end = $this->toDate($eventEnd);

        if ($end->lt($start)) {
            return [];
        }

        $variants = ProductVariant::query()
            ->whereIn('product_id', $productIds)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        if ($variants->isEmpty()) {
            return [];
        }

        [$windowStart, $windowEnd] = $this->eventOccupancyWindow($start, $end);
        $availability = $this->computeVariantAvailability($variants, $windowStart, $windowEnd);
        $availableProductIds = [];

        foreach ($variants as $variant) {
            if (($availability[$variant->id] ?? 0) >= 1) {
                $availableProductIds[$variant->product_id] = true;
            }
        }

        return array_values(array_map('intval', array_keys($availableProductIds)));
    }

    /**
     * Qty puncak yang sudah menempati stok pada hari mana pun mulai hari ini ke depan.
     */
    public function peakBookedFromToday(ProductVariant $variant): int
    {
        $today = CarbonImmutable::today();
        $buffer = $this->bufferDays();

        $rows = RentalItem::query()
            ->join('rentals', 'rentals.id', '=', 'rental_items.rental_id')
            ->where('rental_items.product_variant_id', $variant->id)
            ->whereIn('rentals.status', [RentalStatus::Booked->value, RentalStatus::PickedUp->value])
            ->whereNull('rentals.deleted_at')
            ->where(function ($query) use ($today, $buffer): void {
                $query->where('rentals.end_date', '>=', $today->subDays($buffer)->toDateString())
                    ->orWhere('rentals.status', RentalStatus::PickedUp->value);
            })
            ->select([
                'rental_items.qty',
                'rentals.start_date',
                'rentals.end_date',
                'rentals.status',
            ])
            ->get();

        $blocks = [];

        foreach ($rows as $row) {
            $start = CarbonImmutable::parse($row->start_date);
            $end = CarbonImmutable::parse($row->end_date);

            if ($row->status === RentalStatus::PickedUp->value && $end->lt($today)) {
                $end = $today;
            }

            $blockStart = $start->max($today);
            $blockEnd = $end->addDays($buffer);

            if ($blockEnd->lt($today)) {
                continue;
            }

            $blocks[] = [
                'start' => $blockStart->toDateString(),
                'end' => $blockEnd->toDateString(),
                'qty' => (int) $row->qty,
            ];
        }

        if ($blocks === []) {
            return 0;
        }

        $candidateDates = [$today->toDateString()];

        foreach ($blocks as $block) {
            $candidateDates[] = $block['start'];
        }

        $peak = 0;

        foreach (array_unique($candidateDates) as $date) {
            $total = 0;

            foreach ($blocks as $block) {
                if ($block['start'] <= $date && $date <= $block['end']) {
                    $total += $block['qty'];
                }
            }

            $peak = max($peak, $total);
        }

        return $peak;
    }

    /**
     * Naikkan versi cache ketersediaan produk sehingga semua cache bulanan lama tidak dipakai.
     */
    public function forgetProduct(int|Product $product): void
    {
        $productId = $product instanceof Product ? $product->id : $product;

        if ($productId === null) {
            return;
        }

        Cache::forever($this->versionKey($productId), $this->version($productId) + 1);
    }

    public function forgetProducts(array $productIds): void
    {
        foreach (array_unique(array_filter(array_map('intval', $productIds))) as $productId) {
            $this->forgetProduct($productId);
        }
    }

    public function version(int $productId): int
    {
        return (int) Cache::get($this->versionKey($productId), 1);
    }

    public function versionKey(int $productId): string
    {
        return "availability:v:{$productId}";
    }

    /**
     * @param  Collection<int, ProductVariant>  $variants
     * @return array<int, int>
     */
    private function computeVariantAvailability(Collection $variants, CarbonImmutable $windowStart, CarbonImmutable $windowEnd, ?int $ignoreRentalId = null): array
    {
        if ($variants->isEmpty()) {
            return [];
        }

        if ($windowEnd->lt($windowStart)) {
            $result = [];

            foreach ($variants as $variant) {
                $result[$variant->id] = max(0, (int) $variant->stock_total);
            }

            return $result;
        }

        $bookings = $this->loadBookings($variants->pluck('id')->all(), $windowStart, $windowEnd, $ignoreRentalId);
        $dates = [];
        $cursor = $windowStart->copy();

        while ($cursor->lte($windowEnd)) {
            $dates[] = $cursor->toDateString();
            $cursor = $cursor->addDay();
        }

        $result = [];

        foreach ($variants as $variant) {
            $stock = (int) $variant->stock_total;
            $minRemaining = $stock;
            $variantBookings = $bookings->where('product_variant_id', $variant->id);

            foreach ($dates as $date) {
                $used = 0;

                foreach ($variantBookings as $booking) {
                    if ($booking->block_start <= $date && $date <= $booking->block_end) {
                        $used += (int) $booking->qty;
                    }
                }

                $minRemaining = min($minRemaining, $stock - $used);
            }

            $result[$variant->id] = max(0, $minRemaining);
        }

        return $result;
    }

    /**
     * @param  Collection<int, object>  $bookings
     */
    private function minimumRemainingOnRange(Collection $bookings, CarbonImmutable $windowStart, CarbonImmutable $windowEnd, int $totalStock): int
    {
        $minRemaining = $totalStock;
        $cursor = $windowStart->copy();

        while ($cursor->lte($windowEnd)) {
            $used = $this->usedQuantityOnDate($bookings, $cursor->toDateString());
            $minRemaining = min($minRemaining, $totalStock - $used);
            $cursor = $cursor->addDay();
        }

        return max(0, $minRemaining);
    }

    /**
     * Ambil seluruh sewa booked/picked_up yang masa pendudukannya beririsan dengan jendela.
     * Pendudukan = [start_date, max(end_date, hari_ini untuk picked_up) + buffer].
     *
     * @param  list<int>  $variantIds
     * @return Collection<int, object{product_variant_id: int, qty: int, status: string, block_start: string, block_end: string}>
     */
    private function loadBookings(array $variantIds, CarbonImmutable $windowStart, CarbonImmutable $windowEnd, ?int $ignoreRentalId = null): Collection
    {
        if ($variantIds === []) {
            return collect();
        }

        $buffer = $this->bufferDays();
        $today = CarbonImmutable::today();
        $windowStartDate = $windowStart->toDateString();
        $windowEndDate = $windowEnd->toDateString();

        return RentalItem::query()
            ->join('rentals', 'rentals.id', '=', 'rental_items.rental_id')
            ->whereIn('rental_items.product_variant_id', $variantIds)
            ->whereIn('rentals.status', [RentalStatus::Booked->value, RentalStatus::PickedUp->value])
            ->whereNull('rentals.deleted_at')
            ->when($ignoreRentalId !== null, fn ($query) => $query->where('rentals.id', '!=', $ignoreRentalId))
            ->where('rentals.start_date', '<=', $windowEndDate)
            ->where(function ($query) use ($windowStart, $buffer): void {
                $query->where('rentals.end_date', '>=', $windowStart->subDays($buffer)->toDateString())
                    ->orWhere('rentals.status', RentalStatus::PickedUp->value);
            })
            ->select([
                'rental_items.product_variant_id',
                'rental_items.qty',
                'rentals.start_date',
                'rentals.end_date',
                'rentals.status',
            ])
            ->get()
            ->map(function (object $row) use ($today, $buffer): object {
                $row->product_variant_id = (int) $row->product_variant_id;
                $row->qty = (int) $row->qty;
                $end = CarbonImmutable::parse($row->end_date);

                if ($row->status === RentalStatus::PickedUp->value && $end->lt($today)) {
                    $end = $today;
                }

                $row->block_start = CarbonImmutable::parse($row->start_date)->toDateString();
                $row->block_end = $end->addDays($buffer)->toDateString();

                return $row;
            })
            ->filter(
                fn (object $row): bool => $row->block_start <= $windowEndDate && $row->block_end >= $windowStartDate,
            )
            ->values();
    }

    private function usedQuantityOnDate(Collection $bookings, string $date): int
    {
        $used = 0;

        foreach ($bookings as $booking) {
            if ($booking->block_start <= $date && $date <= $booking->block_end) {
                $used += (int) $booking->qty;
            }
        }

        return $used;
    }

    /**
     * @param  array<int|string, mixed>  $items
     * @return array<int, int> variant_id => total qty
     */
    private function normalizeItems(array $items): array
    {
        $requested = [];

        foreach ($items as $key => $value) {
            if (is_array($value)) {
                $variantId = (int) ($value['variant_id'] ?? $value['id'] ?? 0);
                $qty = (int) ($value['qty'] ?? 0);
            } else {
                $variantId = (int) $key;
                $qty = (int) $value;
            }

            if ($variantId <= 0) {
                throw ValidationException::withMessages([
                    'items' => 'Varian produk tidak valid.',
                ]);
            }

            if ($qty <= 0) {
                throw ValidationException::withMessages([
                    'items' => 'Jumlah sewa harus lebih dari 0.',
                ]);
            }

            $requested[$variantId] = ($requested[$variantId] ?? 0) + $qty;
        }

        return $requested;
    }

    private function toDate(CarbonInterface $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date->format('Y-m-d'))->startOfDay();
    }
}
