<?php

use App\Http\Controllers\Admin\BookingRequestController;
use App\Http\Controllers\Admin\Catalog\CategoryController;
use App\Http\Controllers\Admin\Catalog\ProductController;
use App\Http\Controllers\Admin\Catalog\ProductImageController;
use App\Http\Controllers\Admin\Catalog\ProductVariantController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DepositController;
use App\Http\Controllers\Admin\Finance\CashAccountController;
use App\Http\Controllers\Admin\Finance\FinanceCategoryController;
use App\Http\Controllers\Admin\Finance\FinanceDashboardController;
use App\Http\Controllers\Admin\Finance\FinanceSettingController;
use App\Http\Controllers\Admin\Finance\TransactionAttachmentController;
use App\Http\Controllers\Admin\Finance\TransactionController;
use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\RentalController;
use App\Http\Controllers\Admin\RentalReturnController;
use App\Http\Controllers\Admin\ScheduleController;
use Illuminate\Support\Facades\Route;

Route::prefix('admin')
    ->name('admin.')
    ->middleware(['auth', 'active.user'])
    ->group(function () {
        Route::get('/', [DashboardController::class, 'index'])
            ->middleware('permission:dashboard.view')
            ->name('dashboard');

        Route::prefix('finance')->name('finance.')->group(function () {
            Route::get('/', [FinanceDashboardController::class, 'index'])
                ->middleware('permission:finance.dashboard.view')
                ->name('dashboard');

            Route::prefix('accounts')->name('accounts.')->group(function () {
                Route::get('/', [CashAccountController::class, 'index'])
                    ->middleware('permission:cashaccount.manage|transaction.view')
                    ->name('index');
                Route::get('create', [CashAccountController::class, 'create'])
                    ->middleware('permission:cashaccount.manage')
                    ->name('create');
                Route::post('/', [CashAccountController::class, 'store'])
                    ->middleware('permission:cashaccount.manage')
                    ->name('store');
                Route::get('{cashAccount}/edit', [CashAccountController::class, 'edit'])
                    ->middleware('permission:cashaccount.manage')
                    ->name('edit');
                Route::put('{cashAccount}', [CashAccountController::class, 'update'])
                    ->middleware('permission:cashaccount.manage')
                    ->name('update');
                Route::delete('{cashAccount}', [CashAccountController::class, 'destroy'])
                    ->middleware('permission:cashaccount.manage')
                    ->name('destroy');
            });

            Route::prefix('categories')->name('categories.')->group(function () {
                Route::get('/', [FinanceCategoryController::class, 'index'])
                    ->middleware('permission:transaction.view|transaction.manage')
                    ->name('index');
                Route::get('create', [FinanceCategoryController::class, 'create'])
                    ->middleware('permission:transaction.manage')
                    ->name('create');
                Route::post('/', [FinanceCategoryController::class, 'store'])
                    ->middleware('permission:transaction.manage')
                    ->name('store');
                Route::get('{category}/edit', [FinanceCategoryController::class, 'edit'])
                    ->middleware('permission:transaction.manage')
                    ->name('edit');
                Route::put('{category}', [FinanceCategoryController::class, 'update'])
                    ->middleware('permission:transaction.manage')
                    ->name('update');
                Route::delete('{category}', [FinanceCategoryController::class, 'destroy'])
                    ->middleware('permission:transaction.manage')
                    ->name('destroy');
            });

            Route::prefix('transactions')->name('transactions.')->group(function () {
                Route::get('/', [TransactionController::class, 'index'])
                    ->middleware('permission:transaction.view')
                    ->name('index');
                Route::get('create', [TransactionController::class, 'create'])
                    ->middleware('permission:transaction.manage')
                    ->name('create');
                Route::post('/', [TransactionController::class, 'store'])
                    ->middleware('permission:transaction.manage')
                    ->name('store');
                Route::get('{transaction}', [TransactionController::class, 'show'])
                    ->middleware('permission:transaction.view')
                    ->name('show');
                Route::get('{transaction}/edit', [TransactionController::class, 'edit'])
                    ->middleware('permission:transaction.manage')
                    ->name('edit');
                Route::put('{transaction}', [TransactionController::class, 'update'])
                    ->middleware('permission:transaction.manage')
                    ->name('update');
                Route::post('{transaction}/void', [TransactionController::class, 'void'])
                    ->middleware('permission:transaction.manage')
                    ->name('void');
                Route::post('{transaction}/attachments', [TransactionController::class, 'storeAttachments'])
                    ->middleware('permission:transaction.manage')
                    ->name('attachments.store');
                Route::delete('{transaction}/attachments/{attachment}', [TransactionController::class, 'destroyAttachment'])
                    ->middleware('permission:transaction.manage')
                    ->name('attachments.destroy');
            });

            Route::get('attachments/{attachment}', [TransactionAttachmentController::class, 'show'])
                ->middleware('permission:transaction.view|payment.manage')
                ->name('attachments.show');

            Route::get('settings', [FinanceSettingController::class, 'edit'])
                ->middleware('permission:settings.manage')
                ->name('settings.edit');
            Route::put('settings', [FinanceSettingController::class, 'update'])
                ->middleware('permission:settings.manage')
                ->name('settings.update');
        });

        Route::prefix('customers')->name('customers.')->group(function () {
            Route::get('/', [CustomerController::class, 'index'])
                ->middleware('permission:customer.view')
                ->name('index');
            Route::get('create', [CustomerController::class, 'create'])
                ->middleware('permission:customer.manage')
                ->name('create');
            Route::post('/', [CustomerController::class, 'store'])
                ->middleware('permission:customer.manage')
                ->name('store');
            Route::get('{customer}', [CustomerController::class, 'show'])
                ->middleware('permission:customer.view')
                ->name('show');
            Route::get('{customer}/edit', [CustomerController::class, 'edit'])
                ->middleware('permission:customer.manage')
                ->name('edit');
            Route::put('{customer}', [CustomerController::class, 'update'])
                ->middleware('permission:customer.manage')
                ->name('update');
            Route::delete('{customer}', [CustomerController::class, 'destroy'])
                ->middleware('permission:customer.manage')
                ->name('destroy');
        });

        Route::prefix('rentals')->name('rentals.')->group(function () {
            Route::get('/', [RentalController::class, 'index'])
                ->middleware('permission:rental.view')
                ->name('index');
            Route::get('availability', [RentalController::class, 'availability'])
                ->middleware('permission:rental.manage')
                ->name('availability');
            Route::get('create', [RentalController::class, 'create'])
                ->middleware('permission:rental.manage')
                ->name('create');
            Route::post('/', [RentalController::class, 'store'])
                ->middleware('permission:rental.manage')
                ->name('store');
            Route::get('{rental}', [RentalController::class, 'show'])
                ->middleware('permission:rental.view')
                ->name('show');
            Route::get('{rental}/edit', [RentalController::class, 'edit'])
                ->middleware('permission:rental.manage')
                ->name('edit');
            Route::put('{rental}', [RentalController::class, 'update'])
                ->middleware('permission:rental.manage')
                ->name('update');
            Route::patch('{rental}/members', [RentalController::class, 'updateMembers'])
                ->middleware('permission:rental.manage')
                ->name('members.update');
            Route::delete('{rental}', [RentalController::class, 'destroy'])
                ->middleware('permission:rental.manage')
                ->name('destroy');
            Route::post('{rental}/book', [RentalController::class, 'book'])
                ->middleware('permission:rental.manage')
                ->name('book');
            Route::post('{rental}/pick-up', [RentalController::class, 'pickUp'])
                ->middleware('permission:rental.status.update')
                ->name('pick-up');
            Route::post('{rental}/complete', [RentalController::class, 'complete'])
                ->middleware('permission:rental.status.update')
                ->name('complete');
            Route::post('{rental}/cancel', [RentalController::class, 'cancel'])
                ->middleware('permission:rental.manage')
                ->name('cancel');
            Route::get('{rental}/return', [RentalReturnController::class, 'create'])
                ->middleware('permission:return.manage')
                ->name('return.create');
            Route::post('{rental}/return', [RentalReturnController::class, 'store'])
                ->middleware('permission:return.manage')
                ->name('return.store');
            Route::post('{rental}/deposits/receive', [DepositController::class, 'receive'])
                ->middleware('permission:payment.manage')
                ->name('deposits.receive');
            Route::post('{rental}/deposits/refund', [DepositController::class, 'refund'])
                ->middleware('permission:payment.manage')
                ->name('deposits.refund');
            Route::post('{rental}/deposits/apply', [DepositController::class, 'apply'])
                ->middleware('permission:payment.manage')
                ->name('deposits.apply');
        });

        Route::prefix('invoices')->name('invoices.')->group(function () {
            Route::get('/', [InvoiceController::class, 'index'])
                ->middleware('permission:invoice.view')
                ->name('index');
            Route::get('{invoice}/pdf', [InvoiceController::class, 'pdf'])
                ->middleware('permission:invoice.view')
                ->name('pdf');
            Route::post('{invoice}/payments', [PaymentController::class, 'store'])
                ->middleware('permission:payment.manage')
                ->name('payments.store');
        });

        Route::prefix('payments')->name('payments.')->group(function () {
            Route::get('{payment}/receipt', [PaymentController::class, 'receipt'])
                ->middleware('permission:invoice.view|payment.manage')
                ->name('receipt');
            Route::post('{payment}/void', [PaymentController::class, 'void'])
                ->middleware('permission:payment.manage')
                ->name('void');
            Route::get('{payment}/proof', [PaymentController::class, 'proof'])
                ->middleware('permission:payment.manage|transaction.view')
                ->name('proof');
        });

        Route::get('deposits/{deposit}/proof', [DepositController::class, 'proof'])
            ->middleware('permission:payment.manage|transaction.view')
            ->name('deposits.proof');

        Route::prefix('schedule')->name('schedule.')->group(function () {
            Route::get('/', [ScheduleController::class, 'index'])
                ->middleware('permission:rental.schedule.view')
                ->name('index');
            Route::get('{rental}', [ScheduleController::class, 'show'])
                ->middleware('permission:rental.schedule.view')
                ->whereNumber('rental')
                ->name('show');
        });

        Route::prefix('booking-requests')->name('booking-requests.')->group(function () {
            Route::get('/', [BookingRequestController::class, 'index'])
                ->middleware('permission:booking_request.manage')
                ->name('index');
            Route::patch('{bookingRequest}/status', [BookingRequestController::class, 'updateStatus'])
                ->middleware('permission:booking_request.manage')
                ->name('status.update');
            Route::get('{bookingRequest}/convert', [BookingRequestController::class, 'convertForm'])
                ->middleware('permission:booking_request.manage')
                ->name('convert.create');
            Route::post('{bookingRequest}/convert', [BookingRequestController::class, 'convert'])
                ->middleware('permission:booking_request.manage')
                ->name('convert.store');
        });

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
