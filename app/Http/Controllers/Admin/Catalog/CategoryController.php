<?php

namespace App\Http\Controllers\Admin\Catalog;

use App\Enums\CategoryType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCategoryRequest;
use App\Http\Requests\Admin\UpdateCategoryRequest;
use App\Models\Category;
use App\Services\CategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function __construct(private CategoryService $service) {}

    public function index(): View
    {
        return view('admin.catalog.categories.index', [
            'categories' => Category::query()
                ->withCount(['products' => fn ($query) => $query->withTrashed()])
                ->orderBy('sort')
                ->orderBy('name')
                ->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('admin.catalog.categories.form', [
            'category' => new Category(['is_active' => true, 'sort' => 0]),
            'types' => CategoryType::cases(),
        ]);
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        $this->service->create($this->payload($request));

        return redirect()->route('admin.catalog.categories.index')
            ->with('success', 'Kategori berhasil ditambahkan.');
    }

    public function edit(Category $category): View
    {
        return view('admin.catalog.categories.form', [
            'category' => $category,
            'types' => CategoryType::cases(),
        ]);
    }

    public function update(UpdateCategoryRequest $request, Category $category): RedirectResponse
    {
        $this->service->update($category, $this->payload($request));

        return redirect()->route('admin.catalog.categories.index')
            ->with('success', 'Kategori berhasil diperbarui.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        $this->service->delete($category);

        return redirect()->route('admin.catalog.categories.index')
            ->with('success', 'Kategori berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(StoreCategoryRequest $request): array
    {
        $data = $request->validated();
        $data['sort'] = (int) ($data['sort'] ?? 0);
        $data['is_active'] = (bool) ($data['is_active'] ?? false);

        return $data;
    }
}
