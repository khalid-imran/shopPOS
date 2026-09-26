<?php

use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\ShopController as AdminShopController;
use App\Http\Controllers\ServiceWorkerController;
use Illuminate\Support\Facades\Route;

Route::get('/sw.js', ServiceWorkerController::class);

Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest:admin')->group(function () {
        Route::get('/login', [AdminAuthController::class, 'show'])->name('login');
        Route::post('/login', [AdminAuthController::class, 'login'])->middleware('throttle:login');
    });

    Route::middleware('auth:admin')->group(function () {
        Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');
        Route::get('/', AdminDashboardController::class)->name('dashboard');
        Route::get('/shops', [AdminShopController::class, 'index'])->name('shops.index');
        Route::get('/shops/create', [AdminShopController::class, 'create'])->name('shops.create');
        Route::post('/shops', [AdminShopController::class, 'store'])->name('shops.store');
        Route::get('/shops/{shop}', [AdminShopController::class, 'show'])->name('shops.show');
        Route::put('/shops/{shop}', [AdminShopController::class, 'update'])->name('shops.update');
        Route::post('/shops/{shop}/toggle', [AdminShopController::class, 'toggleStatus'])->name('shops.toggle');
        Route::post('/shops/{shop}/password', [AdminShopController::class, 'resetPassword'])->name('shops.password');
        Route::post('/shops/{shop}/demo-catalog', [AdminShopController::class, 'demoCatalog'])->name('shops.demo');
    });
});

// Everything else is the Vue PWA.
Route::view('/{any?}', 'app')->where('any', '^(?!api|admin|storage|build|sanctum|up|sw\.js).*$');
