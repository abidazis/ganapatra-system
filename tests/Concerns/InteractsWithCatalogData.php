<?php

namespace Tests\Concerns;

use App\Enums\CategoryType;
use App\Enums\RentalStatus;
use App\Models\CashAccount;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Member;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Rental;
use App\Models\RentalItem;
use App\Models\User;
use Carbon\CarbonInterface;
use Database\Seeders\CashAccountSeeder;
use Database\Seeders\FinanceCategorySeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Str;

trait InteractsWithCatalogData
{
    protected function makeCategory(array $attributes = []): Category
    {
        $name = $attributes['name'] ?? 'Kategori '.Str::random(5);

        return Category::query()->create(array_merge([
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'type' => CategoryType::Kostum,
            'sort' => 0,
            'is_active' => true,
        ], $attributes));
    }

    protected function makeProduct(array $attributes = []): Product
    {
        $name = $attributes['name'] ?? 'Produk '.Str::random(5);

        return Product::query()->create(array_merge([
            'category_id' => $this->makeCategory()->id,
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'description' => 'Deskripsi produk uji.',
            'price_per_day' => 50000,
            'deposit' => 100000,
            'late_fee_per_day' => 10000,
            'is_published' => true,
        ], $attributes));
    }

    protected function makeVariant(Product $product, array $attributes = []): ProductVariant
    {
        return ProductVariant::query()->create(array_merge([
            'product_id' => $product->id,
            'size' => 'M',
            'color' => 'Standar',
            'sku' => 'SKU-'.Str::upper(Str::random(8)),
            'stock_total' => 5,
            'is_active' => true,
        ], $attributes));
    }

    protected function makeCustomer(array $attributes = []): Customer
    {
        return Customer::query()->create(array_merge([
            'name' => 'Pelanggan Uji',
            'phone' => '081234567890',
        ], $attributes));
    }

    protected function makeRental(array $attributes = []): Rental
    {
        return Rental::query()->create(array_merge([
            'code' => 'SWA/'.date('Y').'/'.date('m').'/'.Str::upper(Str::random(6)),
            'customer_id' => $this->makeCustomer()->id,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addDay()->toDateString(),
            'status' => RentalStatus::Booked->value,
            'subtotal' => 0,
            'discount' => 0,
            'deposit' => 0,
            'penalty_total' => 0,
            'grand_total' => 0,
            'paid_total' => 0,
            'source' => 'manual',
        ], $attributes));
    }

    protected function addRentalItem(Rental $rental, ProductVariant $variant, int $qty = 1): RentalItem
    {
        return RentalItem::query()->create([
            'rental_id' => $rental->id,
            'product_variant_id' => $variant->id,
            'qty' => $qty,
            'price_per_day' => 50000,
            'days' => 1,
            'line_total' => 50000 * $qty,
        ]);
    }

    protected function makeBooking(
        ProductVariant $variant,
        int $qty,
        CarbonInterface $start,
        CarbonInterface $end,
        string $status = 'booked',
    ): Rental {
        $rental = $this->makeRental([
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'event_start_date' => $start->toDateString(),
            'event_end_date' => $end->toDateString(),
            'status' => $status,
        ]);

        $this->addRentalItem($rental, $variant, $qty);

        return $rental;
    }

    protected function seedRoles(): void
    {
        $this->seed(RolePermissionSeeder::class);
    }

    protected function makeUserWithRole(string $role): User
    {
        $user = User::factory()->create(['is_active' => true]);
        $user->assignRole($role);

        return $user;
    }

    protected function seedFinanceMasterData(): void
    {
        $this->seed(FinanceCategorySeeder::class);
        $this->seed(CashAccountSeeder::class);
    }

    protected function makeCashAccount(array $attributes = []): CashAccount
    {
        return CashAccount::query()->create(array_merge([
            'name' => 'Kas Uji '.Str::random(4),
            'type' => 'cash',
            'opening_balance' => 0,
            'is_active' => true,
        ], $attributes));
    }

    protected function makeMember(string $name = 'Pengurus Uji'): Member
    {
        $user = $this->makeUserWithRole('pengurus');

        return Member::query()->create([
            'user_id' => $user->id,
            'name' => $name,
            'position' => 'Penyiap',
            'is_active' => true,
        ]);
    }
}
