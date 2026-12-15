<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ConvertBookingRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],

            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => ['required', 'integer', 'exists:product_variants,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:10000'],
            'items.*.price_per_day' => ['nullable', 'integer', 'min:0', 'max:999999999999'],

            'discount' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'deposit' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'notes' => ['nullable', 'string', 'max:2000'],

            'referrer_id' => ['nullable', 'integer', 'exists:members,id'],
            'preparers' => ['nullable', 'array'],
            'preparers.*.member_id' => ['required', 'integer', 'exists:members,id'],
            'preparers.*.weight' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Tambahkan minimal satu item sewa.',
            'items.min' => 'Tambahkan minimal satu item sewa.',
            'items.*.product_variant_id.required' => 'Varian produk wajib dipilih.',
            'items.*.qty.min' => 'Jumlah setiap item minimal 1.',
        ];
    }
}
