<?php

namespace Tests\Feature;

use App\Models\Rental;
use App\Models\Setting;
use App\Services\RentalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class Phase3ReviewFixTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    public function test_pricing_mode_is_locked_per_rental_and_not_changed_when_global_setting_changes(): void
    {
        $this->seedRoles();
        $this->actingAs($this->makeUserWithRole('admin_operasional'));

        $rentals = app(RentalService::class);
        $variant = $this->makeVariant($this->makeProduct(['price_per_day' => 50000]), ['stock_total' => 10]);
        $customer = $this->makeCustomer();

        Setting::set('rental.pricing_mode', 'per_package');

        $payload = [
            'customer_id' => $customer->id,
            'event_start_date' => '2027-02-10',
            'event_end_date' => '2027-02-12',
            'start_date' => '2027-02-06',
            'end_date' => '2027-02-14',
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 2,
                'price_per_day' => 50000,
            ]],
            'discount' => 0,
        ];

        $oldRental = $rentals->create($payload);
        $this->assertSame('per_package', $oldRental->pricing_mode);
        $this->assertSame(100000, $oldRental->grand_total);
        $this->assertSame(1, $oldRental->items()->firstOrFail()->days);

        $oldRental = $rentals->book($oldRental);
        $oldRental = $rentals->update($oldRental, $payload);

        Setting::set('rental.pricing_mode', 'per_day');

        // Sewa lama tetap memakai mode per_package saat diedit.
        $oldRental = $rentals->update($oldRental, $payload);
        $this->assertSame('per_package', $oldRental->pricing_mode);
        $this->assertSame(100000, $oldRental->grand_total);
        $this->assertSame(1, $oldRental->items()->firstOrFail()->days);

        // Sewa baru mengikuti setting global terbaru.
        $newRental = $rentals->create($payload);
        $this->assertSame('per_day', $newRental->pricing_mode);
        $this->assertSame(300000, $newRental->grand_total);
        $this->assertSame(3, $newRental->items()->firstOrFail()->days);

        $this->assertDatabaseHas('rentals', ['id' => $oldRental->id, 'pricing_mode' => 'per_package']);
        $this->assertDatabaseHas('rentals', ['id' => $newRental->id, 'pricing_mode' => 'per_day']);
    }

    public function test_stress_book_rentals_command_is_refused_in_production(): void
    {
        $this->seedRoles();
        $this->actingAs($this->makeUserWithRole('owner'));

        $variant = $this->makeVariant($this->makeProduct(), ['stock_total' => 5]);
        $previousEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->artisan('ganapatra:stress-book-rentals', ['variant_id' => $variant->id])
                ->expectsOutputToContain('production')
                ->assertFailed();
        } finally {
            $this->app['env'] = $previousEnv;
        }

        $this->assertSame(0, Rental::query()->count());
    }
}
