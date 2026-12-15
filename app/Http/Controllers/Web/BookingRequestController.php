<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\StoreBookingRequestRequest;
use App\Services\BookingRequestService;
use Illuminate\Http\RedirectResponse;

class BookingRequestController extends Controller
{
    public function store(StoreBookingRequestRequest $request, BookingRequestService $service): RedirectResponse
    {
        $service->create($request->validated(), $request);

        return back()->with(
            'success',
            'Ajuan sewa berhasil dikirim. Tim Ganapatra akan menghubungi Anda melalui WhatsApp atau telepon.',
        );
    }
}
