<?php

use App\Http\Controllers\Admin\Catalog\CategoryController;
use App\Http\Controllers\Admin\Catalog\ProductController;
use App\Http\Controllers\Admin\Catalog\ProductImageController;
use App\Http\Controllers\Admin\Catalog\ProductVariantController;
use App\Http\Controllers\Admin\DashboardController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'active.user'])
    ->group(function () {
        Route::get('/', [DashboardController::class, 'index'])
            ->middleware('permission:dashboard.view')
            ->name('dashboard');

        Route::prefix('catalog')->name('catalog.')->group(function () {
            Route::get('categories', [CategoryController::class, 'index'])
                ->middleware('permission:catalog.view')
                ->name('categories.index');
            Route::get('categories/create', [CategoryController::class, 'create'])
                ->middleware('permission:catalog.manage')
                ->name('categories.create');
            Route::post('categories', [CategoryController::class, 'store'])
                ->middleware('permission:catalog.manage')
                ->name('categories.store');
            Route::get('categories/{category}/edit', [CategoryController::class, 'edit'])
                ->middleware('permission:catalog.manage')
                ->name('categories.edit');
            Route::put('categories/{category}', [CategoryController::class, 'update'])
                ->middleware('permission:catalog.manage')
                ->name('categories.update');
            Route::delete('categories/{category}', [CategoryController::class, 'destroy'])
                ->middleware('permission:catalog.manage')
                ->name('categories.destroy');

            Route::get('products', [ProductController::class, 'index'])
                ->middleware('permission:catalog.view')
                ->name('products.index');
            Route::get('products/create', [ProductController::class, 'create'])
                ->middleware('permission:catalog.manage')
                ->name('products.create');
            Route::post('products', [ProductController::class, 'store'])
                ->middleware('permission:catalog.manage')
                ->name('products.store');
            Route::get('products/{product}', [ProductController::class, 'show'])
                ->middleware('permission:catalog.view')
                ->name('products.show');
            Route::get('products/{product}/edit', [ProductController::class, 'edit'])
                ->middleware('permission:catalog.manage')
                ->name('products.edit');
            Route::put('products/{product}', [ProductController::class, 'update'])
                ->middleware('permission:catalog.manage')
                ->name('products.update');
            Route::delete('products/{product}', [ProductController::class, 'destroy'])
                ->middleware('permission:catalog.manage')
                ->name('products.destroy');

            Route::post('products/{product}/images', [ProductImageController::class, 'store'])
                ->middleware('permission:catalog.manage')
                ->name('products.images.store');
            Route::patch('products/{product}/images/{image}/sort', [ProductImageController::class, 'updateSort'])
                ->middleware('permission:catalog.manage')
                ->name('products.images.sort');
            Route::delete('products/{product}/images/{image}', [ProductImageController::class, 'destroy'])
                ->middleware('permission:catalog.manage')
                ->name('products.images.destroy');

            Route::post('products/{product}/variants', [ProductVariantController::class, 'store'])
                ->middleware('permission:catalog.manage')
                ->name('products.variants.store');
            Route::put('variants/{variant}', [ProductVariantController::class, 'update'])
                ->middleware('permission:catalog.manage')
                ->name('variants.update');
            Route::delete('variants/{variant}', [ProductVariantController::class, 'destroy'])
                ->middleware('permission:catalog.manage')
                ->name('variants.destroy');
            Route::patch('variants/{variant}/stock', [ProductVariantController::class, 'updateStock'])
                ->middleware('permission:catalog.stock.manage')
                ->name('variants.stock.update');
        });
    });
