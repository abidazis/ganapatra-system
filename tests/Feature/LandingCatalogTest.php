<?php

namespace Tests\Feature;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class LandingCatalogTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    public function test_home_shows_content_and_can_be_overridden_by_settings(): void
    {
        $product = $this->makeProduct(['name' => 'Kostum Unggulan']);

        Setting::set('landing.hero_title', 'Judul Hero Kustom');
        Setting::set('landing.testimonials', [
            ['name' => 'Narator Uji', 'role' => 'Klien', 'quote' => 'Kutipan unik dari pengguna.'],
        ]);
        Setting::set('landing.faq', [
            ['question' => 'Pertanyaan unik?', 'answer' => 'Jawaban unik.'],
        ]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Judul Hero Kustom');
        $response->assertSee('Kutipan unik dari pengguna.');
        $response->assertSee('Pertanyaan unik?');
        $response->assertSee('Kostum Unggulan');
        $response->assertSee('Penyewaan Atribut Paskibra');
        $response->assertSee('Tentang Ganapatra');
        $response->assertSee('Galeri');
        $response->assertSee('Kontak');
    }

    public function test_catalog_only_shows_published_products_and_supports_filters(): void
    {
        $kostum = $this->makeCategory(['name' => 'Kostum', 'slug' => 'kostum']);
        $seragam = $this->makeCategory(['name' => 'Seragam', 'slug' => 'seragam']);

        $this->makeProduct(['name' => 'Kostum Paskibra A', 'category_id' => $kostum->id, 'is_published' => true]);
        $this->makeProduct(['name' => 'Seragam Pramuka B', 'category_id' => $seragam->id, 'is_published' => true]);
        $this->makeProduct(['name' => 'Produk Draft Rahasia', 'category_id' => $kostum->id, 'is_published' => false]);

        $all = $this->get(route('landing.catalog'));
        $all->assertOk();
        $all->assertSee('Kostum Paskibra A');
        $all->assertSee('Seragam Pramuka B');
        $all->assertDontSee('Produk Draft Rahasia');

        $search = $this->get(route('landing.catalog', ['q' => 'Pramuka']));
        $search->assertOk();
        $search->assertSee('Seragam Pramuka B');
        $search->assertDontSee('Kostum Paskibra A');

        $filtered = $this->get(route('landing.catalog', ['category' => 'kostum']));
        $filtered->assertOk();
        $filtered->assertSee('Kostum Paskibra A');
        $filtered->assertDontSee('Seragam Pramuka B');
    }

    public function test_catalog_paginates_twelve_products_per_page(): void
    {
        $category = $this->makeCategory();

        for ($index = 1; $index <= 13; $index++) {
            $this->makeProduct([
                'name' => sprintf('Produk Halaman %02d', $index),
                'category_id' => $category->id,
            ]);
        }

        $pageOne = $this->get(route('landing.catalog'));
        $pageOne->assertOk();
        $this->assertSame(12, $pageOne->viewData('products')->count());
        $this->assertSame(13, $pageOne->viewData('products')->total());

        $pageTwo = $this->get(route('landing.catalog', ['page' => 2]));
        $pageTwo->assertOk();
        $this->assertSame(1, $pageTwo->viewData('products')->count());
    }

    public function test_catalog_date_filter_uses_per_day_minimum_stock(): void
    {
        Setting::set('rental.buffer_days', 0);
        Setting::set('rental.default_lead_days', 0);
        Setting::set('rental.default_return_days', 0);

        $available = $this->makeProduct(['name' => 'Produk Tersedia Rentang']);
        $availableVariant = $this->makeVariant($available, ['stock_total' => 2]);

        $start = CarbonImmutable::today()->addDays(2);
        $end = CarbonImmutable::today()->addDays(4);

        $this->makeBooking($availableVariant, 1, $start, $start);
        $this->makeBooking($availableVariant, 1, $end, $end);

        $full = $this->makeProduct(['name' => 'Produk Penuh Rentang']);
        $fullVariant = $this->makeVariant($full, ['stock_total' => 1]);
        $this->makeBooking($fullVariant, 1, $start->addDay(), $end);

        $response = $this->get(route('landing.catalog', [
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
        ]));

        $response->assertOk();
        $response->assertSee('Produk Tersedia Rentang');
        $response->assertDontSee('Produk Penuh Rentang');
        $this->assertTrue($response->viewData('dateFilterApplied'));
    }

    public function test_catalog_date_filter_applies_buffer_only_after_return_date(): void
    {
        Setting::set('rental.buffer_days', 1);
        Setting::set('rental.default_lead_days', 0);
        Setting::set('rental.default_return_days', 0);

        $product = $this->makeProduct(['name' => 'Produk Buffer Katalog']);
        $variant = $this->makeVariant($product, ['stock_total' => 1]);

        $today = CarbonImmutable::today();
        $this->makeBooking($variant, 1, $today->addDays(2), $today->addDays(2));

        // Buffer sesudah tanggal selesai: hari +3 diblokir.
        $after = $this->get(route('landing.catalog', [
            'start_date' => $today->addDays(3)->toDateString(),
            'end_date' => $today->addDays(3)->toDateString(),
        ]));
        $after->assertOk();
        $after->assertDontSee('Produk Buffer Katalog');

        // Tidak ada buffer sebelum tanggal mulai sewa: acara hari ini (jendela today..today+1)
        // tidak bentrok dengan sewa yang mulai today+2.
        $before = $this->get(route('landing.catalog', [
            'start_date' => $today->toDateString(),
            'end_date' => $today->toDateString(),
        ]));
        $before->assertOk();
        $before->assertSee('Produk Buffer Katalog');
    }

    public function test_catalog_validates_date_filter_range(): void
    {
        $this->from(route('landing.catalog'))
            ->get(route('landing.catalog', [
                'start_date' => '2027-01-10',
                'end_date' => '2027-01-05',
            ]))
            ->assertSessionHasErrors('end_date');
    }

    public function test_product_detail_and_availability_api_return_aggregate_data(): void
    {
        $product = $this->makeProduct(['name' => 'Kostum Detail Uji']);
        $variant = $this->makeVariant($product, ['stock_total' => 2, 'size' => 'L', 'sku' => 'DETAIL-L']);

        $today = CarbonImmutable::today();
        $rental = $this->makeBooking($variant, 1, $today, $today);
        $this->makeCustomer(); // pelanggan lain agar tidak ikut terpakai

        $detail = $this->get(route('landing.product', $product->slug));
        $detail->assertOk();
        $detail->assertSee('Kostum Detail Uji');
        $detail->assertSee('DETAIL-L');
        $detail->assertSee('Ketersediaan untuk tanggal acara');
        $detail->assertSee('Barang dikirim sekitar H-4 dan dikembalikan maksimal H+2 setelah acara.');
        $detail->assertSee('Ajukan penyewaan Kostum Detail Uji');

        $month = $today->format('Y-m');
        $monthResponse = $this->getJson(route('api.products.availability', $product->slug).'?month='.$month);

        $monthResponse->assertOk();
        $monthResponse->assertJsonPath('month', $month);
        $monthResponse->assertJsonPath('total_stock', 2);
        $this->assertCount($today->daysInMonth, $monthResponse->json('days'));

        $todayData = collect($monthResponse->json('days'))->firstWhere('date', $today->toDateString());
        $this->assertSame('limited', $todayData['status']);
        $this->assertSame(1, $todayData['remaining']);

        $rawJson = $monthResponse->getContent();
        $this->assertStringNotContainsString('Pelanggan Uji', $rawJson);
        $this->assertStringNotContainsString($rental->code, $rawJson);
        $this->assertStringNotContainsString('081234567890', $rawJson);

        $rangeResponse = $this->getJson(route('api.products.availability', $product->slug).'?start='.$today->toDateString().'&end='.$today->toDateString());
        $rangeResponse->assertOk();
        $rangeResponse->assertJsonPath('basis', 'event_dates');
        $rangeResponse->assertJsonPath('product.slug', $product->slug);
        $rangeResponse->assertJsonPath('variants.0.id', $variant->id);
        $rangeResponse->assertJsonPath('variants.0.sku', 'DETAIL-L');
        $rangeResponse->assertJsonPath('variants.0.stock_total', 2);
        $rangeResponse->assertJsonPath('variants.0.available', 1);
    }

    public function test_availability_api_validation_and_unpublished_products_return_errors(): void
    {
        $product = $this->makeProduct();
        $this->makeVariant($product, ['stock_total' => 1]);
        $draft = $this->makeProduct(['is_published' => false]);

        $this->getJson(route('api.products.availability', $product->slug))->assertStatus(422);
        $this->getJson(route('api.products.availability', $product->slug).'?month=2026-13')->assertStatus(422)->assertJsonValidationErrors('month');
        $this->getJson(route('api.products.availability', $product->slug).'?start=2027-01-10&end=2027-01-05')
            ->assertStatus(422)
            ->assertJsonValidationErrors('end');
        $this->getJson(route('api.products.availability', $draft->slug).'?month=2026-12')->assertNotFound();
        $this->get(route('landing.product', $draft->slug))->assertNotFound();
    }

    public function test_sitemap_and_robots_are_served(): void
    {
        $product = $this->makeProduct(['slug' => 'produk-sitemap']);

        $sitemap = $this->get(route('landing.sitemap'));
        $sitemap->assertOk();
        $this->assertStringContainsString('application/xml', (string) $sitemap->headers->get('Content-Type'));
        $sitemap->assertSee(route('landing.product', $product->slug));
        $sitemap->assertSee(route('landing.catalog'));

        $robots = $this->get(route('landing.robots'));
        $robots->assertOk();
        $this->assertStringContainsString('text/plain', (string) $robots->headers->get('Content-Type'));
        $robots->assertSee('Disallow: /admin');
        $robots->assertSee('Sitemap: '.route('landing.sitemap'));
    }
}
