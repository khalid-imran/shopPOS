<?php

use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\LeadController as AdminLeadController;
use App\Http\Controllers\Admin\ShopController as AdminShopController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\ServiceWorkerController;
use Illuminate\Support\Facades\Route;

/*
| /        public landing page (pricing, install, enquiry, live demo)
| /shop    the shop owner portal — the Vue PWA
| /admin   the operator panel
*/

Route::get('/sw.js', ServiceWorkerController::class);

Route::get('/', [LandingController::class, 'index'])->name('landing');
Route::post('/enquiry', [LandingController::class, 'enquiry'])->middleware('throttle:enquiries')->name('enquiry');
Route::post('/demo', [LandingController::class, 'demo'])->middleware('throttle:login')->name('demo');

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

        Route::get('/leads', [AdminLeadController::class, 'index'])->name('leads.index');
        Route::get('/leads/{lead}', [AdminLeadController::class, 'show'])->name('leads.show');
        Route::put('/leads/{lead}', [AdminLeadController::class, 'update'])->name('leads.update');
        Route::post('/leads/{lead}/convert', [AdminLeadController::class, 'convert'])->name('leads.convert');
    });
});

// The shop portal (Vue PWA). Every path under /shop serves the same app shell.
Route::view('/shop/{any?}', 'app')->where('any', '.*')->name('shop');

// Paths from before the portal moved under /shop (bookmarks, old installs).
Route::get('/{legacy}', fn (string $legacy) => redirect('/shop/'.$legacy, 301))
    ->where('legacy', '(login|pos|inventory|sales|returns|settings)(/.*)?');
