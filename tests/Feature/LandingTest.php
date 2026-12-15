<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingTest extends TestCase
{
    use RefreshDatabase;

    public function test_landing_page_is_accessible_to_guests(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('Ganapatra');
        $response->assertSee('Penyewaan Atribut Paskibra');
    }
}
