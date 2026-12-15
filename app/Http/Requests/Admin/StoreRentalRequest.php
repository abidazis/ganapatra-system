<?php

namespace App\Http\Requests\Admin;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class StoreRentalRequest extends FormRequest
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
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'new_customer' => ['nullable', 'array'],
            'new_customer.name' => ['nullable', 'string', 'max:150'],
            'new_customer.institution' => ['nullable', 'string', 'max:150'],
            'new_customer.phone' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]{6,20}$/'],
            'new_customer.email' => ['nullable', 'email', 'max:100'],
            'new_customer.address' => ['nullable', 'string', 'max:1000'],
            'new_customer.id_card_no' => ['nullable', 'string', 'max:32'],
            'new_customer.notes' => ['nullable', 'string', 'max:1000'],

            'event_start_date' => ['required', 'date_format:Y-m-d'],
            'event_end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:event_start_date'],
            'start_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:event_start_date'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:event_end_date'],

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

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->filled('customer_id')) {
                if (! $this->filled('new_customer.name')) {
                    $validator->errors()->add('new_customer.name', 'Nama pelanggan baru wajib diisi bila tidak memilih pelanggan.');
                }

                if (! $this->filled('new_customer.phone')) {
                    $validator->errors()->add('new_customer.phone', 'Nomor telepon pelanggan baru wajib diisi.');
                }
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $start = CarbonImmutable::parse((string) $this->input('start_date'));
            $end = CarbonImmutable::parse((string) $this->input('end_date'));
            $maxDays = max(1, (int) Setting::get('rental.max_days', 14));

            if ((int) $start->diffInDays($end) + 1 > $maxDays) {
                $validator->errors()->add('end_date', "Masa sewa maksimal {$maxDays} hari.");
            }
        });
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'event_start_date.required' => 'Tanggal acara mulai wajib diisi.',
            'event_end_date.required' => 'Tanggal acara selesai wajib diisi.',
            'event_end_date.after_or_equal' => 'Tanggal acara selesai harus sama dengan atau setelah tanggal acara mulai.',
            'start_date.required' => 'Tanggal kirim wajib diisi.',
            'start_date.before_or_equal' => 'Tanggal kirim harus sama dengan atau sebelum tanggal acara mulai.',
            'end_date.required' => 'Batas kembali wajib diisi.',
            'end_date.after_or_equal' => 'Batas kembali harus sama dengan atau setelah tanggal acara selesai.',
            'items.required' => 'Tambahkan minimal satu item sewa.',
            'items.min' => 'Tambahkan minimal satu item sewa.',
            'items.*.product_variant_id.required' => 'Varian produk wajib dipilih.',
            'items.*.qty.min' => 'Jumlah setiap item minimal 1.',
            'discount.min' => 'Diskon tidak boleh negatif.',
        ];
    }
}
