<?php

namespace App\Http\Requests\Admin\Finance;

use App\Enums\FinanceCategoryType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FinanceCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('transaction.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $category = $this->route('category');
        $categoryId = is_object($category) ? $category->id : $category;
        $type = (string) $this->input('type', $category?->type?->value);

        return [
            'name' => [
                'required',
                'string',
                'max:100',
                Rule::unique('finance_categories', 'name')
                    ->where(fn ($query) => $query->where('type', $type))
                    ->ignore($categoryId),
            ],
            'type' => ['required', Rule::enum(FinanceCategoryType::class)],
            'affects_profit' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama kategori',
            'type' => 'tipe kategori',
            'affects_profit' => 'memengaruhi laba',
            'is_active' => 'status aktif',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.unique' => 'Nama kategori sudah dipakai untuk tipe yang sama.',
        ];
    }
}
