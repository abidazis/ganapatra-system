<?php

namespace App\Http\Requests\Admin;

use App\Enums\BookingRequestStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBookingRequestStatusRequest extends FormRequest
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
            'status' => [
                'required',
                Rule::in([
                    BookingRequestStatus::Baru->value,
                    BookingRequestStatus::Contacted->value,
                    BookingRequestStatus::Rejected->value,
                ]),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Status ajuan wajib dipilih.',
            'status.in' => 'Status ajuan tidak valid.',
        ];
    }
}
