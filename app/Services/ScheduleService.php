<?php

namespace App\Services;

use App\Enums\MemberRole;
use App\Enums\RentalStatus;
use App\Models\Rental;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class ScheduleService
{
    /**
     * Kolom rentals yang aman untuk jadwal (tanpa data pelanggan dan nominal).
     *
     * @return list<string>
     */
    private function safeColumns(): array
    {
        return [
            'rentals.id',
            'rentals.code',
            'rentals.start_date',
            'rentals.end_date',
            'rentals.event_start_date',
            'rentals.event_end_date',
            'rentals.status',
        ];
    }

    /**
     * @return array{month: string, rentals: list<array<string, mixed>>, tasks: list<array<string, mixed>>}
     */
    public function monthlySchedule(string $month, ?string $status = null, ?int $categoryId = null): array
    {
        $monthStart = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfDay();
        $monthEnd = $monthStart->endOfMonth()->startOfDay();

        $rentals = $this->baseQuery()
            ->where('rentals.start_date', '<=', $monthEnd->toDateString())
            ->where('rentals.end_date', '>=', $monthStart->toDateString())
            ->when($status, fn (Builder $query, string $value) => $query->where('rentals.status', $value))
            ->when($categoryId, function (Builder $query, int $value): void {
                $query->whereHas('items.variant.product', fn (Builder $productQuery) => $productQuery->where('category_id', $value));
            })
            ->orderBy('rentals.start_date')
            ->orderBy('rentals.id')
            ->get();

        return [
            'month' => $month,
            'rentals' => $rentals->map(fn (Rental $rental): array => $this->toDto($rental))->all(),
            'tasks' => $this->tasksForThisWeek(),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function tasksForThisWeek(): array
    {
        $today = CarbonImmutable::today();
        $limit = $today->addDays(7);

        $sendTasks = $this->baseQuery()
            ->where('rentals.status', RentalStatus::Booked->value)
            ->whereBetween('rentals.start_date', [$today->toDateString(), $limit->toDateString()])
            ->orderBy('rentals.start_date')
            ->get();

        $returnTasks = $this->baseQuery()
            ->where('rentals.status', RentalStatus::PickedUp->value)
            ->where('rentals.end_date', '<=', $limit->toDateString())
            ->orderBy('rentals.end_date')
            ->get();

        $tasks = [];

        foreach ($sendTasks as $rental) {
            $dto = $this->toDto($rental);
            $tasks[] = [
                'type' => 'kirim',
                'type_label' => 'Kirim',
                'id' => $dto['id'],
                'code' => $dto['code'],
                'date' => $dto['start_date'],
                'status' => $dto['status'],
                'status_label' => $dto['status_label'],
                'items' => $dto['items'],
                'preparers' => $dto['preparers'],
                'overdue_days' => 0,
                'overdue' => false,
            ];
        }

        foreach ($returnTasks as $rental) {
            $dto = $this->toDto($rental);
            $endDate = CarbonImmutable::parse($dto['end_date']);
            $overdueDays = $endDate->lt($today) ? (int) $endDate->diffInDays($today) : 0;
            $tasks[] = [
                'type' => 'kembali',
                'type_label' => 'Kembali',
                'id' => $dto['id'],
                'code' => $dto['code'],
                'date' => $dto['end_date'],
                'status' => $dto['status'],
                'status_label' => $dto['status_label'],
                'items' => $dto['items'],
                'preparers' => $dto['preparers'],
                'overdue_days' => $overdueDays,
                'overdue' => $overdueDays > 0,
            ];
        }

        usort($tasks, fn (array $a, array $b): int => strcmp($a['date'], $b['date']));

        return $tasks;
    }

    public function findSafeRental(int $rentalId): ?array
    {
        $rental = $this->baseQuery()->whereKey($rentalId)->first();

        return $rental ? $this->toDto($rental) : null;
    }

    private function baseQuery(): Builder
    {
        return Rental::query()
            ->select($this->safeColumns())
            ->with([
                'items' => fn ($query) => $query->select([
                    'rental_items.id',
                    'rental_items.rental_id',
                    'rental_items.product_variant_id',
                    'rental_items.qty',
                ]),
                'items.variant' => fn ($query) => $query->select([
                    'product_variants.id',
                    'product_variants.product_id',
                    'product_variants.size',
                    'product_variants.color',
                    'product_variants.sku',
                ]),
                'items.variant.product' => fn ($query) => $query->select([
                    'products.id',
                    'products.name',
                ]),
                'members' => fn ($query) => $query->select([
                    'rental_members.id',
                    'rental_members.rental_id',
                    'rental_members.member_id',
                    'rental_members.role',
                    'rental_members.weight',
                ]),
                'members.member' => fn ($query) => $query->select([
                    'members.id',
                    'members.name',
                ]),
            ]);
    }

    /**
     * DTO khusus jadwal: hanya kode, produk/qty, tanggal, status, nama referrer & penyiap.
     *
     * @return array<string, mixed>
     */
    private function toDto(Rental $rental): array
    {
        $items = $rental->items
            ->map(function ($item): array {
                $variant = $item->variant;
                $variantLabel = collect([$variant?->size, $variant?->color])
                    ->filter(fn ($value): bool => $value !== null && $value !== '')
                    ->implode(' / ');

                return [
                    'product_name' => $variant?->product?->name ?? '-',
                    'variant' => $variantLabel !== '' ? $variantLabel : ($variant?->sku ?? '-'),
                    'sku' => $variant?->sku,
                    'qty' => (int) $item->qty,
                ];
            })
            ->values()
            ->all();

        $referrer = null;
        $preparers = [];

        foreach ($rental->members as $row) {
            $role = $row->role instanceof MemberRole ? $row->role : MemberRole::tryFrom((string) $row->role);
            $name = (string) ($row->member?->name ?? '');

            if ($name === '') {
                continue;
            }

            if ($role === MemberRole::Referrer) {
                $referrer = $name;
            } elseif ($role === MemberRole::Preparer) {
                $preparers[] = $name;
            }
        }

        $status = $rental->status instanceof RentalStatus
            ? $rental->status
            : RentalStatus::tryFrom((string) $rental->status);

        return [
            'id' => (int) $rental->id,
            'code' => (string) $rental->code,
            'start_date' => $rental->start_date?->toDateString(),
            'end_date' => $rental->end_date?->toDateString(),
            'event_start_date' => $rental->event_start_date?->toDateString(),
            'event_end_date' => $rental->event_end_date?->toDateString(),
            'status' => $status?->value ?? (string) $rental->status,
            'status_label' => $status?->label() ?? (string) $rental->status,
            'items' => $items,
            'referrer' => $referrer,
            'preparers' => array_values(array_unique($preparers)),
        ];
    }
}
