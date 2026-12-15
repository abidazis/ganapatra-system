<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Web\BookingRequestController;
use App\Http\Controllers\Web\LandingController;
use App\Http\Controllers\Web\SitemapController;
use Illuminate\Support\Facades\Route;

Route::get('/', [LandingController::class, 'home'])->name('landing.home');
Route::get('/penyewaan', [LandingController::class, 'catalog'])->name('landing.catalog');
Route::get('/penyewaan/{product:slug}', [LandingController::class, 'product'])->name('landing.product');

Route::post('/ajuan-sewa', [BookingRequestController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('landing.booking-request.store');

Route::get('/sitemap.xml', [SitemapController::class, 'sitemap'])->name('landing.sitemap');
Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('landing.robots');

Route::middleware(['auth', 'active.user'])->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
});

require __DIR__.'/auth.php';
