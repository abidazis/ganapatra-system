<?php

namespace App\Services;

use App\Models\FinanceCategory;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceCategoryService
{
    public function __construct(
        private ActivityLogger $logger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): FinanceCategory
    {
        return DB::transaction(function () use ($data): FinanceCategory {
            $category = FinanceCategory::query()->create([
                'name' => trim((string) $data['name']),
                'type' => (string) $data['type'],
                'affects_profit' => (bool) ($data['affects_profit'] ?? true),
                'is_system' => false,
                'allow_manual' => true,
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            $this->logger->log('finance_category.created', $category, null, $this->snapshot($category));

            return $category->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(FinanceCategory $category, array $data): FinanceCategory
    {
        return DB::transaction(function () use ($category, $data): FinanceCategory {
            $locked = FinanceCategory::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();

            if ($locked->is_system) {
                throw ValidationException::withMessages([
                    'category' => 'Kategori sistem terkunci dan tidak dapat diubah.',
                ]);
            }

            $old = $this->snapshot($locked);

            $updates = [];
            if (array_key_exists('name', $data)) {
                $updates['name'] = trim((string) $data['name']);
            }
            if (array_key_exists('type', $data)) {
                $updates['type'] = (string) $data['type'];
            }
            if (array_key_exists('affects_profit', $data)) {
                $updates['affects_profit'] = (bool) $data['affects_profit'];
            }
            if (array_key_exists('is_active', $data)) {
                $updates['is_active'] = (bool) $data['is_active'];
            }

            $locked->update($updates);
            $this->logger->log('finance_category.updated', $locked, $old, $this->snapshot($locked->refresh()));

            return $locked->refresh();
        });
    }

    public function delete(FinanceCategory $category): void
    {
        DB::transaction(function () use ($category): void {
            $locked = FinanceCategory::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();

            if ($locked->is_system) {
                throw ValidationException::withMessages([
                    'category' => 'Kategori sistem terkunci dan tidak dapat dihapus.',
                ]);
            }

            if (Transaction::withTrashed()->where('finance_category_id', $locked->id)->exists()) {
                throw ValidationException::withMessages([
                    'category' => 'Kategori sudah dipakai transaksi sehingga tidak dapat dihapus. Nonaktifkan saja.',
                ]);
            }

            $snapshot = $this->snapshot($locked);
            $locked->delete();
            $this->logger->log('finance_category.deleted', $locked, $snapshot, null);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(FinanceCategory $category): array
    {
        return [
            'name' => $category->name,
            'type' => $category->type?->value,
            'affects_profit' => (bool) $category->affects_profit,
            'allow_manual' => (bool) $category->allow_manual,
            'is_active' => (bool) $category->is_active,
        ];
    }
}
