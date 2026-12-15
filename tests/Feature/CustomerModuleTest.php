<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class CustomerModuleTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();
        $this->actingAs($this->makeUserWithRole('admin_operasional'));
    }

    public function test_customer_crud_search_and_non_blocking_duplicate_phone_warning(): void
    {
        $this->get(route('admin.customers.create'))->assertOk();

        $first = $this->post(route('admin.customers.store'), [
            'name' => 'Budi Pelanggan',
            'institution' => 'SMA Negeri 1',
            'phone' => '081234567890',
            'email' => 'budi@example.com',
            'address' => 'Jl. Mawar',
        ]);
        $customer = Customer::query()->firstOrFail();
        $first->assertRedirect(route('admin.customers.show', $customer));
        $first->assertSessionHas('success');
        $first->assertSessionMissing('warning');

        // Nomor sama dengan format berbeda -> tetap disimpan + peringatan.
        $second = $this->post(route('admin.customers.store'), [
            'name' => 'Budi Duplikat',
            'phone' => '+62 812-3456-7890',
        ]);
        $duplicate = Customer::query()->where('name', 'Budi Duplikat')->firstOrFail();
        $second->assertRedirect(route('admin.customers.show', $duplicate));
        $second->assertSessionHas('warning');
        $this->assertSame(2, Customer::query()->count());

        $this->get(route('admin.customers.edit', $customer))->assertOk();
        $this->put(route('admin.customers.update', $customer), [
            'name' => 'Budi Diperbarui',
            'institution' => 'SMA Negeri 2',
            'phone' => '081234567890',
        ])->assertRedirect(route('admin.customers.show', $customer));
        $this->assertSame('Budi Diperbarui', $customer->refresh()->name);

        $this->get(route('admin.customers.index', ['q' => 'Diperbarui']))->assertOk()->assertSee('Budi Diperbarui')->assertDontSee('Budi Duplikat');
        $this->get(route('admin.customers.index', ['q' => 'SMA Negeri 2']))->assertOk()->assertSee('Budi Diperbarui');
        $this->get(route('admin.customers.index', ['q' => '0812']))->assertOk()->assertSee('Budi Diperbarui');

        $this->from(route('admin.customers.create'))
            ->post(route('admin.customers.store'), ['name' => 'X', 'phone' => 'abc'])
            ->assertSessionHasErrors('phone');
    }

    public function test_id_card_is_encrypted_masked_only_for_manage_and_not_searchable(): void
    {
        $customer = $this->makeCustomer([
            'name' => 'Pelanggan KTP',
            'phone' => '081111111111',
            'id_card_no' => '3201010101010001',
        ]);

        $raw = DB::table('customers')->where('id', $customer->id)->value('id_card_no');
        $this->assertNotSame('3201010101010001', $raw);
        $this->assertStringNotContainsString('3201010101010001', (string) $raw);

        // Admin (customer.manage) melihat KTP termasking, bukan nilai penuh.
        $adminView = $this->get(route('admin.customers.show', $customer));
        $adminView->assertOk();
        $adminView->assertSee('**** **** **** 0001');
        $adminView->assertDontSee('3201010101010001');

        // Pencarian tidak bisa memakai KTP terenkripsi.
        $this->get(route('admin.customers.index', ['q' => '3201010101010001']))
            ->assertOk()
            ->assertDontSee('Pelanggan KTP');

        // Keuangan hanya customer.view -> KTP tidak ditampilkan sama sekali.
        $keuangan = $this->makeUserWithRole('keuangan');
        $viewer = $this->actingAs($keuangan)->get(route('admin.customers.show', $customer));
        $viewer->assertOk();
        $viewer->assertDontSee('3201010101010001');
        $viewer->assertDontSee('**** **** **** 0001');
    }

    public function test_customer_with_rental_cannot_be_deleted_and_other_customer_is_soft_deleted(): void
    {
        $withRental = $this->makeCustomer(['name' => 'Punya Sewa']);
        $this->makeRental(['customer_id' => $withRental->id]);

        $this->from(route('admin.customers.show', $withRental))
            ->delete(route('admin.customers.destroy', $withRental))
            ->assertRedirect(route('admin.customers.show', $withRental))
            ->assertSessionHasErrors('customer');

        $this->assertDatabaseHas('customers', ['id' => $withRental->id, 'deleted_at' => null]);

        $withoutRental = $this->makeCustomer(['name' => 'Tanpa Sewa']);

        $this->delete(route('admin.customers.destroy', $withoutRental))
            ->assertRedirect(route('admin.customers.index'));

        $this->assertSoftDeleted('customers', ['id' => $withoutRental->id]);
    }
}
