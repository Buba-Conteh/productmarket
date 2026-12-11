<?php

use App\Http\Controllers\Product\BrandProductFulfillmentController;
use App\Http\Controllers\Product\CreatorProductFulfillmentController;
use App\Http\Middleware\EnsureOnboardingComplete;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Product Fulfillment Routes
|--------------------------------------------------------------------------
|
| Brand-shipped product samples: creators request a product, the brand
| ships it, the creator confirms receipt, then makes content.
|
*/

// Creator: request a product from a campaign
Route::middleware(['auth', 'verified', EnsureOnboardingComplete::class, 'role:creator'])
    ->group(function () {
        Route::post('/discover/{campaign}/product', [CreatorProductFulfillmentController::class, 'store'])
            ->name('products.creator.store');

        Route::get('/products/{fulfillment}', [CreatorProductFulfillmentController::class, 'show'])
            ->name('products.creator.show');

        Route::put('/products/{fulfillment}/address', [CreatorProductFulfillmentController::class, 'saveAddress'])
            ->name('products.creator.address');

        Route::post('/products/{fulfillment}/received', [CreatorProductFulfillmentController::class, 'confirmReceipt'])
            ->name('products.creator.received');

        Route::post('/products/{fulfillment}/problem', [CreatorProductFulfillmentController::class, 'reportProblem'])
            ->name('products.creator.problem');

        Route::post('/products/{fulfillment}/cancel', [CreatorProductFulfillmentController::class, 'cancel'])
            ->name('products.creator.cancel');
    });

// Brand: manage product shipments for a campaign
Route::middleware(['auth', 'verified', EnsureOnboardingComplete::class, 'role:brand'])
    ->prefix('campaigns/{campaign}/products')
    ->group(function () {
        Route::get('/', [BrandProductFulfillmentController::class, 'index'])
            ->name('products.brand.index');

        Route::get('/{fulfillment}', [BrandProductFulfillmentController::class, 'show'])
            ->name('products.brand.show');

        Route::post('/{fulfillment}/approve', [BrandProductFulfillmentController::class, 'approve'])
            ->name('products.brand.approve');

        Route::post('/{fulfillment}/reject', [BrandProductFulfillmentController::class, 'reject'])
            ->name('products.brand.reject');

        Route::post('/{fulfillment}/ship', [BrandProductFulfillmentController::class, 'ship'])
            ->name('products.brand.ship');

        Route::post('/{fulfillment}/resolve-problem', [BrandProductFulfillmentController::class, 'resolveProblem'])
            ->name('products.brand.resolve-problem');

        Route::post('/{fulfillment}/accept-content', [BrandProductFulfillmentController::class, 'acceptContent'])
            ->name('products.brand.accept-content');

        Route::post('/{fulfillment}/cancel', [BrandProductFulfillmentController::class, 'cancel'])
            ->name('products.brand.cancel');

        Route::post('/{fulfillment}/extend', [BrandProductFulfillmentController::class, 'extend'])
            ->name('products.brand.extend');
    });
