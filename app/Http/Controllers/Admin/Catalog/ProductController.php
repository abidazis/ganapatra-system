<?php

namespace App\Http\Controllers\Admin\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProductRequest;
use App\Http\Requests\Admin\UpdateProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(private ProductService $service) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'status' => ['nullable', 'in:published,draft'],
        ]);

        $products = Product::query()
            ->with('category')
            ->withCount(['variants' => fn ($query) => $query->where('is_active', true)])
            ->withSum(['variants as stock_total' => fn ($query) => $query->where('is_active', true)], 'stock_total')
            ->when($filters['q'] ?? null, fn ($query, string $term) => $query->where(function ($inner) use ($term): void {
                $inner->where('name', 'like', "%{$term}%")
                    ->orWhere('slug', 'like', "%{$term}%")
                    ->orWhereHas('variants', fn ($variantQuery) => $variantQuery->where('sku', 'like', "%{$term}%"));
            }))
            ->when($filters['category_id'] ?? null, fn ($query, $categoryId) => $query->where('category_id', $categoryId))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('is_published', $status === 'published'))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('admin.catalog.products.index', [
            'products' => $products,
            'categories' => Category::query()->orderBy('sort')->orderBy('name')->get(),
            'filters' => [
                'q' => $filters['q'] ?? '',
                'category_id' => $filters['category_id'] ?? '',
                'status' => $filters['status'] ?? '',
            ],
        ]);
    }

    public function create(): View
    {
        return view('admin.catalog.products.form', [
            'product' => new Product(['is_published' => false]),
            'categories' => Category::query()->orderBy('sort')->orderBy('name')->get(),
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $product = $this->service->create($this->payload($request));

        return redirect()->route('admin.catalog.products.edit', $product)
            ->with('success', 'Produk berhasil dibuat. Tambahkan gambar dan varian.');
    }

    public function show(Product $product): View
    {
        $product->load(['category', 'images', 'variants' => fn ($query) => $query->orderBy('id')]);

        return view('admin.catalog.products.show', [
            'product' => $product,
        ]);
    }

    public function edit(Product $product): View
    {
        $product->load(['category', 'images', 'variants' => fn ($query) => $query->orderBy('id')]);

        return view('admin.catalog.products.form', [
            'product' => $product,
            'categories' => Category::query()->orderBy('sort')->orderBy('name')->get(),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $this->service->update($product, $this->payload($request));

        return redirect()->route('admin.catalog.products.edit', $product)
            ->with('success', 'Produk berhasil diperbarui.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $this->service->delete($product);

        return redirect()->route('admin.catalog.products.index')
            ->with('success', 'Produk dihapus sementara. Gambar produk telah dihapus permanen.');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(StoreProductRequest $request): array
    {
        $data = $request->validated();
        $data['deposit'] = (int) ($data['deposit'] ?? 0);
        $data['late_fee_per_day'] = (int) ($data['late_fee_per_day'] ?? 0);
        $data['is_published'] = (bool) ($data['is_published'] ?? false);

        return $data;
    }
}
