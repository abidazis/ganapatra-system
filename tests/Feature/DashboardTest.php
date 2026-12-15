<?php

namespace Tests\Feature;

use App\Enums\BookingRequestStatus;
use App\Models\BookingRequest;
use App\Models\Rental;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    public function test_operational_dashboard_cards_use_agreed_definitions(): void
    {
        $this->seedRoles();
        $admin = $this->makeUserWithRole('admin_operasional');
        $product = $this->makeProduct();
        $variant = $this->makeVariant($product, ['stock_total' => 2]);
        $customer = $this->makeCustomer();
        $today = CarbonImmutable::today();

        $make = fn (array $attributes) => $this->makeRental(array_merge([
            'customer_id' => $customer->id,
            'event_start_date' => $today->toDateString(),
            'event_end_date' => $today->toDateString(),
        ], $attributes));

        // Aktif + kirim ≤ 7 hari. booked tidak dihitung di kartu "kembali ≤ 7 hari".
        $make([
            'status' => 'booked',
            'start_date' => $today->addDays(2)->toDateString(),
            'end_date' => $today->addDays(5)->toDateString(),
        ]);
        // Aktif + kembali ≤ 7 hari (picked_up). Booked dengan end_date ≤ 7 hari tidak masuk hitungan ini.
        $make([
            'status' => 'picked_up',
            'start_date' => $today->subDay()->toDateString(),
            'end_date' => $today->addDays(3)->toDateString(),
        ]);
        // Draft dan completed tidak dihitung aktif/kirim/kembali.
        $make([
            'status' => 'draft',
            'start_date' => $today->addDay()->toDateString(),
            'end_date' => $today->addDays(2)->toDateString(),
        ]);
        $make([
            'status' => 'completed',
            'start_date' => $today->subDays(4)->toDateString(),
            'end_date' => $today->subDay()->toDateString(),
        ]);

        BookingRequest::query()->create([
            'name' => 'Ajuan Baru',
            'phone' => '081234567000',
            'start_date' => $today->addDay()->toDateString(),
            'end_date' => $today->addDay()->toDateString(),
            'status' => BookingRequestStatus::Baru->value,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.dashboard'));

        $response->assertOk();
        $this->assertSame(2, $response->viewData('activeRentals'));
        $this->assertSame(1, $response->viewData('sendDueCount'));
        $this->assertSame(1, $response->viewData('returnDueCount'));
        $this->assertSame(1, $response->viewData('newBookingRequests'));
        $this->assertSame(1, $response->viewData('lowStockCount'));
        $this->assertSame(0, Rental::query()->where('status', 'cancelled')->count());
    }
}
