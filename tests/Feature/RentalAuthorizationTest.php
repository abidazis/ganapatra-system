<?php

namespace Tests\Feature;

use App\Enums\MemberRole;
use App\Enums\RentalStatus;
use App\Models\Rental;
use App\Models\RentalMember;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class RentalAuthorizationTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
    }

    public function test_owner_and_admin_can_access_rental_customer_schedule_and_return_routes(): void
    {
        $product = $this->makeProduct();
        $variant = $this->makeVariant($product, ['stock_total' => 5]);
        $customer = $this->makeCustomer();
        $draft = $this->makeStatusRental($variant, $customer->id, RentalStatus::Draft);
        $pickedUp = $this->makeStatusRental($variant, $customer->id, RentalStatus::PickedUp);

        foreach (['owner', 'admin_operasional'] as $role) {
            $user = $this->makeUserWithRole($role);

            $this->actingAs($user)->get(route('admin.rentals.index'))->assertOk();
            $this->actingAs($user)->get(route('admin.rentals.create'))->assertOk();
            $this->actingAs($user)->get(route('admin.rentals.show', $draft))->assertOk();
            $this->actingAs($user)->get(route('admin.rentals.edit', $draft))->assertOk();
            $this->actingAs($user)->get(route('admin.customers.index'))->assertOk();
            $this->actingAs($user)->get(route('admin.customers.create'))->assertOk();
            $this->actingAs($user)->get(route('admin.customers.show', $customer))->assertOk();
            $this->actingAs($user)->get(route('admin.schedule.index'))->assertOk();
            $this->actingAs($user)->get(route('admin.rentals.return.create', $pickedUp))->assertOk();
        }

        $admin = $this->makeUserWithRole('admin_operasional');
        $this->actingAs($admin)
            ->post(route('admin.rentals.cancel', $draft), ['cancel_reason' => 'Dibatalkan admin'])
            ->assertRedirect(route('admin.rentals.show', $draft));
        $this->assertSame(RentalStatus::Cancelled, $draft->refresh()->status);
    }

    public function test_keuangan_can_view_rentals_and_schedule_but_cannot_manage_or_return(): void
    {
        $variant = $this->makeVariant($this->makeProduct(), ['stock_total' => 5]);
        $customer = $this->makeCustomer();
        $booked = $this->makeStatusRental($variant, $customer->id, RentalStatus::Booked);
        $pickedUp = $this->makeStatusRental($variant, $customer->id, RentalStatus::PickedUp);

        $keuangan = $this->makeUserWithRole('keuangan');

        $this->actingAs($keuangan)->get(route('admin.rentals.index'))->assertOk();
        $this->actingAs($keuangan)->get(route('admin.rentals.show', $booked))->assertOk();
        $this->actingAs($keuangan)->get(route('admin.customers.index'))->assertOk();
        $this->actingAs($keuangan)->get(route('admin.schedule.index'))->assertOk();

        $this->actingAs($keuangan)->get(route('admin.rentals.create'))->assertForbidden();
        $this->actingAs($keuangan)->get(route('admin.rentals.edit', $booked))->assertForbidden();
        $this->actingAs($keuangan)->get(route('admin.customers.create'))->assertForbidden();
        $this->actingAs($keuangan)->get(route('admin.rentals.return.create', $pickedUp))->assertForbidden();
        $this->actingAs($keuangan)->post(route('admin.rentals.pick-up', $booked))->assertForbidden();
        $this->actingAs($keuangan)->post(route('admin.rentals.book', $booked))->assertForbidden();
        $this->actingAs($keuangan)->post(route('admin.rentals.cancel', $booked), ['cancel_reason' => 'x'])->assertForbidden();
    }

    public function test_staf_gudang_can_pick_up_complete_and_return_but_cannot_manage_or_cancel(): void
    {
        $variant = $this->makeVariant($this->makeProduct(), ['stock_total' => 5]);
        $customer = $this->makeCustomer();
        $booked = $this->makeStatusRental($variant, $customer->id, RentalStatus::Booked);
        $pickedUp = $this->makeStatusRental($variant, $customer->id, RentalStatus::PickedUp);
        $returned = $this->makeStatusRental($variant, $customer->id, RentalStatus::Returned);
        $draft = $this->makeStatusRental($variant, $customer->id, RentalStatus::Draft);

        $gudang = $this->makeUserWithRole('staf_gudang');

        $this->actingAs($gudang)->get(route('admin.rentals.index'))->assertOk();
        $this->actingAs($gudang)->get(route('admin.rentals.show', $booked))->assertOk();
        $this->actingAs($gudang)->get(route('admin.schedule.index'))->assertOk();
        $this->actingAs($gudang)->get(route('admin.rentals.return.create', $pickedUp))->assertOk();
        $this->actingAs($gudang)->get(route('admin.customers.index'))->assertForbidden();

        $this->actingAs($gudang)->get(route('admin.rentals.create'))->assertForbidden();
        $this->actingAs($gudang)->get(route('admin.rentals.edit', $draft))->assertForbidden();
        $this->actingAs($gudang)->post(route('admin.rentals.book', $draft))->assertForbidden();
        $this->actingAs($gudang)->post(route('admin.rentals.cancel', $draft), ['cancel_reason' => 'x'])->assertForbidden();
        $this->actingAs($gudang)->delete(route('admin.rentals.destroy', $draft))->assertForbidden();

        $this->actingAs($gudang)->post(route('admin.rentals.pick-up', $booked))
            ->assertRedirect(route('admin.rentals.show', $booked));
        $this->assertSame(RentalStatus::PickedUp, $booked->refresh()->status);
        $this->assertNotNull($booked->picked_up_by);

        $this->actingAs($gudang)->post(route('admin.rentals.complete', $returned))
            ->assertRedirect(route('admin.rentals.show', $returned));
        $this->assertSame(RentalStatus::Completed, $returned->refresh()->status);

        $this->actingAs($gudang)->post(route('admin.rentals.return.store', $pickedUp), [
            'returned_at' => now()->format('Y-m-d H:i:s'),
        ])->assertRedirect(route('admin.rentals.show', $pickedUp));
        $this->assertSame(RentalStatus::Returned, $pickedUp->refresh()->status);
    }

    public function test_pengurus_can_only_open_schedule_and_is_forbidden_from_rental_and_customer_routes(): void
    {
        $variant = $this->makeVariant($this->makeProduct(), ['stock_total' => 5]);
        $customer = $this->makeCustomer();
        $rental = $this->makeStatusRental($variant, $customer->id, RentalStatus::Booked);

        $pengurus = $this->makeUserWithRole('pengurus');

        $this->actingAs($pengurus)->get(route('admin.schedule.index'))->assertOk();
        $this->actingAs($pengurus)->get(route('admin.schedule.show', $rental->id))->assertOk();

        $this->actingAs($pengurus)->get(route('admin.rentals.index'))->assertForbidden();
        $this->actingAs($pengurus)->get(route('admin.rentals.create'))->assertForbidden();
        $this->actingAs($pengurus)->get(route('admin.rentals.show', $rental))->assertForbidden();
        $this->actingAs($pengurus)->get(route('admin.rentals.edit', $rental))->assertForbidden();
        $this->actingAs($pengurus)->get(route('admin.customers.index'))->assertForbidden();
        $this->actingAs($pengurus)->get(route('admin.rentals.return.create', $rental))->assertForbidden();
        $this->actingAs($pengurus)->post(route('admin.rentals.book', $rental))->assertForbidden();
    }

    public function test_schedule_html_and_json_for_pengurus_never_contain_customer_or_financial_data(): void
    {
        $product = $this->makeProduct(['name' => 'Kostum Jadwal Uji', 'price_per_day' => 123000]);
        $variant = $this->makeVariant($product, ['stock_total' => 5, 'size' => 'M']);
        $customer = $this->makeCustomer([
            'name' => 'Rahasia Pelanggan Satu',
            'institution' => 'Sekolah Rahasia',
            'phone' => '089877766655',
            'email' => 'rahasia@example.com',
            'address' => 'Jl. Rahasia Sekali No. 9',
            'id_card_no' => '3201010101010001',
            'notes' => 'Catatan pelanggan rahasia',
        ]);

        $today = CarbonImmutable::today();
        $rental = $this->makeRental([
            'customer_id' => $customer->id,
            'start_date' => $today->subDay()->toDateString(),
            'end_date' => $today->addDay()->toDateString(),
            'event_start_date' => $today->toDateString(),
            'event_end_date' => $today->toDateString(),
            'status' => RentalStatus::Booked->value,
            'subtotal' => 777777,
            'discount' => 11111,
            'deposit' => 222222,
            'penalty_total' => 3333,
            'grand_total' => 777777,
            'paid_total' => 444444,
            'notes' => 'Catatan internal rahasia',
        ]);
        $this->addRentalItem($rental, $variant, 2);
        $referrer = $this->makeMember('Andi Referrer');
        $preparer = $this->makeMember('Budi Penyiap');
        RentalMember::query()->create(['rental_id' => $rental->id, 'member_id' => $referrer->id, 'role' => MemberRole::Referrer->value, 'weight' => 1]);
        RentalMember::query()->create(['rental_id' => $rental->id, 'member_id' => $preparer->id, 'role' => MemberRole::Preparer->value, 'weight' => 1]);

        $pengurus = $this->makeUserWithRole('pengurus');
        $month = $today->format('Y-m');

        DB::flushQueryLog();
        DB::enableQueryLog();
        $response = $this->actingAs($pengurus)->get(route('admin.schedule.index', ['month' => $month]));
        $queries = collect(DB::getQueryLog())->pluck('query');

        $response->assertOk();
        $response->assertSee($rental->code);
        $response->assertSee('Kostum Jadwal Uji');
        $response->assertSee('Andi Referrer');
        $response->assertSee('Budi Penyiap');
        $response->assertSee('Dipesan');

        foreach ([
            'Rahasia Pelanggan Satu',
            'Sekolah Rahasia',
            '089877766655',
            'rahasia@example.com',
            'Jl. Rahasia Sekali',
            '3201010101010001',
            'Catatan pelanggan rahasia',
            'Catatan internal rahasia',
            '777777',
            '777.777',
            '222222',
            '222.222',
            '444444',
            '444.444',
        ] as $secret) {
            $response->assertDontSee($secret);
        }

        $rentalQueries = $queries->filter(fn (string $sql): bool => str_contains($sql, 'from `rentals`'));
        $this->assertNotEmpty($rentalQueries);

        foreach ($rentalQueries as $sql) {
            $this->assertStringNotContainsString('customer_id', $sql);
            $this->assertStringNotContainsString('subtotal', $sql);
            $this->assertStringNotContainsString('discount', $sql);
            $this->assertStringNotContainsString('deposit', $sql);
            $this->assertStringNotContainsString('grand_total', $sql);
            $this->assertStringNotContainsString('paid_total', $sql);
            $this->assertStringNotContainsString('`notes`', $sql);
        }

        $detail = $this->actingAs($pengurus)->get(route('admin.schedule.show', $rental->id));
        $detail->assertOk();
        $detail->assertSee($rental->code);
        $detail->assertSee('Kostum Jadwal Uji');
        $detail->assertDontSee('Rahasia Pelanggan Satu');
        $detail->assertDontSee('089877766655');
        $detail->assertDontSee('3201010101010001');
        $detail->assertDontSee('777.777');
        $detail->assertDontSee('Catatan internal rahasia');
    }

    private function makeStatusRental($variant, int $customerId, RentalStatus $status): Rental
    {
        $today = CarbonImmutable::today();
        $active = in_array($status, [RentalStatus::PickedUp, RentalStatus::Returned], true);

        $rental = $this->makeRental([
            'customer_id' => $customerId,
            'start_date' => $active ? $today->subDays(2)->toDateString() : $today->addDays(2)->toDateString(),
            'end_date' => $active ? $today->addDays(2)->toDateString() : $today->addDays(5)->toDateString(),
            'event_start_date' => $active ? $today->toDateString() : $today->addDays(3)->toDateString(),
            'event_end_date' => $active ? $today->toDateString() : $today->addDays(3)->toDateString(),
            'status' => $status->value,
        ]);

        $this->addRentalItem($rental, $variant, 1);

        return $rental;
    }
}
