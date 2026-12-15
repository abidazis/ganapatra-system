<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\ImageService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class CatalogAdminTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_owner_can_manage_products_and_slug_uniqueness_includes_trashed_products(): void
    {
        $owner = $this->actor('owner');
        $category = $this->makeCategory(['name' => 'Kostum']);

        $this->actingAs($owner)->get(route('admin.catalog.products.create'))->assertOk()->assertSee('Tambah produk');
        $this->actingAs($owner)->get(route('admin.catalog.categories.create'))->assertOk()->assertSee('Tambah kategori');

        $response = $this->actingAs($owner)->post(route('admin.catalog.products.store'), [
            'name' => 'Kostum Putih',
            'slug' => 'kostum-putih',
            'category_id' => $category->id,
            'description' => 'Kostum untuk upacara.',
            'price_per_day' => 75000,
            'deposit' => 250000,
            'late_fee_per_day' => 15000,
            'is_published' => 1,
        ]);

        $product = Product::query()->where('slug', 'kostum-putih')->firstOrFail();

        $response->assertRedirect(route('admin.catalog.products.edit', $product));
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Kostum Putih',
            'price_per_day' => 75000,
            'is_published' => true,
        ]);

        $this->actingAs($owner)->get(route('admin.catalog.products.edit', $product))->assertOk()->assertSee('Gambar produk');
        $this->actingAs($owner)->get(route('admin.catalog.categories.edit', $category))->assertOk()->assertSee('Edit kategori');

        $update = $this->actingAs($owner)->put(route('admin.catalog.products.update', $product), [
            'name' => 'Kostum Putih Premium',
            'slug' => 'kostum-putih-premium',
            'category_id' => $category->id,
            'price_per_day' => 90000,
            'is_published' => 1,
        ]);

        $update->assertRedirect(route('admin.catalog.products.edit', $product));
        $this->assertSame('kostum-putih-premium', $product->fresh()->slug);

        $product->delete();

        $this->actingAs($owner)->post(route('admin.catalog.products.store'), [
            'name' => 'Produk Baru',
            'slug' => 'kostum-putih-premium',
            'category_id' => $category->id,
            'price_per_day' => 50000,
            'is_published' => 1,
        ])->assertSessionHasErrors('slug');

        // Slug kosong otomatis dibuat unik termasuk terhadap produk terhapus sementara.
        $this->actingAs($owner)->post(route('admin.catalog.products.store'), [
            'name' => 'Kostum Putih Premium',
            'slug' => '',
            'category_id' => $category->id,
            'price_per_day' => 50000,
            'is_published' => 0,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', ['slug' => 'kostum-putih-premium-2']);
    }

    public function test_staf_gudang_can_update_stock_but_cannot_manage_catalog(): void
    {
        $staff = $this->actor('staf_gudang');
        $product = $this->makeProduct();
        $variant = $this->makeVariant($product, ['stock_total' => 5]);

        $this->actingAs($staff)->get(route('admin.catalog.products.index'))->assertOk();
        $this->actingAs($staff)->get(route('admin.catalog.products.show', $product))->assertOk();
        $this->actingAs($staff)->get(route('admin.catalog.products.create'))->assertForbidden();
        $this->actingAs($staff)->post(route('admin.catalog.products.store'), [])->assertForbidden();

        $this->actingAs($staff)
            ->from(route('admin.catalog.products.show', $product))
            ->patch(route('admin.catalog.variants.stock.update', $variant), ['stock_total' => 8])
            ->assertRedirect(route('admin.catalog.products.show', $product));

        $this->assertSame(8, $variant->fresh()->stock_total);
    }

    public function test_pengurus_cannot_access_admin_catalog(): void
    {
        $pengurus = $this->actor('pengurus');
        $product = $this->makeProduct();
        $variant = $this->makeVariant($product);

        $this->actingAs($pengurus)->get(route('admin.catalog.products.index'))->assertForbidden();
        $this->actingAs($pengurus)->get(route('admin.catalog.products.show', $product))->assertForbidden();
        $this->actingAs($pengurus)->get(route('admin.catalog.categories.index'))->assertForbidden();
        $this->actingAs($pengurus)->patch(route('admin.catalog.variants.stock.update', $variant), ['stock_total' => 10])->assertForbidden();
    }

    public function test_variant_stock_cannot_be_lowered_below_future_booked_peak(): void
    {
        $owner = $this->actor('owner');
        $product = $this->makeProduct();
        $variant = $this->makeVariant($product, ['stock_total' => 5]);

        $this->makeBooking(
            $variant,
            2,
            now()->addDays(3),
            now()->addDays(4),
            'booked',
        );

        $this->actingAs($owner)
            ->from(route('admin.catalog.products.show', $product))
            ->patch(route('admin.catalog.variants.stock.update', $variant), ['stock_total' => 1])
            ->assertSessionHasErrors('stock_total');

        $this->assertSame(5, $variant->fresh()->stock_total);

        $this->actingAs($owner)
            ->put(route('admin.catalog.variants.update', $variant), [
                'size' => 'M',
                'color' => 'Standar',
                'sku' => $variant->sku,
                'stock_total' => 1,
                'is_active' => 1,
            ])
            ->assertSessionHasErrors('stock_total');

        $this->actingAs($owner)
            ->patch(route('admin.catalog.variants.stock.update', $variant), ['stock_total' => 2])
            ->assertSessionHasNoErrors();

        $this->assertSame(2, $variant->fresh()->stock_total);
    }

    public function test_variant_used_in_rental_is_deactivated_instead_of_deleted(): void
    {
        $owner = $this->actor('owner');
        $product = $this->makeProduct();
        $usedVariant = $this->makeVariant($product, ['sku' => 'USED-1']);
        $unusedVariant = $this->makeVariant($product, ['sku' => 'UNUSED-1']);

        $rental = $this->makeRental(['status' => 'draft']);
        $this->addRentalItem($rental, $usedVariant, 1);

        $this->actingAs($owner)
            ->delete(route('admin.catalog.variants.destroy', $usedVariant))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('product_variants', ['id' => $usedVariant->id, 'is_active' => false]);

        $this->actingAs($owner)
            ->delete(route('admin.catalog.variants.destroy', $unusedVariant))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('product_variants', ['id' => $unusedVariant->id]);
    }

    public function test_deleting_product_soft_deletes_and_permanently_removes_images(): void
    {
        Storage::fake('public_uploads');

        $owner = $this->actor('owner');
        $product = $this->makeProduct();
        $path = "products/{$product->id}/gambar.webp";
        $thumbPath = ImageService::thumbPath($path);

        Storage::disk('public_uploads')->put($path, 'medium-bytes');
        Storage::disk('public_uploads')->put($thumbPath, 'thumb-bytes');

        $image = $product->images()->create(['path' => $path, 'sort' => 1]);
        $product->update(['thumbnail_path' => $path]);

        $this->actingAs($owner)
            ->delete(route('admin.catalog.products.destroy', $product))
            ->assertRedirect(route('admin.catalog.products.index'));

        $trashed = Product::withTrashed()->findOrFail($product->id);
        $this->assertNotNull($trashed->deleted_at);
        $this->assertNull($trashed->thumbnail_path);
        $this->assertDatabaseMissing('product_images', ['id' => $image->id]);
        Storage::disk('public_uploads')->assertMissing([$path, $thumbPath]);
    }

    public function test_category_crud_and_delete_is_blocked_when_products_exist(): void
    {
        $owner = $this->actor('owner');

        $this->actingAs($owner)->post(route('admin.catalog.categories.store'), [
            'name' => 'Seragam Baru',
            'slug' => '',
            'type' => 'seragam',
            'sort' => 3,
            'is_active' => 1,
        ])->assertRedirect(route('admin.catalog.categories.index'));

        $category = Category::query()->where('name', 'Seragam Baru')->firstOrFail();
        $this->assertSame('seragam-baru', $category->slug);

        $this->makeProduct(['category_id' => $category->id]);

        $this->actingAs($owner)
            ->from(route('admin.catalog.categories.index'))
            ->delete(route('admin.catalog.categories.destroy', $category))
            ->assertSessionHasErrors('category');

        $this->assertDatabaseHas('categories', ['id' => $category->id]);

        $emptyCategory = $this->makeCategory(['name' => 'Kosong']);

        $this->actingAs($owner)
            ->delete(route('admin.catalog.categories.destroy', $emptyCategory))
            ->assertRedirect(route('admin.catalog.categories.index'));

        $this->assertDatabaseMissing('categories', ['id' => $emptyCategory->id]);
    }

    private function actor(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }
}
