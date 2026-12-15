<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingRequestStatus;
use App\Enums\RentalStatus;
use App\Http\Controllers\Controller;
use App\Models\BookingRequest;
use App\Models\ProductVariant;
use App\Models\Rental;
use Carbon\CarbonImmutable;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $user = request()->user();
        $today = CarbonImmutable::today();
        $limit = $today->addDays(7);

        $newBookingRequests = BookingRequest::query()
            ->where('status', BookingRequestStatus::Baru->value)
            ->count();

        $lowStockCount = ProductVariant::query()
            ->where('is_active', true)
            ->where('stock_total', '<=', (int) config('ganapatra.catalog.low_stock_threshold', 2))
            ->count();

        $activeRentals = Rental::query()
            ->whereIn('status', [RentalStatus::Booked->value, RentalStatus::PickedUp->value])
            ->count();

        $sendDueCount = Rental::query()
            ->where('status', RentalStatus::Booked->value)
            ->where('start_date', '<=', $limit->toDateString())
            ->count();

        $returnDueCount = Rental::query()
            ->where('status', RentalStatus::PickedUp->value)
            ->where('end_date', '<=', $limit->toDateString())
            ->count();

        $recentRequests = $user->can('booking_request.manage')
            ? BookingRequest::query()->with('product')->latest()->limit(5)->get()
            : collect();

        return view('admin.dashboard', [
            'user' => $user,
            'roleLabel' => $user->getRoleNames()->first() ?? 'Pengguna',
            'newBookingRequests' => $newBookingRequests,
            'lowStockCount' => $lowStockCount,
            'activeRentals' => $activeRentals,
            'sendDueCount' => $sendDueCount,
            'returnDueCount' => $returnDueCount,
            'recentRequests' => $recentRequests,
        ]);
    }
}
