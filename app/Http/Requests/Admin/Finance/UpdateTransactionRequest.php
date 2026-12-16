<?php

namespace App\Http\Requests\Admin\Finance;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('transaction.manage') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'description' => trim((string) $this->input('description')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(['income', 'expense', 'transfer'])],
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'integer', 'min:1'],
            'description' => ['required', 'string', 'min:10', 'max:1000'],
            'cash_account_id' => ['required', 'integer', 'exists:cash_accounts,id'],
            'finance_category_id' => ['nullable', 'required_if:type,income,expense', 'integer', 'exists:finance_categories,id'],
            'transfer_account_id' => ['nullable', 'required_if:type,transfer', 'integer', 'exists:cash_accounts,id'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date.before_or_equal' => 'Tanggal transaksi tidak boleh di masa depan.',
            'amount.min' => 'Nominal transaksi minimal Rp 1.',
            'description.min' => 'Deskripsi transaksi minimal 10 karakter. Sertakan kode sewa/referensi bila koreksi.',
            'attachments.max' => 'Maksimal 5 lampiran per transaksi.',
            'attachments.*.max' => 'Ukuran tiap berkas maksimal 2 MB.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'type' => 'tipe transaksi',
            'date' => 'tanggal',
            'amount' => 'nominal',
            'description' => 'deskripsi',
            'cash_account_id' => 'akun kas',
            'finance_category_id' => 'kategori',
            'transfer_account_id' => 'akun tujuan',
            'attachments' => 'lampiran',
        ];
    }
}
