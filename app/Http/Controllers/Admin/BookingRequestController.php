<?php

namespace App\Http\Controllers\Admin;

use App\Enums\BookingRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ConvertBookingRequestRequest;
use App\Http\Requests\Admin\UpdateBookingRequestStatusRequest;
use App\Models\BookingRequest;
use App\Models\Customer;
use App\Models\Member;
use App\Models\ProductVariant;
use App\Services\AvailabilityService;
use App\Services\BookingRequestAdminService;
use App\Services\RentalService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BookingRequestController extends Controller
{
    public function __construct(
        private BookingRequestAdminService $service,
        private RentalService $rentals,
        private AvailabilityService $availability,
    ) {}

    public function index(Request $request): View
    {
        $statuses = array_column(BookingRequestStatus::cases(), 'value');
        $filters = $request->validate([
            'status' => ['nullable', Rule::in($statuses)],
            'q' => ['nullable', 'string', 'max:100'],
        ]);

        $term = trim((string) ($filters['q'] ?? ''));

        $bookingRequests = BookingRequest::query()
            ->with('product:id,name')
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($term !== '', function ($query) use ($term): void {
                $query->where(function ($inner) use ($term): void {
                    $inner->where('name', 'like', "%{$term}%")
                        ->orWhere('phone', 'like', "%{$term}%")
                        ->orWhere('email', 'like', "%{$term}%");
                });
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.booking-requests.index', [
            'bookingRequests' => $bookingRequests,
            'statuses' => BookingRequestStatus::cases(),
            'filters' => [
                'status' => $filters['status'] ?? '',
                'q' => $term,
            ],
        ]);
    }

    public function updateStatus(UpdateBookingRequestStatusRequest $request, BookingRequest $bookingRequest): RedirectResponse
    {
        $bookingRequest = $this->service->updateStatus($bookingRequest, (string) $request->validated('status'));

        return redirect()->route('admin.booking-requests.index')
            ->with('success', 'Status ajuan diperbarui menjadi '.$bookingRequest->status->label().'.');
    }

    public function convertForm(BookingRequest $bookingRequest): View|RedirectResponse
    {
        if (! in_array($bookingRequest->status, [BookingRequestStatus::Baru, BookingRequestStatus::Contacted], true) || $bookingRequest->converted_rental_id !== null) {
            return redirect()->route('admin.booking-requests.index')
                ->with('error', 'Hanya ajuan berstatus Baru atau Dihubungi yang dapat dikonversi.');
        }

        $bookingRequest->load('product:id,name');

        $eventStart = CarbonImmutable::parse($bookingRequest->start_date->format('Y-m-d'));
        $eventEnd = CarbonImmutable::parse($bookingRequest->end_date->format('Y-m-d'));
        $defaults = $this->rentals->defaultDatesForEvent($eventStart, $eventEnd);
        $existingCustomer = $this->findExistingCustomer($bookingRequest->phone);
        $variants = $this->variantOptions();

        return view('admin.rentals.convert', [
            'bookingRequest' => $bookingRequest,
            'existingCustomer' => $existingCustomer,
            'variants' => $variants,
            'members' => Member::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'position']),
            'pricingMode' => $this->rentals->pricingMode(),
            'maxDays' => $this->rentals->maxDays(),
            'leadDays' => $this->availability->leadDays(),
            'returnDays' => $this->availability->returnDays(),
            'bufferDays' => $this->availability->bufferDays(),
            'availabilityUrl' => route('admin.rentals.availability'),
            'defaultEventStart' => $eventStart->toDateString(),
            'defaultEventEnd' => $eventEnd->toDateString(),
            'defaultStartDate' => $defaults['start_date'],
            'defaultEndDate' => $defaults['end_date'],
        ]);
    }

    public function convert(ConvertBookingRequestRequest $request, BookingRequest $bookingRequest): RedirectResponse
    {
        $rental = $this->service->convert($bookingRequest, $request->validated());

        return redirect()->route('admin.rentals.show', $rental)
            ->with('success', "Ajuan berhasil dikonversi menjadi sewa draft {$rental->code}. Tentukan referrer/penyiap lalu pesan.");
    }

    private function findExistingCustomer(string $phone): ?Customer
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '62')) {
            $digits = '0'.substr($digits, 2);
        }

        if ($digits === '') {
            return null;
        }

        $tail = substr($digits, -8);

        return Customer::query()
            ->where('phone', 'like', "%{$tail}%")
            ->get(['id', 'name', 'phone', 'institution'])
            ->first(function (Customer $customer) use ($digits): bool {
                $candidate = preg_replace('/\D+/', '', $customer->phone) ?? '';

                if (str_starts_with($candidate, '62')) {
                    $candidate = '0'.substr($candidate, 2);
                }

                return $candidate === $digits;
            });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function variantOptions(): array
    {
        return ProductVariant::query()
            ->with('product:id,name,price_per_day,deposit')
            ->where('is_active', true)
            ->orderBy('product_id')
            ->orderBy('id')
            ->get()
            ->map(function (ProductVariant $variant): array {
                $label = collect([$variant->size, $variant->color])
                    ->filter(fn ($value): bool => $value !== null && $value !== '')
                    ->implode(' / ');

                return [
                    'id' => (int) $variant->id,
                    'product_id' => (int) $variant->product_id,
                    'product_name' => (string) ($variant->product?->name ?? 'Produk'),
                    'label' => $label !== '' ? $label : $variant->sku,
                    'sku' => (string) $variant->sku,
                    'size' => $variant->size,
                    'color' => $variant->color,
                    'price_per_day' => (int) ($variant->product?->price_per_day ?? 0),
                    'deposit' => (int) ($variant->product?->deposit ?? 0),
                    'stock_total' => (int) $variant->stock_total,
                    'is_active' => true,
                ];
            })
            ->values()
            ->all();
    }
}
