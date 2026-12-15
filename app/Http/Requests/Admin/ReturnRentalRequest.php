<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ReturnRentalRequest extends FormRequest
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
            'returned_at' => ['required', 'date'],
            'condition_notes' => ['nullable', 'string', 'max:2000'],
            'penalty_amount' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'returned_at.required' => 'Tanggal kembali wajib diisi.',
            'returned_at.date' => 'Tanggal kembali tidak valid.',
            'penalty_amount.integer' => 'Denda harus berupa angka bulat Rupiah.',
            'penalty_amount.min' => 'Denda tidak boleh negatif.',
        ];
    }
}
