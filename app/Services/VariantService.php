<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Validation\ValidationException;

class VariantService
{
    public function __construct(private AvailabilityService $availability) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Product $product, array $data): ProductVariant
    {
        $variant = $product->variants()->create($data);
        $this->availability->forgetProduct($product);

        return $variant;
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function update(ProductVariant $variant, array $data): ProductVariant
    {
        if (array_key_exists('stock_total', $data)) {
            $this->assertStockNotBelowFutureBookings($variant, (int) $data['stock_total']);
        }

        $variant->update($data);
        $this->availability->forgetProduct($variant->product_id);

        return $variant->refresh();
    }

    /**
     * @throws ValidationException
     */
    public function updateStock(ProductVariant $variant, int $stockTotal): ProductVariant
    {
        return $this->update($variant, ['stock_total' => $stockTotal]);
    }

    /**
     * Varian yang sudah dipakai pada rental_items hanya dinonaktifkan, tidak dihapus permanen.
     *
     * @return 'deleted'|'deactivated'
     */
    public function deleteOrDeactivate(ProductVariant $variant): string
    {
        $productId = $variant->product_id;

        if ($variant->rentalItems()->exists()) {
            $variant->update(['is_active' => false]);
            $this->availability->forgetProduct($productId);

            return 'deactivated';
        }

        $variant->delete();
        $this->availability->forgetProduct($productId);

        return 'deleted';
    }

    /**
     * @throws ValidationException
     */
    private function assertStockNotBelowFutureBookings(ProductVariant $variant, int $newStock): void
    {
        if ($newStock < 0) {
            throw ValidationException::withMessages([
                'stock_total' => 'Stok tidak boleh bernilai negatif.',
            ]);
        }

        $peak = $this->availability->peakBookedFromToday($variant);

        if ($newStock < $peak) {
            throw ValidationException::withMessages([
                'stock_total' => "Stok tidak boleh kurang dari {$peak} karena sudah ada pesanan aktif pada hari yang akan datang.",
            ]);
        }
    }
}
