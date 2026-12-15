<?php

namespace Tests\Feature;

use App\Enums\MemberRole;
use App\Enums\RentalStatus;
use App\Models\ActivityLog;
use App\Models\ProductVariant;
use App\Models\Rental;
use App\Models\RentalMember;
use App\Models\Setting;
use App\Services\AvailabilityService;
use App\Services\RentalReturnService;
use App\Services\RentalService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class RentalServiceTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    private RentalService $service;

    private AvailabilityService $availability;

    private RentalReturnService $returns;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        $this->service = app(RentalService::class);
        $this->availability = app(AvailabilityService::class);
        $this->returns = app(RentalReturnService::class);
    }

    public function test_per_package_totals_deposit_excluded_and_discount_validation(): void
    {
        Setting::set('rental.pricing_mode', 'per_package');

        $product = $this->makeProduct(['price_per_day' => 50000, 'deposit' => 100000]);
        $variant = $this->makeVariant($product, ['stock_total' => 5]);
        $customer = $this->makeCustomer();

        $rental = $this->service->create($this->payload($variant, $customer->id, [
            'event_start_date' => '2027-01-10',
            'event_end_date' => '2027-01-11',
            'start_date' => '2027-01-06',
            'end_date' => '2027-01-13',
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 2,
                'price_per_day' => 75000,
            ]],
            'discount' => 10000,
        ]));

        $item = $rental->items()->firstOrFail();

        $this->assertSame(1, $item->days);
        $this->assertSame(2 * 75000, $item->line_total);
        $this->assertSame(150000, $rental->subtotal);
        $this->assertSame(10000, $rental->discount);
        $this->assertSame(200000, $rental->deposit);
        $this->assertSame(140000, $rental->grand_total);
        $this->assertNotSame($rental->deposit + 140000, $rental->grand_total);
        $this->assertSame(RentalStatus::Draft, $rental->status);
        $this->assertMatchesRegularExpression('#^SWA/'.now()->format('Y/m').'/\d{4}$#', $rental->code);

        $this->expectException(ValidationException::class);

        $this->service->create($this->payload($variant, $customer->id, [
            'discount' => 999999999,
        ]));
    }

    public function test_per_day_pricing_uses_event_duration_not_rental_duration(): void
    {
        Setting::set('rental.pricing_mode', 'per_day');

        $product = $this->makeProduct(['deposit' => 50000]);
        $variant = $this->makeVariant($product, ['stock_total' => 5]);
        $customer = $this->makeCustomer();

        $rental = $this->service->create($this->payload($variant, $customer->id, [
            'event_start_date' => '2027-02-10',
            'event_end_date' => '2027-02-12',
            'start_date' => '2027-02-06',
            'end_date' => '2027-02-14',
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 2,
                'price_per_day' => 70000,
            ]],
        ]));

        $item = $rental->items()->firstOrFail();

        $this->assertSame(3, $item->days);
        $this->assertSame(2 * 70000 * 3, $item->line_total);
        $this->assertSame(420000, $rental->subtotal);
        $this->assertSame(420000, $rental->grand_total);
        $this->assertSame(100000, $rental->deposit);
    }

    public function test_date_order_and_max_rental_days_are_validated(): void
    {
        Setting::set('rental.max_days', 5);

        $variant = $this->makeVariant($this->makeProduct(), ['stock_total' => 5]);
        $customer = $this->makeCustomer();

        $cases = [
            'start_date' => ['start_date' => '2027-01-11', 'event_start_date' => '2027-01-10'],
            'event_end_date' => ['event_start_date' => '2027-01-12', 'event_end_date' => '2027-01-11'],
            'end_date' => ['event_end_date' => '2027-01-12', 'end_date' => '2027-01-11'],
        ];

        foreach ($cases as $key => $override) {
            try {
                $this->service->create($this->payload($variant, $customer->id, $override));
                $this->fail("Validasi {$key} seharusnya gagal.");
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($key, $exception->errors());
            }
        }

        // Masa sewa default lead 4 + acara 1 + return 2 = 7 hari > max 5.
        try {
            $this->service->create($this->payload($variant, $customer->id));
            $this->fail('Masa sewa melebihi max_days seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('end_date', $exception->errors());
        }

        Setting::set('rental.max_days', 14);

        $rental = $this->service->create($this->payload($variant, $customer->id));
        $this->assertSame('2027-01-06', $rental->start_date->toDateString());
        $this->assertSame('2027-01-12', $rental->end_date->toDateString());
    }

    public function test_full_status_flow_and_all_illegal_transitions_are_rejected(): void
    {
        $this->actingAs($this->makeUserWithRole('staf_gudang'));

        $product = $this->makeProduct(['late_fee_per_day' => 10000]);
        $variant = $this->makeVariant($product, ['stock_total' => 3]);
        $customer = $this->makeCustomer();

        $today = CarbonImmutable::today();
        $rental = $this->service->create($this->payload($variant, $customer->id, [
            'event_start_date' => $today->subDays(3)->toDateString(),
            'event_end_date' => $today->subDays(3)->toDateString(),
            'start_date' => $today->subDays(7)->toDateString(),
            'end_date' => $today->subDays(2)->toDateString(),
        ]));

        // Ilegal: pick_up dari draft, complete dari draft, selesai/cancel yang tidak sah.
        foreach ([
            fn () => $this->service->pickUp($rental),
            fn () => $this->service->complete($rental),
        ] as $illegal) {
            try {
                $illegal();
                $this->fail('Transisi ilegal seharusnya ditolak.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('status', $exception->errors());
            }
        }

        $rental = $this->service->book($rental);
        $this->assertSame(RentalStatus::Booked, $rental->status);

        try {
            $this->service->book($rental);
            $this->fail('Book dua kali seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        try {
            $this->returns->returnRental($rental, ['returned_at' => now()->format('Y-m-d H:i:s')]);
            $this->fail('Pengembalian dari status booked seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        try {
            $this->service->complete($rental);
            $this->fail('Complete sebelum returned seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $rental = $this->service->pickUp($rental);
        $this->assertSame(RentalStatus::PickedUp, $rental->status);
        $this->assertNotNull($rental->picked_up_at);
        $this->assertNotNull($rental->picked_up_by);

        try {
            $this->service->cancel($rental, 'Tidak jadi');
            $this->fail('Cancel setelah picked_up seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $rental = $this->returns->returnRental($rental, ['returned_at' => now()->format('Y-m-d H:i:s')]);
        $this->assertSame(RentalStatus::Returned, $rental->status);

        $rental = $this->service->complete($rental);
        $this->assertSame(RentalStatus::Completed, $rental->status);

        foreach ([
            fn () => $this->service->pickUp($rental),
            fn () => $this->service->complete($rental),
            fn () => $this->service->cancel($rental, 'x'),
            fn () => $this->service->book($rental),
            fn () => $this->returns->returnRental($rental, ['returned_at' => now()->format('Y-m-d H:i:s')]),
        ] as $illegal) {
            try {
                $illegal();
                $this->fail('Transisi setelah completed seharusnya ditolak.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('status', $exception->errors());
            }
        }

        $this->assertGreaterThanOrEqual(4, ActivityLog::query()->where('subject_type', Rental::class)->where('subject_id', $rental->id)->count());
    }

    public function test_oversell_edit_self_exclusion_cancel_and_lock_for_update(): void
    {
        $product = $this->makeProduct();
        $variant = $this->makeVariant($product, ['stock_total' => 1]);
        $customer = $this->makeCustomer();

        $payload = $this->payload($variant, $customer->id);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $rental1 = $this->service->create($payload);
        $rental1 = $this->service->book($rental1);

        $queries = collect(DB::getQueryLog())->pluck('query');
        $this->assertTrue($queries->contains(fn (string $sql): bool => stripos($sql, 'for update') !== false), 'Query lockForUpdate tidak terpanggil saat book.');

        // Edit sewa booked: mengecualikan dirinya sendiri.
        $updated = $this->service->update($rental1, $payload);
        $this->assertSame(50000, $updated->subtotal);

        // Sewa kedua pada tanggal yang sama ditolak.
        $rental2 = $this->service->create($payload);

        try {
            $this->service->book($rental2);
            $this->fail('Oversell seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $message = $exception->errors()['items'][0] ?? '';
            $this->assertStringContainsString($variant->sku, $message);
            $this->assertStringContainsString('sisa minimum 0', $message);
        }

        // Pindahkan sewa kedua ke tanggal lain lalu pesan berhasil.
        $payload2 = $this->payload($variant, $customer->id, [
            'event_start_date' => '2027-03-10',
            'event_end_date' => '2027-03-10',
            'start_date' => '2027-03-06',
            'end_date' => '2027-03-12',
        ]);
        $rental2 = $this->service->update($rental2, $payload2);
        $rental2 = $this->service->book($rental2);
        $this->assertSame(RentalStatus::Booked, $rental2->status);

        // Cancel membebaskan stok.
        try {
            $this->service->cancel($rental1, '');
            $this->fail('Cancel tanpa alasan seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('cancel_reason', $exception->errors());
        }

        $rental1 = $this->service->cancel($rental1, 'Pelanggan membatalkan');
        $this->assertSame(RentalStatus::Cancelled, $rental1->status);
        $this->assertNotEmpty($rental1->cancel_reason);

        $this->availability->assertAvailable([$variant->id => 1], $rental1->start_date, $rental1->end_date);
    }

    public function test_picked_up_overdue_locks_stock_and_returned_frees_it(): void
    {
        Setting::set('rental.buffer_days', 0);

        $product = $this->makeProduct(['late_fee_per_day' => 10000]);
        $variant = $this->makeVariant($product, ['stock_total' => 1]);
        $customer = $this->makeCustomer();
        $today = CarbonImmutable::today();

        $rental = $this->service->create($this->payload($variant, $customer->id, [
            'event_start_date' => $today->subDays(3)->toDateString(),
            'event_end_date' => $today->subDays(3)->toDateString(),
            'start_date' => $today->subDays(7)->toDateString(),
            'end_date' => $today->subDays(2)->toDateString(),
        ]));

        $rental = $this->service->book($rental);
        $rental = $this->service->pickUp($rental);

        try {
            $this->availability->assertAvailable([$variant->id => 1], $today, $today);
            $this->fail('Sewa picked_up yang telat seharusnya tetap mengunci stok.');
        } catch (ValidationException) {
            $this->assertSame(0, $this->availability->getRentalPeriodAvailability([$variant->id], $today, $today)[$variant->id]);
        }

        $rental = $this->returns->returnRental($rental, ['returned_at' => $today->toDateString().' 10:00:00']);
        $this->assertSame(RentalStatus::Returned, $rental->status);

        // returned membebaskan stok.
        $this->availability->assertAvailable([$variant->id => 1], $today, $today);
    }

    public function test_draft_delete_is_hard_delete_and_non_draft_delete_is_rejected(): void
    {
        $variant = $this->makeVariant($this->makeProduct(), ['stock_total' => 2]);
        $customer = $this->makeCustomer();

        $rental = $this->service->create($this->payload($variant, $customer->id));
        $this->service->deleteDraft($rental);

        $this->assertDatabaseMissing('rentals', ['id' => $rental->id]);
        $this->assertDatabaseMissing('rental_items', ['rental_id' => $rental->id]);

        $booked = $this->service->create($this->payload($variant, $customer->id));
        $booked = $this->service->book($booked);

        try {
            $this->service->deleteDraft($booked);
            $this->fail('Hapus sewa booked seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }
    }

    public function test_referrer_and_preparers_are_stored_changed_and_logged(): void
    {
        $admin = $this->makeUserWithRole('admin_operasional');
        $this->actingAs($admin);

        $referrer = $this->makeMember('Andi');
        $budi = $this->makeMember('Budi');
        $citra = $this->makeMember('Citra');

        $variant = $this->makeVariant($this->makeProduct(), ['stock_total' => 5]);
        $customer = $this->makeCustomer();

        $rental = $this->service->create($this->payload($variant, $customer->id, [
            'referrer_id' => $referrer->id,
            'preparers' => [
                ['member_id' => $budi->id, 'weight' => 2],
                ['member_id' => $citra->id, 'weight' => 1],
            ],
        ]));

        $rows = RentalMember::query()->where('rental_id', $rental->id)->get();
        $this->assertCount(3, $rows);
        $this->assertDatabaseHas('rental_members', ['rental_id' => $rental->id, 'member_id' => $referrer->id, 'role' => MemberRole::Referrer->value, 'weight' => 1]);
        $this->assertDatabaseHas('rental_members', ['rental_id' => $rental->id, 'member_id' => $budi->id, 'role' => MemberRole::Preparer->value, 'weight' => 2]);
        $this->assertDatabaseHas('rental_members', ['rental_id' => $rental->id, 'member_id' => $citra->id, 'role' => MemberRole::Preparer->value, 'weight' => 1]);

        $rental = $this->service->book($rental);
        $rental = $this->service->updateMembers($rental, $budi->id, [
            ['member_id' => $referrer->id, 'weight' => 3],
        ]);

        $this->assertDatabaseHas('rental_members', ['rental_id' => $rental->id, 'member_id' => $budi->id, 'role' => MemberRole::Referrer->value]);
        $this->assertDatabaseHas('rental_members', ['rental_id' => $rental->id, 'member_id' => $referrer->id, 'role' => MemberRole::Preparer->value, 'weight' => 3]);
        $this->assertDatabaseMissing('rental_members', ['rental_id' => $rental->id, 'member_id' => $citra->id]);

        $log = ActivityLog::query()->where('action', 'rental.members_updated')->latest('id')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertArrayHasKey('members', $log->old_values);
        $this->assertArrayHasKey('members', $log->new_values);

        // Merangkap referrer & penyiap diperbolehkan; weight 0 ditolak.
        $combined = $this->service->create($this->payload($variant, $customer->id, [
            'referrer_id' => $referrer->id,
            'preparers' => [['member_id' => $referrer->id, 'weight' => 1]],
        ]));
        $this->assertSame(2, RentalMember::query()->where('rental_id', $combined->id)->count());

        try {
            $this->service->create($this->payload($variant, $customer->id, [
                'preparers' => [['member_id' => $budi->id, 'weight' => 0]],
            ]));
            $this->fail('Weight penyiap 0 seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('preparers', $exception->errors());
        }
    }

    public function test_forget_product_invalidates_calendar_cache_after_booking(): void
    {
        Setting::set('rental.default_lead_days', 4);
        Setting::set('rental.default_return_days', 2);
        Setting::set('rental.buffer_days', 0);

        $variant = $this->makeVariant($this->makeProduct(), ['stock_total' => 1]);
        $customer = $this->makeCustomer();

        $before = collect($this->availability->monthlyAvailability($variant->product, '2027-07')['days'])->keyBy('date');
        $this->assertSame('available', $before['2027-07-15']['status']);
        $versionBefore = $this->availability->version($variant->product_id);

        $rental = $this->service->create($this->payload($variant, $customer->id, [
            'event_start_date' => '2027-07-15',
            'event_end_date' => '2027-07-15',
            'start_date' => '2027-07-11',
            'end_date' => '2027-07-17',
        ]));
        $this->assertGreaterThan($versionBefore, $this->availability->version($variant->product_id));

        $rental = $this->service->book($rental);
        $versionAfterBook = $this->availability->version($variant->product_id);

        $after = collect($this->availability->monthlyAvailability($variant->product, '2027-07')['days'])->keyBy('date');
        $this->assertSame('full', $after['2027-07-15']['status']);
        $this->assertSame(0, $after['2027-07-15']['remaining']);

        $this->service->cancel($rental, 'Uji pembatalan');
        $this->assertGreaterThan($versionAfterBook, $this->availability->version($variant->product_id));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(ProductVariant $variant, int $customerId, array $overrides = []): array
    {
        $eventStart = $overrides['event_start_date'] ?? '2027-01-10';
        $eventEnd = $overrides['event_end_date'] ?? '2027-01-10';
        $defaults = $this->service->defaultDatesForEvent(
            CarbonImmutable::parse($eventStart),
            CarbonImmutable::parse($eventEnd),
        );

        return array_replace([
            'customer_id' => $customerId,
            'event_start_date' => $eventStart,
            'event_end_date' => $eventEnd,
            'start_date' => $defaults['start_date'],
            'end_date' => $defaults['end_date'],
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 1,
                'price_per_day' => 50000,
            ]],
            'discount' => 0,
        ], $overrides);
    }
}
