<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DepositMovementRequest extends FormRequest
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
            'moved_at' => ['nullable', 'date', 'before_or_equal:now'],
            'cash_account_id' => [
                'required',
                'integer',
                Rule::exists('cash_accounts', 'id')->where('is_active', true),
            ],
            'method' => ['nullable', 'string', 'max:20'],
            'note' => ['nullable', 'string', 'max:1000'],
            'proof' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.required' => 'Nominal wajib diisi.',
            'amount.integer' => 'Nominal harus berupa angka bulat Rupiah.',
            'amount.min' => 'Nominal minimal Rp 1.',
            'moved_at.date' => 'Tanggal transaksi tidak valid.',
            'moved_at.before_or_equal' => 'Tanggal transaksi tidak boleh di masa depan.',
            'cash_account_id.required' => 'Akun kas wajib dipilih.',
            'cash_account_id.exists' => 'Akun kas tidak ditemukan atau tidak aktif.',
            'proof.file' => 'Berkas bukti tidak valid.',
            'proof.mimes' => 'Berkas bukti harus berupa JPG, PNG, atau PDF.',
            'proof.max' => 'Ukuran berkas bukti maksimal 2 MB.',
        ];
    }
}
