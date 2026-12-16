<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CancelRentalRequest extends FormRequest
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
            'cancel_reason' => ['required', 'string', 'min:3', 'max:500'],
            'refund_amount' => ['nullable', 'integer', 'min:0'],
            'cash_account_id' => ['nullable', 'integer', 'exists:cash_accounts,id'],
            'method' => ['nullable', Rule::in(['cash', 'transfer', 'qris', 'other'])],
            'refunded_at' => ['nullable', 'date'],
            'proof' => ['nullable', 'file', 'max:2048'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cancel_reason.required' => 'Alasan pembatalan wajib diisi.',
            'cancel_reason.min' => 'Alasan pembatalan minimal 3 karakter.',
            'refund_amount.min' => 'Nominal pengembalian dana tidak boleh negatif.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'refund_amount' => 'nominal pengembalian dana',
            'cash_account_id' => 'akun kas',
            'method' => 'metode',
            'refunded_at' => 'tanggal pengembalian dana',
            'proof' => 'bukti',
            'note' => 'catatan',
        ];
    }
}
