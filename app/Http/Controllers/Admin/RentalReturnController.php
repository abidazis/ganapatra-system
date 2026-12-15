<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReturnRentalRequest;
use App\Models\Rental;
use App\Services\RentalReturnService;
use App\Services\RentalService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class RentalReturnController extends Controller
{
    public function __construct(
        private RentalReturnService $returns,
        private RentalService $rentals,
    ) {}

    public function create(Rental $rental): View
    {
        Gate::authorize('processReturn', $rental);

        $rental->load(['customer', 'items.variant.product']);

        try {
            $returnedAt = old('returned_at') ? CarbonImmutable::parse((string) old('returned_at')) : CarbonImmutable::now();
        } catch (\Throwable) {
            $returnedAt = CarbonImmutable::now();
        }

        $calculated = $this->rentals->calculateLateFee($rental, $returnedAt);

        return view('admin.rentals.return', [
            'rental' => $rental,
            'suggestedReturnedAt' => $returnedAt->format('Y-m-d\TH:i'),
            'calculated' => $calculated,
            'returnedAt' => $returnedAt,
            'items' => $rental->items->map(fn ($item): array => [
                'product_name' => $item->variant?->product?->name ?? '-',
                'variant' => collect([$item->variant?->size, $item->variant?->color])->filter()->implode(' / ') ?: ($item->variant?->sku ?? '-'),
                'qty' => (int) $item->qty,
                'late_fee_per_day' => (int) ($item->variant?->product?->late_fee_per_day ?? 0),
            ])->values()->all(),
        ]);
    }

    public function store(ReturnRentalRequest $request, Rental $rental): RedirectResponse
    {
        Gate::authorize('processReturn', $rental);

        $rental = $this->returns->returnRental($rental, $request->validated());

        return redirect()->route('admin.rentals.show', $rental)
            ->with('success', 'Pengembalian berhasil dicatat dan stok dibebaskan.');
    }
}
