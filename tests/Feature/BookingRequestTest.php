<?php

namespace Tests\Feature;

use App\Models\BookingRequest;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class BookingRequestTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    public function test_booking_request_is_stored_with_sanitized_phone_and_truncated_metadata(): void
    {
        $product = $this->makeProduct(['name' => 'Kostum Ajuan']);

        $start = CarbonImmutable::today()->addDay()->toDateString();
        $end = CarbonImmutable::today()->addDays(2)->toDateString();

        $response = $this->from(route('landing.product', $product->slug))
            ->withHeader('User-Agent', str_repeat('A', 700))
            ->post(route('landing.booking-request.store'), [
                'website' => '',
                'name' => 'Budi Santoso',
                'phone' => '+62 (812) 3456-7890 ext',
                'email' => 'budi@example.com',
                'product_id' => $product->id,
                'start_date' => $start,
                'end_date' => $end,
                'qty_note' => '2 pcs ukuran M',
                'message' => 'Mohon informasi total biaya.',
            ]);

        $response->assertRedirect(route('landing.product', $product->slug));
        $response->assertSessionHas('success');

        $booking = BookingRequest::query()->firstOrFail();

        $this->assertSame('Budi Santoso', $booking->name);
        $this->assertSame('+62 812 3456-7890', $booking->phone);
        $this->assertSame('new', $booking->status->value);
        $this->assertSame($product->id, $booking->product_id);
        $this->assertSame($start, $booking->start_date->toDateString());
        $this->assertSame($end, $booking->end_date->toDateString());
        $this->assertSame(500, mb_strlen((string) $booking->user_agent));
        $this->assertLessThanOrEqual(45, strlen((string) $booking->ip));
    }

    public function test_honeypot_and_validation_rules_reject_invalid_submissions(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);

        $product = $this->makeProduct();
        $draft = $this->makeProduct(['is_published' => false]);

        $validPayload = [
            'name' => 'Pemohon Uji',
            'phone' => '081234567890',
            'product_id' => $product->id,
            'start_date' => CarbonImmutable::today()->addDay()->toDateString(),
            'end_date' => CarbonImmutable::today()->addDays(2)->toDateString(),
        ];

        $this->from(route('landing.catalog'))
            ->post(route('landing.booking-request.store'), array_merge($validPayload, ['website' => 'http://spam.example']))
            ->assertSessionHasErrors('website');

        $this->from(route('landing.catalog'))
            ->post(route('landing.booking-request.store'), array_merge($validPayload, ['name' => str_repeat('N', 101)]))
            ->assertSessionHasErrors('name');

        $this->from(route('landing.catalog'))
            ->post(route('landing.booking-request.store'), array_merge($validPayload, ['phone' => 'hanya huruf']))
            ->assertSessionHasErrors('phone');

        $this->from(route('landing.catalog'))
            ->post(route('landing.booking-request.store'), array_merge($validPayload, ['message' => str_repeat('M', 1001)]))
            ->assertSessionHasErrors('message');

        $this->from(route('landing.catalog'))
            ->post(route('landing.booking-request.store'), array_merge($validPayload, [
                'start_date' => CarbonImmutable::today()->subDay()->toDateString(),
            ]))
            ->assertSessionHasErrors('start_date');

        $this->from(route('landing.catalog'))
            ->post(route('landing.booking-request.store'), array_merge($validPayload, [
                'start_date' => CarbonImmutable::today()->addDays(5)->toDateString(),
                'end_date' => CarbonImmutable::today()->addDays(4)->toDateString(),
            ]))
            ->assertSessionHasErrors('end_date');

        $this->from(route('landing.catalog'))
            ->post(route('landing.booking-request.store'), array_merge($validPayload, ['product_id' => $draft->id]))
            ->assertSessionHasErrors('product_id');

        $this->assertDatabaseCount('booking_requests', 0);
    }

    public function test_booking_request_endpoint_is_throttled(): void
    {
        $product = $this->makeProduct();

        $payload = [
            'name' => 'Pemohon Throttle',
            'phone' => '081234567890',
            'product_id' => $product->id,
            'start_date' => CarbonImmutable::today()->addDay()->toDateString(),
            'end_date' => CarbonImmutable::today()->addDays(2)->toDateString(),
        ];

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->from(route('landing.product', $product->slug))
                ->post(route('landing.booking-request.store'), $payload)
                ->assertRedirect(route('landing.product', $product->slug));
        }

        $this->from(route('landing.product', $product->slug))
            ->post(route('landing.booking-request.store'), $payload)
            ->assertStatus(429);

        $this->assertDatabaseCount('booking_requests', 5);
    }
}
