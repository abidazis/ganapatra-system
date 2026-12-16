<?php

namespace App\Http\Controllers\Admin;

use App\Enums\InvoiceStatus;
use App\Enums\MemberRole;
use App\Enums\RentalStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CancelRentalRequest;
use App\Http\Requests\Admin\StoreRentalRequest;
use App\Http\Requests\Admin\UpdateRentalMembersRequest;
use App\Http\Requests\Admin\UpdateRentalRequest;
use App\Models\ActivityLog;
use App\Models\CashAccount;
use App\Models\Customer;
use App\Models\Member;
use App\Models\ProductVariant;
use App\Models\Rental;
use App\Models\Setting;
use App\Services\AvailabilityService;
use App\Services\DepositService;
use App\Services\RentalService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RentalController extends Controller
{
    public function __construct(
        private RentalService $service,
        private AvailabilityService $availability,
        private DepositService $deposits,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Rental::class);

        $statuses = array_column(RentalStatus::cases(), 'value');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in($statuses)],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $term = trim((string) ($filters['q'] ?? ''));

        $rentals = Rental::query()
            ->with(['customer:id,name,institution,phone'])
            ->withCount('items')
            ->withSum('items as qty_total', 'qty')
            ->when($term !== '', fn ($query) => $query->where('code', 'like', "%{$term}%"))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['customer_id'] ?? null, fn ($query, $customerId) => $query->where('customer_id', $customerId))
            ->when($filters['date_from'] ?? null, fn ($query, string $date) => $query->where('end_date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($query, string $date) => $query->where('start_date', '<=', $date))
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.rentals.index', [
            'rentals' => $rentals,
            'statuses' => RentalStatus::cases(),
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'q' => $term,
                'status' => $filters['status'] ?? '',
                'customer_id' => $filters['customer_id'] ?? '',
                'date_from' => $filters['date_from'] ?? '',
                'date_to' => $filters['date_to'] ?? '',
            ],
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Rental::class);

        return view('admin.rentals.form', array_merge($this->formData(), [
            'rental' => new Rental([
                'event_start_date' => null,
                'event_end_date' => null,
                'start_date' => null,
                'end_date' => null,
                'discount' => 0,
                'deposit' => 0,
            ]),
            'mode' => 'create',
            'formAction' => route('admin.rentals.store'),
            'method' => 'POST',
        ]));
    }

    public function store(StoreRentalRequest $request): RedirectResponse
    {
        Gate::authorize('create', Rental::class);

        $rental = $this->service->create($request->validated());

        return redirect()->route('admin.rentals.show', $rental)
            ->with('success', "Sewa {$rental->code} berhasil dibuat sebagai draft.");
    }

    public function availability(Request $request): JsonResponse
    {
        Gate::authorize('create', Rental::class);

        $validated = $request->validate([
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'variant_ids' => ['required', 'array', 'min:1'],
            'variant_ids.*' => ['integer', 'exists:product_variants,id'],
            'ignore_rental_id' => ['nullable', 'integer', 'exists:rentals,id'],
        ]);

        $variantIds = array_values(array_unique(array_map('intval', $validated['variant_ids'])));
        $start = CarbonImmutable::parse($validated['start_date']);
        $end = CarbonImmutable::parse($validated['end_date']);
        $ignoreRentalId = isset($validated['ignore_rental_id']) ? (int) $validated['ignore_rental_id'] : null;

        $remaining = $this->availability->getRentalPeriodAvailability($variantIds, $start, $end, $ignoreRentalId);
        $variants = ProductVariant::query()->whereIn('id', $variantIds)->orderBy('id')->get(['id']);

        return response()->json([
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'variants' => $variants->map(fn (ProductVariant $variant): array => [
                'id' => (int) $variant->id,
                'available' => (int) ($remaining[$variant->id] ?? 0),
            ])->values()->all(),
        ]);
    }

    public function show(Rental $rental): View
    {
        Gate::authorize('view', $rental);

        $rental->load([
            'customer',
            'items.variant.product',
            'members.member',
            'creator:id,name',
            'pickedUpBy:id,name',
            'latestReturn.receiver:id,name',
            'bookingRequest:id,name,phone,email,status',
            'invoice',
            'invoice.payments.receipt',
            'invoice.payments.cashAccount:id,name',
            'invoice.payments.creator:id,name',
            'invoice.payments.voidedBy:id,name',
            'depositMovements.cashAccount:id,name',
            'depositMovements.creator:id,name',
            'depositMovements.voidedBy:id,name',
            'refunds.cashAccount:id,name',
            'refunds.creator:id,name',
        ]);

        $user = request()->user();
        $heldDeposit = $this->deposits->heldBalance($rental);
        $activePaid = ($rental->invoice && $rental->invoice->status !== InvoiceStatus::Void)
            ? (int) $rental->invoice->paid
            : 0;

        $logs = ActivityLog::query()
            ->where('subject_type', Rental::class)
            ->where('subject_id', $rental->id)
            ->with('user:id,name')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $referrer = $rental->members->first(fn ($row): bool => $row->role === MemberRole::Referrer);
        $preparers = $rental->members->filter(fn ($row): bool => $row->role === MemberRole::Preparer)->values();

        return view('admin.rentals.show', [
            'rental' => $rental,
            'referrer' => $referrer,
            'preparers' => $preparers,
            'timeline' => $this->timeline($logs),
            'pricingMode' => in_array($rental->pricing_mode, ['per_package', 'per_day'], true)
                ? $rental->pricing_mode
                : $this->service->pricingMode(),
            'members' => Member::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'position']),
            'canBook' => Gate::allows('book', $rental),
            'canPickUp' => Gate::allows('pickUp', $rental),
            'canComplete' => Gate::allows('complete', $rental),
            'canCancel' => Gate::allows('cancel', $rental),
            'activePaid' => $activePaid,
            'canCancelWithPayment' => $user?->can('payment.manage') ?? false,
            'canReturn' => Gate::allows('processReturn', $rental),
            'canUpdate' => Gate::allows('update', $rental),
            'canUpdateMembers' => Gate::allows('updateMembers', $rental),
            'canDelete' => Gate::allows('delete', $rental),
            'invoice' => $rental->invoice,
            'heldDeposit' => $heldDeposit,
            'cashAccounts' => CashAccount::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'type']),
            'dpMinPercent' => max(0, (int) Setting::get('rental.dp_min_percent', 30)),
            'dpShortfallWarning' => $this->dpShortfallWarning($rental),
            'depositPendingWarning' => $rental->status === RentalStatus::Completed && $heldDeposit > 0,
            'canManagePayments' => $user?->can('payment.manage') ?? false,
            'canViewInvoice' => $user?->can('invoice.view') ?? false,
            'canViewProof' => ($user?->can('payment.manage') ?? false) || ($user?->can('transaction.view') ?? false),
        ]);
    }

    public function edit(Rental $rental): View|RedirectResponse
    {
        Gate::authorize('update', $rental);

        if (! in_array($rental->status, [RentalStatus::Draft, RentalStatus::Booked], true)) {
            return redirect()->route('admin.rentals.show', $rental)
                ->with('error', 'Item, tanggal, diskon, dan deposit hanya dapat diubah saat sewa berstatus draft atau dipesan.');
        }

        $rental->load(['items.variant.product', 'members.member']);

        return view('admin.rentals.form', array_merge($this->formData($rental), [
            'rental' => $rental,
            'mode' => 'edit',
            'formAction' => route('admin.rentals.update', $rental),
            'method' => 'PUT',
        ]));
    }

    public function update(UpdateRentalRequest $request, Rental $rental): RedirectResponse
    {
        Gate::authorize('update', $rental);

        $rental = $this->service->update($rental, $request->validated());

        return redirect()->route('admin.rentals.show', $rental)
            ->with('success', 'Data sewa berhasil diperbarui.');
    }

    public function updateMembers(UpdateRentalMembersRequest $request, Rental $rental): RedirectResponse
    {
        Gate::authorize('updateMembers', $rental);

        $data = $request->validated();
        $referrerId = isset($data['referrer_id']) && $data['referrer_id'] !== null ? (int) $data['referrer_id'] : null;

        $this->service->updateMembers($rental, $referrerId, $data['preparers'] ?? []);

        return redirect()->route('admin.rentals.show', $rental)
            ->with('success', 'Referrer dan penyiap berhasil diperbarui.');
    }

    public function destroy(Rental $rental): RedirectResponse
    {
        Gate::authorize('delete', $rental);

        $this->service->deleteDraft($rental);

        return redirect()->route('admin.rentals.index')
            ->with('success', 'Sewa draft berhasil dihapus.');
    }

    public function book(Rental $rental): RedirectResponse
    {
        Gate::authorize('book', $rental);

        $rental = $this->service->book($rental);

        return redirect()->route('admin.rentals.show', $rental)
            ->with('success', "Sewa {$rental->code} berhasil dipesan dan stok terkunci.");
    }

    public function pickUp(Rental $rental): RedirectResponse
    {
        Gate::authorize('pickUp', $rental);

        $rental = $this->service->pickUp($rental);
        $rental->load('invoice');

        $response = redirect()->route('admin.rentals.show', $rental)
            ->with('success', 'Barang ditandai sudah dikirim/diserahkan.');

        if ($warning = $this->dpShortfallWarning($rental)) {
            $response->with('warning', $warning);
        }

        return $response;
    }

    public function complete(Rental $rental): RedirectResponse
    {
        Gate::authorize('complete', $rental);

        $rental = $this->service->complete($rental);

        $response = redirect()->route('admin.rentals.show', $rental)
            ->with('success', 'Sewa selesai (maintenance beres).');

        $held = $this->deposits->heldBalance($rental);

        if ($held > 0) {
            $response->with('warning', 'Deposit belum dikembalikan. Saldo deposit yang masih ditahan: '.rupiah($held).'.');
        }

        return $response;
    }

    public function cancel(CancelRentalRequest $request, Rental $rental): RedirectResponse
    {
        Gate::authorize('cancel', $rental);

        $rental = $this->service->cancelWithRefund($rental, $request->validated());

        $message = $rental->refunded_amount > 0
            ? 'Sewa dibatalkan, stok dibebaskan, dan pengembalian dana '.rupiah($rental->refunded_amount).' dicatat.'
            : 'Sewa berhasil dibatalkan dan stok dibebaskan.';

        return redirect()->route('admin.rentals.show', $rental)->with('success', $message);
    }

    /**
     * Peringatan non-blokir bila pembayaran belum mencapai DP minimum.
     */
    private function dpShortfallWarning(Rental $rental): ?string
    {
        $invoice = $rental->invoice;

        if (! $invoice || $invoice->status === InvoiceStatus::Void) {
            return null;
        }

        $total = (int) $invoice->total;

        if ($total <= 0) {
            return null;
        }

        $pct = max(0, (int) Setting::get('rental.dp_min_percent', 30));
        $minimum = (int) ceil($total * $pct / 100);
        $paid = (int) $invoice->paid;

        if ($paid >= $minimum) {
            return null;
        }

        $paidPct = (int) floor($paid / $total * 100);

        return 'Pembayaran baru '.$paidPct.'% dari total ('.rupiah($paid).'), di bawah DP minimum '.$pct.'% ('.rupiah($minimum).'). Serah terima tetap dapat dilakukan.';
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?Rental $rental = null): array
    {
        $currentVariantIds = $rental
            ? $rental->items->pluck('product_variant_id')->map(fn ($id): int => (int) $id)->all()
            : [];

        $variants = ProductVariant::query()
            ->with('product')
            ->where(function ($query) use ($currentVariantIds): void {
                $query->where('is_active', true);

                if ($currentVariantIds !== []) {
                    $query->orWhereIn('id', $currentVariantIds);
                }
            })
            ->orderBy('product_id')
            ->orderBy('id')
            ->get();

        return [
            'customers' => Customer::query()->orderBy('name')->get(['id', 'name', 'institution', 'phone']),
            'members' => Member::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'position']),
            'variants' => $variants->map(function (ProductVariant $variant): array {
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
                    'is_active' => (bool) $variant->is_active,
                ];
            })->values()->all(),
            'pricingMode' => $rental
                ? (in_array($rental->pricing_mode, ['per_package', 'per_day'], true) ? $rental->pricing_mode : $this->service->pricingMode())
                : $this->service->pricingMode(),
            'maxDays' => $this->service->maxDays(),
            'leadDays' => $this->availability->leadDays(),
            'returnDays' => $this->availability->returnDays(),
            'bufferDays' => $this->availability->bufferDays(),
            'availabilityUrl' => route('admin.rentals.availability'),
        ];
    }

    /**
     * @param  Collection<int, ActivityLog>  $logs
     * @return list<array<string, mixed>>
     */
    private function timeline($logs): array
    {
        return $logs->map(function (ActivityLog $log): array {
            $old = $log->old_values ?? [];
            $new = $log->new_values ?? [];
            $oldStatus = isset($old['status']) ? RentalStatus::tryFrom((string) $old['status']) : null;
            $newStatus = isset($new['status']) ? RentalStatus::tryFrom((string) $new['status']) : null;

            $description = match ($log->action) {
                'rental.created' => 'Sewa dibuat sebagai draft.',
                'rental.updated' => 'Item, tanggal, atau komponen biaya sewa diperbarui.',
                'rental.members_updated' => 'Referrer/penyiap diperbarui.',
                'rental.status_changed' => 'Status: '.($oldStatus?->label() ?? '-').' → '.($newStatus?->label() ?? '-').'.',
                'rental.cancelled' => 'Sewa dibatalkan. Alasan: '.($new['cancel_reason'] ?? '-'),
                'rental.returned' => 'Barang dikembalikan. Telat '.((int) ($new['late_days'] ?? 0)).' hari, denda '.rupiah((int) ($new['penalty_amount'] ?? 0)).'.',
                'rental.deleted' => 'Sewa draft dihapus.',
                default => $log->action,
            };

            return [
                'action' => $log->action,
                'description' => $description,
                'user' => $log->user?->name ?? 'Sistem',
                'created_at' => $log->created_at,
            ];
        })->values()->all();
    }
}
