<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class UpdateRentalMembersRequest extends FormRequest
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
            'preparers.*.member_id.required' => 'Penyiap wajib dipilih.',
            'preparers.*.weight.min' => 'Bobot penyiap minimal 1.',
        ];
    }
}
