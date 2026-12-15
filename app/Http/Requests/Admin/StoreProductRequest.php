<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $slug = trim((string) $this->input('slug'));

        $this->merge([
            'slug' => $slug === '' ? null : Str::slug($slug),
            'is_published' => $this->boolean('is_published'),
        ]);
    }

    protected function productId(): ?int
    {
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $productId = $this->productId();

        return [
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'name' => ['required', 'string', 'max:150'],
            'slug' => [
                'nullable',
                'string',
                'max:160',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                function (string $attribute, mixed $value, \Closure $fail) use ($productId): void {
                    $slug = Str::slug((string) $value);

                    if ($slug === '') {
                        $fail('Slug tidak valid.');

                        return;
                    }

                    $exists = Product::withTrashed()
                        ->where('slug', $slug)
                        ->when($productId !== null, fn ($query) => $query->whereKeyNot($productId))
                        ->exists();

                    if ($exists) {
                        $fail('Slug sudah digunakan oleh produk lain.');
                    }
                },
            ],
            'description' => ['nullable', 'string', 'max:5000'],
            'price_per_day' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'deposit' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'late_fee_per_day' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'is_published' => ['boolean'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
