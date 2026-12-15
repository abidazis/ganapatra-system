<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingRequestStatus;
use App\Http\Controllers\Controller;
use App\Models\BookingRequest;
use App\Models\ProductVariant;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $user = request()->user();

        $newBookingRequests = BookingRequest::query()
            ->where('status', BookingRequestStatus::Baru->value)
            ->count();

        $lowStockCount = ProductVariant::query()
            ->where('is_active', true)
            ->where('stock_total', '<=', (int) config('ganapatra.catalog.low_stock_threshold', 2))
            ->count();

        $recentRequests = $user->can('booking_request.manage')
            ? BookingRequest::query()->with('product')->latest()->limit(5)->get()
            : collect();

        return view('admin.dashboard', [
            'user' => $user,
            'roleLabel' => $user->getRoleNames()->first() ?? 'Pengguna',
            'newBookingRequests' => $newBookingRequests,
            'lowStockCount' => $lowStockCount,
            'recentRequests' => $recentRequests,
        ]);
    }
}
