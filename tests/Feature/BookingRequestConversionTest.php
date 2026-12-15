<?php

namespace Tests\Feature;

use App\Enums\BookingRequestStatus;
use App\Enums\RentalSource;
use App\Enums\RentalStatus;
use App\Models\BookingRequest;
use App\Models\Customer;
use App\Models\Rental;
use App\Services\BookingRequestAdminService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class BookingRequestConversionTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    private BookingRequestAdminService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        $this->actingAs($this->makeUserWithRole('admin_operasional'));
        $this->service = app(BookingRequestAdminService::class);
    }

    public function test_conversion_creates_draft_rental_with_event_dates_and_is_idempotent(): void
    {
        $product = $this->makeProduct();
        $variant = $this->makeVariant($product, ['stock_total' => 5]);
        $booking = $this->makeBookingRequest([
            'name' => 'Rina Kusuma',
            'phone' => '+62 812-3456-7890',
            'email' => 'rina@example.com',
            'product_id' => $product->id,
            'start_date' => '2027-01-10',
            'end_date' => '2027-01-11',
        ]);

        $payload = [
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 2,
                'price_per_day' => 60000,
            ]],
            'discount' => 5000,
        ];

        $rental = $this->service->convert($booking, $payload);

        $this->assertSame(RentalStatus::Draft, $rental->status);
        $this->assertSame(RentalSource::Landing, $rental->source);
        $this->assertSame($booking->id, $rental->booking_request_id);
        $this->assertSame('2027-01-10', $rental->event_start_date->toDateString());
        $this->assertSame('2027-01-11', $rental->event_end_date->toDateString());
        $this->assertSame('2027-01-06', $rental->start_date->toDateString());
        $this->assertSame('2027-01-13', $rental->end_date->toDateString());
        $this->assertSame(120000, $rental->subtotal);
        $this->assertSame(115000, $rental->grand_total);

        $booking->refresh();
        $this->assertSame(BookingRequestStatus::Converted, $booking->status);
        $this->assertSame($rental->id, $booking->converted_rental_id);

        $customer = Customer::query()->firstOrFail();
        $this->assertSame('Rina Kusuma', $customer->name);
        $this->assertSame($customer->id, $rental->customer_id);

        // Percobaan kedua ditolak dan tidak membuat sewa baru.
        try {
            $this->service->convert($booking, $payload);
            $this->fail('Konversi kedua seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('booking_request', $exception->errors());
        }

        $this->assertSame(1, Rental::query()->count());
    }

    public function test_existing_customer_is_reused_by_normalized_phone(): void
    {
        $existing = $this->makeCustomer([
            'name' => 'Rina Lama',
            'phone' => '081234567890',
        ]);

        $product = $this->makeProduct();
        $variant = $this->makeVariant($product, ['stock_total' => 5]);
        $booking = $this->makeBookingRequest([
            'name' => 'Rina Kusuma',
            'phone' => '+62 812-3456-7890',
            'product_id' => $product->id,
        ]);

        $rental = $this->service->convert($booking, [
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 1,
            ]],
        ]);

        $this->assertSame($existing->id, $rental->customer_id);
        $this->assertSame(1, Customer::query()->count());
        $this->assertSame(50000, $rental->items()->firstOrFail()->price_per_day);
        $this->assertSame(100000, $rental->deposit);
    }

    public function test_only_new_or_contacted_requests_can_convert_and_converted_status_is_locked(): void
    {
        $product = $this->makeProduct();
        $variant = $this->makeVariant($product, ['stock_total' => 5]);

        $rejected = $this->makeBookingRequest([
            'product_id' => $product->id,
            'status' => BookingRequestStatus::Rejected->value,
        ]);

        try {
            $this->service->convert($rejected, [
                'items' => [['product_variant_id' => $variant->id, 'qty' => 1]],
            ]);
            $this->fail('Ajuan ditolak seharusnya tidak dapat dikonversi.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('booking_request', $exception->errors());
        }

        $contacted = $this->makeBookingRequest([
            'product_id' => $product->id,
            'status' => BookingRequestStatus::Contacted->value,
        ]);

        $statusUpdated = $this->service->updateStatus($contacted, BookingRequestStatus::Contacted->value);
        $this->assertSame(BookingRequestStatus::Contacted, $statusUpdated->status);

        $rental = $this->service->convert($contacted, [
            'items' => [['product_variant_id' => $variant->id, 'qty' => 1]],
        ]);

        try {
            $this->service->updateStatus($contacted, BookingRequestStatus::Rejected->value);
            $this->fail('Status ajuan converted seharusnya terkunci.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('status', $exception->errors());
        }

        $this->assertSame(BookingRequestStatus::Converted, $contacted->refresh()->status);
        $this->assertSame($rental->id, $contacted->converted_rental_id);
    }

    public function test_admin_can_open_conversion_form_and_submit_conversion(): void
    {
        $product = $this->makeProduct(['name' => 'Kostum Konversi']);
        $variant = $this->makeVariant($product, ['stock_total' => 5, 'size' => 'L']);
        $booking = $this->makeBookingRequest([
            'name' => 'Pemohon Form',
            'phone' => '081299998888',
            'product_id' => $product->id,
            'qty_note' => '1 pcs L',
        ]);

        $form = $this->get(route('admin.booking-requests.convert.create', $booking));
        $form->assertOk();
        $form->assertSee('Konversi ajuan menjadi sewa draft');
        $form->assertSee('Pemohon Form');
        $form->assertSee('Kostum Konversi');

        $response = $this->post(route('admin.booking-requests.convert.store', $booking), [
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 1,
                'price_per_day' => 50000,
            ]],
        ]);

        $rental = Rental::query()->firstOrFail();
        $response->assertRedirect(route('admin.rentals.show', $rental));
        $response->assertSessionHas('success');
        $this->assertSame(RentalSource::Landing, $rental->source);
        $this->assertSame($booking->id, $rental->booking_request_id);
        $this->assertSame(BookingRequestStatus::Converted, $booking->refresh()->status);

        $index = $this->get(route('admin.booking-requests.index'));
        $index->assertOk();
        $index->assertSee('Pemohon Form');
        $index->assertSee('Dikonversi');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeBookingRequest(array $attributes = []): BookingRequest
    {
        return BookingRequest::query()->create(array_merge([
            'name' => 'Pemohon Uji',
            'phone' => '081200000001',
            'email' => 'pemohon@example.com',
            'product_id' => null,
            'start_date' => '2027-01-10',
            'end_date' => '2027-01-10',
            'qty_note' => '1 pcs',
            'status' => BookingRequestStatus::Baru->value,
        ], $attributes));
    }
}
