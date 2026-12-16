<?php

namespace App\Http\Controllers\Admin\Finance;

use App\Enums\FinanceCategoryType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Finance\FinanceCategoryRequest;
use App\Models\FinanceCategory;
use App\Services\FinanceCategoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class FinanceCategoryController extends Controller
{
    public function __construct(private FinanceCategoryService $categories) {}

    public function index(): View
    {
        return view('admin.finance.categories.index', [
            'categories' => FinanceCategory::query()
                ->withCount('transactions')
                ->orderBy('type')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.finance.categories.form', [
            'category' => new FinanceCategory(['affects_profit' => true, 'is_active' => true]),
            'types' => FinanceCategoryType::cases(),
            'mode' => 'create',
            'formAction' => route('admin.finance.categories.store'),
            'method' => 'POST',
        ]);
    }

    public function store(FinanceCategoryRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['affects_profit'] = (bool) ($data['affects_profit'] ?? true);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        $category = $this->categories->create($data);

        return redirect()->route('admin.finance.categories.index')
            ->with('success', "Kategori {$category->name} berhasil dibuat.");
    }

    public function edit(FinanceCategory $category): View
    {
        return view('admin.finance.categories.form', [
            'category' => $category,
            'types' => FinanceCategoryType::cases(),
            'mode' => 'edit',
            'formAction' => route('admin.finance.categories.update', $category),
            'method' => 'PUT',
        ]);
    }

    public function update(FinanceCategoryRequest $request, FinanceCategory $category): RedirectResponse
    {
        $data = $request->validated();
        $data['affects_profit'] = (bool) ($data['affects_profit'] ?? true);
        $data['is_active'] = (bool) ($data['is_active'] ?? true);

        $category = $this->categories->update($category, $data);

        return redirect()->route('admin.finance.categories.index')
            ->with('success', "Kategori {$category->name} berhasil diperbarui.");
    }

    public function destroy(FinanceCategory $category): RedirectResponse
    {
        $name = $category->name;
        $this->categories->delete($category);

        return redirect()->route('admin.finance.categories.index')
            ->with('success', "Kategori {$name} berhasil dihapus.");
    }
}
