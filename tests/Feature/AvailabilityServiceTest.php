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

    public function test_required_scenario_with_buffer_one_allows_qty_one_and_rejects_qty_two(): void
    {
        Setting::set('rental.buffer_days', 1);

        $product = $this->makeProduct();
        $variant = $this->makeVariant($product, ['stock_total' => 2]);

        $this->makeBooking($variant, 1, CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-01-02'));
        $this->makeBooking($variant, 1, CarbonImmutable::parse('2027-01-04'), CarbonImmutable::parse('2027-01-05'));

        // Buffer hanya sesudah: A menempati 1-3, B menempati 4-6.
        $remaining = $this->service->getRentalPeriodAvailability(
            [$variant->id],
            CarbonImmutable::parse('2027-01-01'),
            CarbonImmutable::parse('2027-01-05'),
        );

        $this->assertSame(1, $remaining[$variant->id]);

        $this->service->assertAvailable(
            [$variant->id => 1],
            CarbonImmutable::parse('2027-01-01'),
            CarbonImmutable::parse('2027-01-05'),
        );

        try {
            $this->service->assertAvailable(
                [$variant->id => 2],
                CarbonImmutable::parse('2027-01-01'),
                CarbonImmutable::parse('2027-01-05'),
            );
            $this->fail('Qty 2 seharusnya ditolak karena sisa minimum 1.');
        } catch (ValidationException $exception) {
            $message = $exception->errors()['items'][0] ?? '';
            $this->assertStringContainsString($variant->sku, $message);
            $this->assertStringContainsString('sisa minimum 1', $message);
        }
    }

    public function test_buffer_after_only_and_event_date_rotation_scenarios(): void
    {
        Setting::set('rental.buffer_days', 0);
        Setting::set('rental.default_lead_days', 4);
        Setting::set('rental.default_return_days', 2);

        $product = $this->makeProduct();
        $variant = $this->makeVariant($product, ['stock_total' => 1]);

        // Sewa A: acara Sabtu 19 Des 2026, kirim Selasa 15 Des, kembali Senin 21 Des.
        $this->makeBooking(
            $variant,
            1,
            CarbonImmutable::parse('2026-12-15'),
            CarbonImmutable::parse('2026-12-21'),
        );

        // Sewa B: acara Sabtu 26 Des 2026, kirim Selasa 22 Des, kembali Senin 28 Des.
        $bAvailability = $this->service->getEventAvailability(
            $product,
            CarbonImmutable::parse('2026-12-26'),
            CarbonImmutable::parse('2026-12-26'),
        );
        $this->assertSame(1, $bAvailability[$variant->id]);

        // Sewa C: acara Jumat 25 Des, kirim Minggu 21 Des -> bentrok dengan A tanggal 21 Des.
        $calendar = $this->service->monthlyAvailability($product, '2026-12');
        $days = collect($calendar['days'])->keyBy('date');
        $this->assertSame(AvailabilityStatus::Full->value, $days['2026-12-25']['status']);
        $this->assertSame(0, $days['2026-12-25']['remaining']);
        $this->assertSame(AvailabilityStatus::Available->value, $days['2026-12-26']['status']);
        $this->assertSame(1, $days['2026-12-26']['remaining']);

        // Dengan buffer 1, A menempati sampai 22 Des sehingga B tidak tersedia.
        Setting::set('rental.buffer_days', 1);

        $bWithBuffer = $this->service->getEventAvailability(
            $product,
            CarbonImmutable::parse('2026-12-26'),
            CarbonImmutable::parse('2026-12-26'),
        );
        $this->assertSame(0, $bWithBuffer[$variant->id]);
    }

    public function test_picked_up_rental_past_return_limit_keeps_locking_until_today_plus_buffer(): void
    {
        Setting::set('rental.buffer_days', 1);

        $product = $this->makeProduct();
        $variant = $this->makeVariant($product, ['stock_total' => 1]);
        $today = CarbonImmutable::today();

        $this->makeBooking(
            $variant,
            1,
            $today->subDays(10),
            $today->subDays(3),
            'picked_up',
        );

        $remaining = $this->service->getRentalPeriodAvailability([$variant->id], $today, $today);
        $this->assertSame(0, $remaining[$variant->id]);

        $this->expectException(ValidationException::class);

        $this->service->assertAvailable([$variant->id => 1], $today, $today);
    }

    public function test_returned_completed_draft_and_cancelled_rentals_do_not_lock_stock(): void
    {
        $product = $this->makeProduct();
        $variant = $this->makeVariant($product, ['stock_total' => 1]);

        foreach (['returned', 'completed', 'draft', 'cancelled'] as $index => $status) {
            $this->makeBooking(
                $variant,
                1,
                CarbonImmutable::parse('2027-02-01')->addDays($index * 5),
                CarbonImmutable::parse('2027-02-02')->addDays($index * 5),
                $status,
            );
        }

        $remaining = $this->service->getRentalPeriodAvailability(
            [$variant->id],
            CarbonImmutable::parse('2027-02-01'),
            CarbonImmutable::parse('2027-02-17'),
        );

        $this->assertSame(1, $remaining[$variant->id]);

        $this->service->assertAvailable(
            [$variant->id => 1],
            CarbonImmutable::parse('2027-02-01'),
            CarbonImmutable::parse('2027-02-17'),
        );
    }

    public function test_event_availability_details_and_calendar_status_cache_invalidation(): void
    {
        Setting::set('rental.default_lead_days', 4);
        Setting::set('rental.default_return_days', 2);
        Setting::set('rental.buffer_days', 0);

        $product = $this->makeProduct();
        $variant = $this->makeVariant($product, ['stock_total' => 2, 'size' => 'L', 'sku' => 'DETAIL-L']);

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

        $details = $this->service->getEventAvailabilityDetails(
            $product,
            CarbonImmutable::parse('2027-04-10'),
            CarbonImmutable::parse('2027-04-10'),
        );
        $this->assertSame(1, $details[0]['available']);
        $this->assertSame('DETAIL-L', $details[0]['sku']);
        $this->assertSame(2, $details[0]['stock_total']);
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
