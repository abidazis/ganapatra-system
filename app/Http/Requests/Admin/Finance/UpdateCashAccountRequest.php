<?php

namespace App\Http\Requests\Admin\Finance;

use App\Enums\CashAccountType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCashAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('cashaccount.manage') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::enum(CashAccountType::class)],
            'account_number' => ['nullable', 'string', 'max:60'],
            'opening_balance' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nama akun',
            'type' => 'tipe akun',
            'account_number' => 'nomor rekening',
            'opening_balance' => 'saldo awal',
            'is_active' => 'status aktif',
        ];
    }
}
