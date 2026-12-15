<?php

namespace App\Http\Controllers\Admin\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreVariantRequest;
use App\Http\Requests\Admin\UpdateVariantRequest;
use App\Http\Requests\Admin\UpdateVariantStockRequest;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\VariantService;
use Illuminate\Http\RedirectResponse;

class ProductVariantController extends Controller
{
    public function __construct(private VariantService $service) {}

    public function store(StoreVariantRequest $request, Product $product): RedirectResponse
    {
        $this->service->create($product, $request->validated());

        return back()->with('success', 'Varian produk berhasil ditambahkan.');
    }

    public function update(UpdateVariantRequest $request, ProductVariant $variant): RedirectResponse
    {
        $this->service->update($variant, $request->validated());

        return back()->with('success', 'Varian produk berhasil diperbarui.');
    }

    public function updateStock(UpdateVariantStockRequest $request, ProductVariant $variant): RedirectResponse
    {
        $this->service->updateStock($variant, (int) $request->validated('stock_total'));

        return back()->with('success', 'Stok varian berhasil diperbarui.');
    }

    public function destroy(ProductVariant $variant): RedirectResponse
    {
        $result = $this->service->deleteOrDeactivate($variant);

        $message = $result === 'deactivated'
            ? 'Varian sudah dipakai pada penyewaan sehingga dinonaktifkan (tidak dihapus permanen).'
            : 'Varian berhasil dihapus.';

        return back()->with('success', $message);
    }
}
