<?php

namespace Tests\Feature;

use App\Enums\AvailabilityStatus;
use App\Models\Setting;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class AvailabilityServiceTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    private AvailabilityService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = app(AvailabilityService::class);
    }

    public function test_per_day_minimum_allows_non_overlapping_bookings_within_range(): void
    {
        // Buffer 0 agar menguji semata-mata rumus minimum per hari (skenario buffer diuji terpisah).
        Setting::set('rental.buffer_days', 0);

        $product = $this->makeProduct();
        $variant = $this->makeVariant($product, ['stock_total' => 2]);

        $this->makeBooking($variant, 1, CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-01-02'));
        $this->makeBooking($variant, 1, CarbonImmutable::parse('2027-01-04'), CarbonImmutable::parse('2027-01-05'));

        $availability = $this->service->getVariantAvailability(
            $product,
            CarbonImmutable::parse('2027-01-01'),
            CarbonImmutable::parse('2027-01-05'),
        );

        $this->assertSame(1, $availability[$variant->id]);

        $details = $this->service->getVariantAvailabilityDetails(
            $product,
            CarbonImmutable::parse('2027-01-01'),
            CarbonImmutable::parse('2027-01-05'),
        );

        $this->assertSame(1, $details[0]['available']);
        $this->assertSame(2, $details[0]['stock_total']);

        $this->service->assertAvailable(
            [$variant->id => 1],
            CarbonImmutable::parse('2027-01-01'),
            CarbonImmutable::parse('2027-01-05'),
        );

        $this->expectException(ValidationException::class);

        $this->service->assertAvailable(
            [$variant->id => 2],
            CarbonImmutable::parse('2027-01-01'),
            CarbonImmutable::parse('2027-01-05'),
        );
    }

    public function test_buffer_days_make_two_nearby_bookings_lock_each_other(): void
    {
        Setting::set('rental.buffer_days', 1);

        $product = $this->makeProduct();
        $variant = $this->makeVariant($product, ['stock_total' => 2]);

        $this->makeBooking($variant, 1, CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-01-02'));
        $this->makeBooking($variant, 1, CarbonImmutable::parse('2027-01-04'), CarbonImmutable::parse('2027-01-05'));

        // Hari 3 berada dalam buffer kedua sewa (blok A: 31 Des-3 Jan, blok B: 3-6 Jan) -> penuh.
        $day3 = $this->service->getVariantAvailability(
            $product,
            CarbonImmutable::parse('2027-01-03'),
            CarbonImmutable::parse('2027-01-03'),
        );

        $this->assertSame(0, $day3[$variant->id]);

        try {
            $this->service->assertAvailable(
                [$variant->id => 1],
                CarbonImmutable::parse('2027-01-03'),
                CarbonImmutable::parse('2027-01-03'),
            );
            $this->fail('Seharusnya stok tidak mencukupi pada hari buffer.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('items', $exception->errors());
        }

        $calendar = $this->service->monthlyAvailability($product, '2027-01');
        $days = collect($calendar['days'])->keyBy('date');

        $this->assertSame(AvailabilityStatus::Limited->value, $days['2027-01-02']['status']);
        $this->assertSame(1, $days['2027-01-02']['remaining']);
        $this->assertSame(AvailabilityStatus::Full->value, $days['2027-01-03']['status']);
        $this->assertSame(0, $days['2027-01-03']['remaining']);
        $this->assertSame(AvailabilityStatus::Limited->value, $days['2027-01-04']['status']);
        $this->assertSame(1, $days['2027-01-04']['remaining']);
    }

    public function test_returned_draft_and_cancelled_rentals_do_not_lock_stock(): void
    {
        $product = $this->makeProduct();
        $variant = $this->makeVariant($product, ['stock_total' => 1]);

        foreach (['returned', 'draft', 'cancelled'] as $index => $status) {
            $this->makeBooking(
                $variant,
                1,
                CarbonImmutable::parse('2027-02-01')->addDays($index * 5),
                CarbonImmutable::parse('2027-02-02')->addDays($index * 5),
                $status,
            );
        }

        $availability = $this->service->getVariantAvailability(
            $product,
            CarbonImmutable::parse('2027-02-01'),
            CarbonImmutable::parse('2027-02-12'),
        );

        $this->assertSame(1, $availability[$variant->id]);

        $this->service->assertAvailable(
            [$variant->id => 1],
            CarbonImmutable::parse('2027-02-01'),
            CarbonImmutable::parse('2027-02-12'),
        );
    }

    public function test_picked_up_rental_locks_stock_and_inactive_variant_is_rejected(): void
    {
        $product = $this->makeProduct();
        $variant = $this->makeVariant($product, ['stock_total' => 1]);

        $this->makeBooking(
            $variant,
            1,
            CarbonImmutable::parse('2027-03-01'),
            CarbonImmutable::parse('2027-03-01'),
            'picked_up',
        );

        $this->expectException(ValidationException::class);

        $this->service->assertAvailable(
            [$variant->id => 1],
            CarbonImmutable::parse('2027-03-01'),
            CarbonImmutable::parse('2027-03-01'),
        );
    }

    public function test_calendar_status_available_limited_full_and_cache_version_invalidation(): void
    {
        $product = $this->makeProduct();
        $variant = $this->makeVariant($product, ['stock_total' => 2]);

        $calendar = $this->service->monthlyAvailability($product, '2027-04');
        $days = collect($calendar['days'])->keyBy('date');

        $this->assertCount(30, $calendar['days']);
        $this->assertSame(AvailabilityStatus::Available->value, $days['2027-04-01']['status']);
        $this->assertSame(2, $days['2027-04-01']['remaining']);

        $this->makeBooking($variant, 1, CarbonImmutable::parse('2027-04-10'), CarbonImmutable::parse('2027-04-10'));
        $this->makeBooking($variant, 2, CarbonImmutable::parse('2027-04-20'), CarbonImmutable::parse('2027-04-20'));

        // Cache lama masih dipakai sampai versi dinaikkan.
        $cached = $this->service->monthlyAvailability($product, '2027-04');
        $this->assertSame(AvailabilityStatus::Available->value, collect($cached['days'])->keyBy('date')['2027-04-10']['status']);

        $versionBefore = $this->service->version($product->id);
        $this->service->forgetProduct($product);
        $this->assertSame($versionBefore + 1, $this->service->version($product->id));

        $refreshed = collect($this->service->monthlyAvailability($product, '2027-04')['days'])->keyBy('date');
        $this->assertSame(AvailabilityStatus::Limited->value, $refreshed['2027-04-10']['status']);
        $this->assertSame(1, $refreshed['2027-04-10']['remaining']);
        $this->assertSame(AvailabilityStatus::Full->value, $refreshed['2027-04-20']['status']);
        $this->assertSame(0, $refreshed['2027-04-20']['remaining']);
    }

    public function test_assert_available_can_ignore_current_rental_and_rejects_inactive_variant(): void
    {
        $product = $this->makeProduct();
        $variant = $this->makeVariant($product, ['stock_total' => 1]);
        $rental = $this->makeBooking(
            $variant,
            1,
            CarbonImmutable::parse('2027-05-01'),
            CarbonImmutable::parse('2027-05-02'),
        );

        $this->service->assertAvailable(
            [$variant->id => 1],
            CarbonImmutable::parse('2027-05-01'),
            CarbonImmutable::parse('2027-05-02'),
            $rental->id,
        );

        $inactive = $this->makeVariant($product, ['stock_total' => 3, 'is_active' => false]);

        $this->expectException(ValidationException::class);

        $this->service->assertAvailable(
            [$inactive->id => 1],
            CarbonImmutable::parse('2027-05-03'),
            CarbonImmutable::parse('2027-05-04'),
        );
    }

    public function test_available_product_ids_and_peak_booked_from_today(): void
    {
        $availableProduct = $this->makeProduct();
        $availableVariant = $this->makeVariant($availableProduct, ['stock_total' => 2]);

        $fullProduct = $this->makeProduct();
        $fullVariant = $this->makeVariant($fullProduct, ['stock_total' => 1]);

        $start = CarbonImmutable::parse('2027-06-01');
        $end = CarbonImmutable::parse('2027-06-03');

        $this->makeBooking($fullVariant, 1, $start, $end);

        $ids = $this->service->availableProductIds(
            [$availableProduct->id, $fullProduct->id],
            $start,
            $end,
        );

        $this->assertSame([$availableProduct->id], $ids);

        $today = CarbonImmutable::today();
        $futureStart = $today->addDays(5);
        $futureEnd = $today->addDays(6);

        $this->makeBooking($availableVariant, 2, $futureStart, $futureEnd);

        $this->assertSame(2, $this->service->peakBookedFromToday($availableVariant));
        $this->assertSame(0, $this->service->peakBookedFromToday($this->makeVariant($fullProduct, ['sku' => 'KOSONG-1'])));
    }
}
