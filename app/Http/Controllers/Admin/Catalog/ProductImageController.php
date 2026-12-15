<?php

namespace App\Http\Controllers\Admin\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProductImageRequest;
use App\Http\Requests\Admin\UpdateProductImageSortRequest;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\ProductService;
use Illuminate\Http\RedirectResponse;

class ProductImageController extends Controller
{
    public function __construct(private ProductService $service) {}

    public function store(StoreProductImageRequest $request, Product $product): RedirectResponse
    {
        $this->service->addImages($product, $request->file('images'));

        return back()->with('success', 'Gambar produk berhasil diunggah.');
    }

    public function updateSort(UpdateProductImageSortRequest $request, Product $product, ProductImage $image): RedirectResponse
    {
        abort_unless($image->product_id === $product->id, 404);

        $this->service->updateImageSort($product, $image, (int) $request->validated('sort'));

        return back()->with('success', 'Urutan gambar diperbarui.');
    }

    public function destroy(Product $product, ProductImage $image): RedirectResponse
    {
        abort_unless($image->product_id === $product->id, 404);

        $this->service->deleteImage($product, $image);

        return back()->with('success', 'Gambar produk dihapus permanen.');
    }
}
