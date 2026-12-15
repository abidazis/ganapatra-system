<?php

namespace Tests\Feature;

use App\Enums\RentalStatus;
use App\Models\ProductVariant;
use App\Models\Rental;
use App\Models\RentalReturn;
use App\Services\AvailabilityService;
use App\Services\RentalReturnService;
use App\Services\RentalService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class RentalReturnTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    private RentalService $rentals;

    private RentalReturnService $returns;

    private AvailabilityService $availability;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        $this->actingAs($this->makeUserWithRole('admin_operasional'));

        $this->rentals = app(RentalService::class);
        $this->returns = app(RentalReturnService::class);
        $this->availability = app(AvailabilityService::class);
    }

    public function test_on_time_or_early_return_has_zero_late_days_and_frees_stock(): void
    {
        $product = $this->makeProduct(['late_fee_per_day' => 10000]);
        $variant = $this->makeVariant($product, ['stock_total' => 1]);
        $rental = $this->createPickedUpRental($variant);

        $rental = $this->returns->returnRental($rental, [
            'returned_at' => now()->format('Y-m-d H:i:s'),
            'condition_notes' => 'Lengkap dan bersih.',
        ]);

        $this->assertSame(RentalStatus::Returned, $rental->status);
        $this->assertSame(0, $rental->penalty_total);
        $this->assertSame($rental->subtotal - $rental->discount, $rental->grand_total);
        $this->assertDatabaseHas('rental_returns', [
            'rental_id' => $rental->id,
            'late_days' => 0,
            'penalty_amount' => 0,
            'condition_notes' => 'Lengkap dan bersih.',
        ]);

        $return = RentalReturn::query()->where('rental_id', $rental->id)->firstOrFail();
        $this->assertSame(auth()->id(), $return->received_by);

        $this->availability->assertAvailable([$variant->id => 1], $rental->start_date, $rental->end_date);
    }

    public function test_late_return_with_multiple_items_calculates_automatic_penalty_and_updates_grand_total(): void
    {
        $productA = $this->makeProduct(['late_fee_per_day' => 10000]);
        $variantA = $this->makeVariant($productA, ['stock_total' => 3]);

        $productB = $this->makeProduct(['late_fee_per_day' => 25000]);
        $variantB = $this->makeVariant($productB, ['stock_total' => 3]);

        $rental = $this->createPickedUpRental($variantA, [
            'start_date' => CarbonImmutable::today()->subDays(7)->toDateString(),
            'event_start_date' => CarbonImmutable::today()->subDays(4)->toDateString(),
            'event_end_date' => CarbonImmutable::today()->subDays(4)->toDateString(),
            'end_date' => CarbonImmutable::today()->subDays(3)->toDateString(),
            'items' => [
                ['product_variant_id' => $variantA->id, 'qty' => 2, 'price_per_day' => 50000],
                ['product_variant_id' => $variantB->id, 'qty' => 1, 'price_per_day' => 50000],
            ],
            'discount' => 10000,
        ]);

        // end_date = hari ini - 3, kembali hari ini -> telat 3 hari.
        // 3 x (10.000 x 2 + 25.000 x 1) = 135.000.
        $rental = $this->returns->returnRental($rental, [
            'returned_at' => now()->format('Y-m-d H:i:s'),
        ]);

        $this->assertSame(3, $rental->latestReturn->late_days);
        $this->assertSame(135000, $rental->penalty_total);
        $this->assertSame(135000, $rental->latestReturn->penalty_amount);
        $this->assertSame(150000, $rental->subtotal); // 3 pcs x 50.000 per paket
        $this->assertSame(150000 - 10000 + 135000, $rental->grand_total);
        $this->assertSame(RentalStatus::Returned, $rental->status);
    }

    public function test_manual_penalty_override_is_saved_while_late_days_still_from_end_date(): void
    {
        $product = $this->makeProduct(['late_fee_per_day' => 10000]);
        $variant = $this->makeVariant($product, ['stock_total' => 2]);
        $rental = $this->createPickedUpRental($variant, [
            'end_date' => CarbonImmutable::today()->subDays(2)->toDateString(),
        ]);

        $rental = $this->returns->returnRental($rental, [
            'returned_at' => now()->format('Y-m-d H:i:s'),
            'condition_notes' => 'Ada bagian yang rusak ringan.',
            'penalty_amount' => 75000,
        ]);
        // end_date = hari ini - 2 (lihat helper createPickedUpRental di bawah).

        $this->assertSame(2, $rental->latestReturn->late_days);
        $this->assertSame(75000, $rental->penalty_total);
        $this->assertSame(75000, $rental->latestReturn->penalty_amount);
        $this->assertSame($rental->subtotal - $rental->discount + 75000, $rental->grand_total);
        $this->assertSame('Ada bagian yang rusak ringan.', $rental->latestReturn->condition_notes);
    }

    public function test_overdue_picked_up_rental_penalty_is_calculated_from_return_limit_end_date(): void
    {
        $product = $this->makeProduct(['late_fee_per_day' => 12000]);
        $variant = $this->makeVariant($product, ['stock_total' => 1]);
        $today = CarbonImmutable::today();

        $rental = $this->rentals->create([
            'customer_id' => $this->makeCustomer()->id,
            'event_start_date' => $today->subDays(3)->toDateString(),
            'event_end_date' => $today->subDays(3)->toDateString(),
            'start_date' => $today->subDays(7)->toDateString(),
            'end_date' => $today->subDays(2)->toDateString(),
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 1,
                'price_per_day' => 100000,
            ]],
            'discount' => 0,
        ]);
        $rental = $this->rentals->book($rental);
        $rental = $this->rentals->pickUp($rental);

        $rental = $this->returns->returnRental($rental, [
            'returned_at' => now()->format('Y-m-d H:i:s'),
        ]);

        $this->assertSame(2, $rental->latestReturn->late_days);
        $this->assertSame(24000, $rental->penalty_total);
        $this->assertSame(124000, $rental->grand_total);
    }

    public function test_return_requires_picked_up_status_and_cannot_be_recorded_twice(): void
    {
        $variant = $this->makeVariant($this->makeProduct(), ['stock_total' => 2]);
        $draft = $this->rentals->create([
            'customer_id' => $this->makeCustomer()->id,
            'event_start_date' => '2027-01-10',
            'event_end_date' => '2027-01-10',
            'start_date' => '2027-01-06',
            'end_date' => '2027-01-12',
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 1,
                'price_per_day' => 50000,
            ]],
        ]);

        try {
            $this->returns->returnRental($draft, ['returned_at' => now()->format('Y-m-d H:i:s')]);
            $this->fail('Pengembalian draft seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $pickedUp = $this->createPickedUpRental($variant);
        $this->returns->returnRental($pickedUp, ['returned_at' => now()->format('Y-m-d H:i:s')]);

        $this->expectException(ValidationException::class);
        $this->returns->returnRental($pickedUp, ['returned_at' => now()->format('Y-m-d H:i:s')]);
    }

    public function test_returned_at_cannot_be_in_the_future_nor_before_picked_up_date(): void
    {
        $variant = $this->makeVariant($this->makeProduct(), ['stock_total' => 2]);
        $rental = $this->createPickedUpRental($variant);

        try {
            $this->returns->returnRental($rental, [
                'returned_at' => now()->addDay()->format('Y-m-d H:i:s'),
            ]);
            $this->fail('Tanggal kembali di masa depan seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('returned_at', $exception->errors());
            $this->assertStringContainsString('masa depan', $exception->errors()['returned_at'][0]);
        }

        try {
            $this->returns->returnRental($rental, [
                'returned_at' => now()->subDay()->format('Y-m-d H:i:s'),
            ]);
            $this->fail('Tanggal kembali sebelum tanggal serah terima seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('returned_at', $exception->errors());
            $this->assertStringContainsString('serah terima', $exception->errors()['returned_at'][0]);
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createPickedUpRental(ProductVariant $variant, array $overrides = []): Rental
    {
        $today = CarbonImmutable::today();
        $payload = array_replace([
            'customer_id' => $this->makeCustomer()->id,
            'event_start_date' => $today->subDays(2)->toDateString(),
            'event_end_date' => $today->subDays(2)->toDateString(),
            'start_date' => $today->subDays(6)->toDateString(),
            'end_date' => $today->toDateString(),
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 1,
                'price_per_day' => 50000,
            ]],
            'discount' => 0,
        ], $overrides);

        $rental = $this->rentals->create($payload);
        $rental = $this->rentals->book($rental);

        return $this->rentals->pickUp($rental);
    }
}
