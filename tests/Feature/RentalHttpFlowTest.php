<?php

namespace Tests\Feature;

use App\Enums\RentalStatus;
use App\Models\Customer;
use App\Models\Rental;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class RentalHttpFlowTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        $this->actingAs($this->makeUserWithRole('admin_operasional'));
    }

    public function test_admin_can_create_edit_book_update_members_and_cancel_through_http(): void
    {
        $product = $this->makeProduct(['price_per_day' => 50000, 'deposit' => 100000]);
        $variant = $this->makeVariant($product, ['stock_total' => 3, 'size' => 'L']);
        $customer = $this->makeCustomer(['name' => 'Pelanggan HTTP']);
        $referrer = $this->makeMember('Referrer HTTP');
        $preparer = $this->makeMember('Penyiap HTTP');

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
            'discount' => 0,
            'deposit' => 100000,
            'referrer_id' => $referrer->id,
            'preparers' => [
                ['member_id' => $preparer->id, 'weight' => 2],
            ],
        ];

        $store = $this->post(route('admin.rentals.store'), $payload);
        $rental = Rental::query()->firstOrFail();

        $store->assertRedirect(route('admin.rentals.show', $rental));
        $store->assertSessionHas('success');
        $this->assertSame(RentalStatus::Draft, $rental->status);
        $this->assertSame(50000, $rental->grand_total);
        $this->assertSame(100000, $rental->deposit);

        $this->get(route('admin.rentals.show', $rental))->assertOk()->assertSee($rental->code)->assertSee('Pelanggan HTTP');

        $this->get(route('admin.rentals.edit', $rental))->assertOk()->assertSee('Ubah sewa '.$rental->code);

        $payload['discount'] = 10000;
        $this->put(route('admin.rentals.update', $rental), $payload)
            ->assertRedirect(route('admin.rentals.show', $rental));
        $this->assertSame(40000, $rental->refresh()->grand_total);

        $this->post(route('admin.rentals.book', $rental))
            ->assertRedirect(route('admin.rentals.show', $rental));
        $this->assertSame(RentalStatus::Booked, $rental->refresh()->status);

        $this->patch(route('admin.rentals.members.update', $rental), [
            'referrer_id' => $preparer->id,
            'preparers' => [
                ['member_id' => $referrer->id, 'weight' => 1],
            ],
        ])->assertRedirect(route('admin.rentals.show', $rental));
        $this->assertDatabaseHas('rental_members', [
            'rental_id' => $rental->id,
            'member_id' => $preparer->id,
            'role' => 'referrer',
        ]);

        $this->post(route('admin.rentals.cancel', $rental), ['cancel_reason' => 'Acara batal'])
            ->assertRedirect(route('admin.rentals.show', $rental));
        $this->assertSame(RentalStatus::Cancelled, $rental->refresh()->status);
        $this->assertSame('Acara batal', $rental->cancel_reason);

        $this->get(route('admin.schedule.index', ['month' => '2027-01']))
            ->assertOk()
            ->assertSee($rental->code);
    }

    public function test_admin_can_create_new_customer_inline_when_creating_rental(): void
    {
        $variant = $this->makeVariant($this->makeProduct(), ['stock_total' => 3]);

        $response = $this->post(route('admin.rentals.store'), [
            'new_customer' => [
                'name' => 'Pelanggan Baru Inline',
                'phone' => '081377788899',
                'institution' => 'SMK Baru',
                'email' => 'baru@example.com',
            ],
            'event_start_date' => '2027-02-10',
            'event_end_date' => '2027-02-10',
            'start_date' => '2027-02-06',
            'end_date' => '2027-02-12',
            'items' => [[
                'product_variant_id' => $variant->id,
                'qty' => 1,
            ]],
        ]);

        $rental = Rental::query()->firstOrFail();
        $customer = Customer::query()->where('name', 'Pelanggan Baru Inline')->firstOrFail();

        $response->assertRedirect(route('admin.rentals.show', $rental));
        $this->assertSame($customer->id, $rental->customer_id);
        $this->assertSame(50000, $rental->subtotal);
        $this->assertSame(100000, $rental->deposit);
    }

    public function test_rental_http_form_validation_errors_are_returned_in_indonesian(): void
    {
        $variant = $this->makeVariant($this->makeProduct(), ['stock_total' => 3]);
        $customer = $this->makeCustomer();

        $this->from(route('admin.rentals.create'))
            ->post(route('admin.rentals.store'), [
                'customer_id' => $customer->id,
                'event_start_date' => '2027-01-10',
                'event_end_date' => '2027-01-09',
                'start_date' => '2027-01-11',
                'end_date' => '2027-01-12',
                'items' => [],
            ])
            ->assertSessionHasErrors(['event_end_date', 'start_date', 'items']);

        $this->assertSame(0, Rental::query()->count());
    }
}
