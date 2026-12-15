<?php

use App\Http\Controllers\Api\ProductAvailabilityController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Publik
|--------------------------------------------------------------------------
|
| Hanya data agregat ketersediaan stok; tidak pernah membocorkan data
| pelanggan, nominal, atau detail penyewaan.
|
*/

Route::get('/products/{slug}/availability', [ProductAvailabilityController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('api.products.availability');
