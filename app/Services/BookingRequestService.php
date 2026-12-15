<?php

namespace App\Services;

use App\Models\BookingRequest;
use Illuminate\Http\Request;

class BookingRequestService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data, Request $request): BookingRequest
    {
        return BookingRequest::query()->create([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'email' => $data['email'] ?? null,
            'product_id' => $data['product_id'] ?? null,
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'qty_note' => $data['qty_note'] ?? null,
            'message' => $data['message'] ?? null,
            'status' => 'new',
            'ip' => substr((string) ($request->ip() ?? ''), 0, 45),
            'user_agent' => mb_substr((string) ($request->userAgent() ?? ''), 0, 500),
        ]);
    }
}
