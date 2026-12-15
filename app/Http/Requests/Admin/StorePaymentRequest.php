<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePaymentRequest extends FormRequest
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
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'method' => ['required', Rule::in(['cash', 'transfer', 'qris', 'other'])],
            'paid_at' => ['required', 'date', 'before_or_equal:now'],
            'cash_account_id' => [
                'required',
                'integer',
                Rule::exists('cash_accounts', 'id')->where('is_active', true),
            ],
            'note' => ['nullable', 'string', 'max:1000'],
            'client_token' => ['nullable', 'string', 'max:64'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.required' => 'Nominal pembayaran wajib diisi.',
            'amount.integer' => 'Nominal pembayaran harus berupa angka bulat Rupiah.',
            'amount.min' => 'Nominal pembayaran minimal Rp 1.',
            'method.required' => 'Metode pembayaran wajib dipilih.',
            'method.in' => 'Metode pembayaran tidak valid.',
            'paid_at.required' => 'Tanggal pembayaran wajib diisi.',
            'paid_at.date' => 'Tanggal pembayaran tidak valid.',
            'paid_at.before_or_equal' => 'Tanggal pembayaran tidak boleh di masa depan.',
            'cash_account_id.required' => 'Akun kas wajib dipilih.',
            'cash_account_id.exists' => 'Akun kas tidak ditemukan atau tidak aktif.',
            'proof.file' => 'Berkas bukti tidak valid.',
            'proof.mimes' => 'Berkas bukti harus berupa JPG, PNG, atau PDF.',
            'proof.max' => 'Ukuran berkas bukti maksimal 2 MB.',
        ];
    }
}
