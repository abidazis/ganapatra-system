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
        return max(0, (int) Setting::get('rental.buffer_days', 1));
    }

    /**
     * Sisa stok minimum per varian aktif pada rentang tanggal.
     *
     * Rumus: min untuk setiap hari d dalam [start, end] dari
     * (stock_total - SUM(qty sewa booked/picked_up yang efektif mencakup d)).
     *
     * @return array<int, int> variant_id => sisa stok minimum
     */
    public function getVariantAvailability(Product $product, CarbonInterface $startDate, CarbonInterface $endDate): array
    {
        $start = $this->toDate($startDate);
        $end = $this->toDate($endDate);

        if ($end->lt($start)) {
            return [];
        }

        $variants = $product->variants()->where('is_active', true)->get();

        if ($variants->isEmpty()) {
            return [];
        }

        return $this->computeVariantAvailability($variants, $start, $end);
    }

    /**
     * Detail ketersediaan tiap varian aktif untuk rentang tanggal (halaman detail produk).
     *
     * @return list<array{id: int, size: string|null, color: string|null, sku: string, stock_total: int, available: int}>
     */
    public function getVariantAvailabilityDetails(Product $product, CarbonInterface $startDate, CarbonInterface $endDate): array
    {
        $start = $this->toDate($startDate);
        $end = $this->toDate($endDate);

        if ($end->lt($start)) {
            return [];
        }

        $variants = $product->variants()->where('is_active', true)->orderBy('id')->get();
        $availability = $this->computeVariantAvailability($variants, $start, $end);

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
     * Ketersediaan agregat per hari dalam satu bulan untuk kalender produk.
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
        $cacheKey = "availability:{$product->id}:v{$version}:b{$buffer}:{$month}";

        return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () use ($product, $monthStart, $monthEnd, $month): array {
            $variants = $product->variants()->where('is_active', true)->get();
            $totalStock = (int) $variants->sum('stock_total');
            $bookings = $variants->isEmpty()
                ? collect()
                : $this->loadBookings($variants->pluck('id')->all(), $monthStart, $monthEnd);

            $days = [];
            $cursor = $monthStart->copy();

            while ($cursor->lte($monthEnd)) {
                $date = $cursor->toDateString();
                $used = $this->usedQuantityOnDate($bookings, $date);
                $remaining = max(0, $totalStock - $used);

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
     * Pastikan stok mencukupi untuk seluruh item pada rentang tanggal.
     * Wajib dipanggil di dalam transaksi DB; baris varian dikunci dengan lockForUpdate.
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
                'end_date' => 'Tanggal selesai harus sama dengan atau setelah tanggal mulai.',
            ]);
        }

        $variants = ProductVariant::query()
            ->whereIn('id', array_keys($requested))
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($requested as $variantId => $qty) {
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
        }

        $availability = $this->computeVariantAvailability($variants->values(), $start, $end, $ignoreRentalId);

        foreach ($requested as $variantId => $qty) {
            $variant = $variants->get($variantId);
            $available = $availability[$variantId] ?? 0;

            if ($qty > $available) {
                throw ValidationException::withMessages([
                    'items' => "Stok varian {$variant->sku} tidak mencukupi untuk tanggal yang dipilih (tersisa {$available}).",
                ]);
            }
        }
    }

    /**
     * ID produk yang memiliki setidaknya satu varian aktif dengan stok tersedia >= 1 pada rentang tanggal.
     *
     * @param  list<int>  $productIds
     * @return list<int>
     */
    public function availableProductIds(array $productIds, CarbonInterface $startDate, CarbonInterface $endDate): array
    {
        if ($productIds === []) {
            return [];
        }

        $start = $this->toDate($startDate);
        $end = $this->toDate($endDate);

        if ($end->lt($start)) {
            return [];
        }

        $variants = ProductVariant::query()
            ->whereIn('product_id', $productIds)
            ->where('is_active', true)
            ->get();

        if ($variants->isEmpty()) {
            return [];
        }

        $availability = $this->computeVariantAvailability($variants, $start, $end);
        $availableProductIds = [];

        foreach ($variants as $variant) {
            if (($availability[$variant->id] ?? 0) >= 1) {
                $availableProductIds[$variant->product_id] = true;
            }
        }

        return array_values(array_map('intval', array_keys($availableProductIds)));
    }

    /**
     * Qty puncak yang sudah dipesan pada hari mana pun mulai hari ini ke depan.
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
            ->where('rentals.end_date', '>=', $today->subDays($buffer)->toDateString())
            ->select([
                'rental_items.qty',
                'rentals.start_date',
                'rentals.end_date',
            ])
            ->get();

        $blocks = [];

        foreach ($rows as $row) {
            $blockStart = CarbonImmutable::parse($row->start_date)->subDays($buffer);
            $blockEnd = CarbonImmutable::parse($row->end_date)->addDays($buffer);

            if ($blockEnd->lt($today)) {
                continue;
            }

            $blocks[] = [
                'start' => $blockStart->max($today)->toDateString(),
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
     * Fase 3 wajib memanggil ini untuk setiap produk pada sewa yang dibuat/diubah/dibatalkan/dikembalikan.
     */
    public function forgetProduct(int|Product $product): void
    {
        $productId = $product instanceof Product ? $product->id : $product;

        if ($productId === null) {
            return;
        }

        Cache::forever($this->versionKey($productId), $this->version($productId) + 1);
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
    private function computeVariantAvailability(Collection $variants, CarbonImmutable $start, CarbonImmutable $end, ?int $ignoreRentalId = null): array
    {
        if ($variants->isEmpty()) {
            return [];
        }

        $bookings = $this->loadBookings($variants->pluck('id')->all(), $start, $end, $ignoreRentalId);
        $dates = [];
        $cursor = $start->copy();

        while ($cursor->lte($end)) {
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
     * @param  list<int>  $variantIds
     * @return Collection<int, object{product_variant_id: int, qty: int, block_start: string, block_end: string}>
     */
    private function loadBookings(array $variantIds, CarbonImmutable $start, CarbonImmutable $end, ?int $ignoreRentalId = null): Collection
    {
        if ($variantIds === []) {
            return collect();
        }

        $buffer = $this->bufferDays();

        return RentalItem::query()
            ->join('rentals', 'rentals.id', '=', 'rental_items.rental_id')
            ->whereIn('rental_items.product_variant_id', $variantIds)
            ->whereIn('rentals.status', [RentalStatus::Booked->value, RentalStatus::PickedUp->value])
            ->whereNull('rentals.deleted_at')
            ->when($ignoreRentalId !== null, fn ($query) => $query->where('rentals.id', '!=', $ignoreRentalId))
            ->where('rentals.start_date', '<=', $end->addDays($buffer)->toDateString())
            ->where('rentals.end_date', '>=', $start->subDays($buffer)->toDateString())
            ->select([
                'rental_items.product_variant_id',
                'rental_items.qty',
                'rentals.start_date',
                'rentals.end_date',
            ])
            ->get()
            ->map(function (object $row) use ($buffer): object {
                $row->product_variant_id = (int) $row->product_variant_id;
                $row->qty = (int) $row->qty;
                $row->block_start = CarbonImmutable::parse($row->start_date)->subDays($buffer)->toDateString();
                $row->block_end = CarbonImmutable::parse($row->end_date)->addDays($buffer)->toDateString();

                return $row;
            });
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
