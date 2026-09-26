<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\ProductTransferController;
use App\Http\Controllers\Api\ReturnController;
use App\Http\Controllers\Api\SaleController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\StockController;
use App\Http\Controllers\Api\TaxonomyController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware(['auth:sanctum', 'shop'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    Route::put('/settings/shop', [SettingsController::class, 'updateShop']);
    Route::post('/settings/shop/logo', [SettingsController::class, 'uploadLogo']);
    Route::delete('/settings/shop/logo', [SettingsController::class, 'deleteLogo']);
    Route::put('/settings/invoice', [SettingsController::class, 'updateInvoice']);
    Route::put('/settings/account', [SettingsController::class, 'updateAccount']);
    Route::put('/settings/password', [SettingsController::class, 'updatePassword']);

    Route::get('/dashboard', DashboardController::class);

    Route::get('/{type}', [TaxonomyController::class, 'index'])->whereIn('type', ['categories', 'brands']);
    Route::post('/{type}', [TaxonomyController::class, 'store'])->whereIn('type', ['categories', 'brands']);
    Route::put('/{type}/{id}', [TaxonomyController::class, 'update'])->whereIn('type', ['categories', 'brands'])->whereNumber('id');
    Route::delete('/{type}/{id}', [TaxonomyController::class, 'destroy'])->whereIn('type', ['categories', 'brands'])->whereNumber('id');

    Route::get('/pos/catalog', [ProductController::class, 'catalog']);
    Route::get('/products/lookup', [ProductController::class, 'lookup']);
    Route::get('/products/codes', [ProductController::class, 'codes']);
    Route::get('/products/export', [ProductTransferController::class, 'export']);
    Route::get('/products/import-template', [ProductTransferController::class, 'template']);
    Route::post('/products/import', [ProductTransferController::class, 'import']);
    Route::post('/products/bulk-status', [ProductController::class, 'bulkStatus']);
    Route::get('/products', [ProductController::class, 'index']);
    Route::post('/products', [ProductController::class, 'store']);
    Route::get('/products/{product}', [ProductController::class, 'show']);
    Route::put('/products/{product}', [ProductController::class, 'update']);
    Route::delete('/products/{product}', [ProductController::class, 'destroy']);
    Route::post('/products/{product}/images', [ProductController::class, 'addImages']);
    Route::put('/products/{product}/images/order', [ProductController::class, 'reorderImages']);
    Route::delete('/products/{product}/images/{image}', [ProductController::class, 'deleteImage']);

    Route::post('/stock/restock', [StockController::class, 'restock']);
    Route::post('/stock/adjust', [StockController::class, 'adjust']);
    Route::get('/stock/issues', [ProductController::class, 'stockIssues']);

    Route::get('/sales', [SaleController::class, 'index']);
    Route::get('/sales/find', [SaleController::class, 'find']);
    Route::get('/sales/recent', [SaleController::class, 'recent']);
    Route::post('/sales', [SaleController::class, 'store']);
    Route::get('/sales/{sale}', [SaleController::class, 'show']);

    Route::get('/returns', [ReturnController::class, 'index']);
    Route::post('/returns', [ReturnController::class, 'store']);
    Route::get('/returns/{return}', [ReturnController::class, 'show']);
});
