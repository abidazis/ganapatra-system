<?php

namespace Tests\Feature;

use App\Services\NumberSequenceService;
use App\Services\RentalService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class NumberSequenceTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    public function test_sequence_is_sequential_per_month_and_resets_next_month(): void
    {
        $service = app(NumberSequenceService::class);
        $december = CarbonImmutable::parse('2026-12-15');
        $january = CarbonImmutable::parse('2027-01-02');

        $this->assertSame('SWA/2026/12/0001', $service->next('SWA', $december));
        $this->assertSame('SWA/2026/12/0002', $service->next('SWA', $december));
        $this->assertSame('SWA/2026/12/0003', $service->next('SWA', $december));

        $this->assertSame('SWA/2027/01/0001', $service->next('SWA', $january));
        $this->assertSame('SWA/2027/01/0002', $service->next('SWA', $january));
        $this->assertSame('INV/2027/01/0001', $service->next('INV', $january));
    }

    public function test_rental_creation_produces_unique_sequential_swa_codes(): void
    {
        $rentals = app(RentalService::class);
        $variant = $this->makeVariant($this->makeProduct(), ['stock_total' => 5]);
        $customer = $this->makeCustomer();

        $payload = [
            'customer_id' => $customer->id,
            'event_start_date' => '2027-01-10',
            'event_end_date' => '2027-01-10',
            'start_date' => '2027-01-06',
            'end_date' => '2027-01-12',
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 1,
                'price_per_day' => 50000,
            ]],
        ];

        $first = $rentals->create($payload);
        $second = $rentals->create($payload);
        $third = $rentals->create($payload);

        $this->assertNotSame($first->code, $second->code);
        $this->assertNotSame($second->code, $third->code);

        $prefix = 'SWA/'.now()->format('Y/m').'/';
        $this->assertSame($prefix.'0001', $first->code);
        $this->assertSame($prefix.'0002', $second->code);
        $this->assertSame($prefix.'0003', $third->code);
    }
}
