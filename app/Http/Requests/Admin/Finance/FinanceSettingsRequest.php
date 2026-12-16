<?php

namespace App\Http\Requests\Admin\Finance;

use Illuminate\Foundation\Http\FormRequest;

class FinanceSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ($this->user()?->can('settings.manage') ?? false)
            && ($this->user()?->hasRole('owner') ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'locked_until' => ['nullable', 'date_format:Y-m-d'],
            'allow_negative_balance' => ['nullable', 'boolean'],
            'require_proof_expense' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'locked_until' => 'kunci periode',
            'allow_negative_balance' => 'saldo negatif',
            'require_proof_expense' => 'wajib bukti pengeluaran',
        ];
    }
}
