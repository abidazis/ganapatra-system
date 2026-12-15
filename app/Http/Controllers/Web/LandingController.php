<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Services\AvailabilityService;
use App\Services\ImageService;
use App\Services\LandingContentService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LandingController extends Controller
{
    public function __construct(
        private LandingContentService $contentService,
        private AvailabilityService $availability,
    ) {}

    public function home(): View
    {
        $products = Product::query()
            ->with('category')
            ->where('is_published', true)
            ->withSum(['variants as total_stock' => fn ($query) => $query->where('is_active', true)], 'stock_total')
            ->latest()
            ->limit(6)
            ->get();

        return view('landing.home', array_merge($this->sharedData(), [
            'content' => $this->contentService->content(),
            'products' => $products,
            'lowestPrice' => (int) (Product::query()->where('is_published', true)->min('price_per_day') ?? 0),
        ]));
    }

    public function catalog(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:120'],
            'start_date' => ['nullable', 'required_with:end_date', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'required_with:start_date', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ]);

        $search = isset($filters['q']) ? trim((string) $filters['q']) : null;
        $categorySlug = $filters['category'] ?? null;
        $startDate = $filters['start_date'] ?? null;
        $endDate = $filters['end_date'] ?? null;

        $query = Product::query()
            ->with('category')
            ->where('is_published', true)
            ->withSum(['variants as total_stock' => fn ($variantQuery) => $variantQuery->where('is_active', true)], 'stock_total')
            ->when($search, function ($productQuery, string $term): void {
                $productQuery->where(function ($inner) use ($term): void {
                    $inner->where('name', 'like', "%{$term}%")
                        ->orWhere('description', 'like', "%{$term}%")
                        ->orWhereHas('variants', fn ($variantQuery) => $variantQuery->where('sku', 'like', "%{$term}%"));
                });
            })
            ->when($categorySlug, function ($productQuery, string $slug): void {
                $productQuery->whereHas('category', fn ($categoryQuery) => $categoryQuery->where('slug', $slug));
            });

        $dateFilterApplied = false;

        if ($startDate && $endDate) {
            $dateFilterApplied = true;
            $productIds = (clone $query)->pluck('id')->all();
            $availableIds = $this->availability->availableProductIds(
                $productIds,
                CarbonImmutable::parse($startDate),
                CarbonImmutable::parse($endDate),
            ); // start_date/end_date pada filter katalog = tanggal acara.

            $query->whereIn('id', $availableIds === [] ? [0] : $availableIds);
        }

        $products = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(12)
            ->withQueryString();

        return view('landing.catalog.index', array_merge($this->sharedData(), [
            'categories' => Category::query()->where('is_active', true)->orderBy('sort')->orderBy('name')->get(),
            'products' => $products,
            'filters' => [
                'q' => $search ?? '',
                'category' => $categorySlug ?? '',
                'start_date' => $startDate ?? '',
                'end_date' => $endDate ?? '',
            ],
            'dateFilterApplied' => $dateFilterApplied,
        ]));
    }

    public function product(Product $product): View
    {
        abort_unless($product->is_published, 404);

        $product->load([
            'category',
            'images',
            'variants' => fn ($query) => $query->where('is_active', true)->orderBy('id'),
        ]);

        return view('landing.catalog.show', array_merge($this->sharedData(), [
            'product' => $product,
            'title' => $product->meta_title ?: $product->name,
            'metaDescription' => $product->meta_description ?: str($product->description)->limit(155)->toString(),
            'ogImage' => $product->thumbnail_path ? app(ImageService::class)->url($product->thumbnail_path) : null,
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function sharedData(): array
    {
        return [
            'companyName' => Setting::get('company.name', 'Ganapatra'),
            'whatsapp' => (string) Setting::get('company.whatsapp', ''),
            'address' => Setting::get('company.address', ''),
            'email' => Setting::get('company.email', ''),
            'phone' => Setting::get('company.phone', ''),
            'pricingMode' => (string) Setting::get('rental.pricing_mode', 'per_package'),
            'rentalLeadDays' => $this->availability->leadDays(),
            'rentalReturnDays' => $this->availability->returnDays(),
        ];
    }
}
