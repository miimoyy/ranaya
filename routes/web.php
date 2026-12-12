<?php

use App\Http\Controllers\Admin\BusinessController as AdminBusinessController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DemandController as AdminDemandController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DemandController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\Umkm\DashboardController as UmkmDashboardController;
use App\Http\Controllers\Umkm\DemandController as UmkmDemandController;
use App\Http\Controllers\Umkm\FinanceController as UmkmFinanceController;
use App\Http\Controllers\Umkm\OrderController as UmkmOrderController;
use App\Http\Controllers\Umkm\ProductController as UmkmProductController;
use App\Http\Controllers\Umkm\SettingsController as UmkmSettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/katalog', [CatalogController::class, 'index'])->name('catalog.index');
Route::get('/produk/{product}', [ProductController::class, 'show'])->name('products.show');

Route::middleware('guest')->group(function (): void {
    Route::get('/masuk', [LoginController::class, 'create'])->name('login');
    Route::post('/masuk', [LoginController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
    Route::get('/daftar', [RegisterController::class, 'create'])->name('register');
    Route::post('/daftar', [RegisterController::class, 'store'])->middleware('throttle:10,1')->name('register.store');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/keluar', [LoginController::class, 'destroy'])->name('logout');
});

Route::middleware(['auth', 'role:customer'])->group(function (): void {
    Route::get('/keranjang', [CartController::class, 'index'])->name('cart.index');
    Route::post('/keranjang/{product}', [CartController::class, 'store'])->name('cart.store');
    Route::patch('/keranjang/{product}', [CartController::class, 'update'])->name('cart.update');
    Route::delete('/keranjang/{product}', [CartController::class, 'destroy'])->name('cart.destroy');

    Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
    Route::post('/checkout', [CheckoutController::class, 'store'])->name('checkout.store');

    Route::get('/pesanan', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/pesanan/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('/pesanan/{order}/bukti-transfer', [OrderController::class, 'uploadProof'])->name('orders.proof');

    Route::get('/permintaan', [DemandController::class, 'index'])->name('demands.index');
    Route::get('/permintaan/baru', [DemandController::class, 'create'])->name('demands.create');
    Route::post('/permintaan', [DemandController::class, 'store'])->name('demands.store');
    Route::get('/permintaan/{demand}', [DemandController::class, 'show'])->name('demands.show');
    Route::post('/permintaan/{demand}/pilih/{offer}', [DemandController::class, 'selectOffer'])->name('demands.select');
});

Route::middleware(['auth', 'role:umkm'])->prefix('umkm')->name('umkm.')->group(function (): void {
    Route::get('/dashboard', UmkmDashboardController::class)->name('dashboard');

    Route::get('/produk', [UmkmProductController::class, 'index'])->name('products.index');
    Route::get('/produk/baru', [UmkmProductController::class, 'create'])->name('products.create');
    Route::post('/produk', [UmkmProductController::class, 'store'])->name('products.store');
    Route::get('/produk/{product}/edit', [UmkmProductController::class, 'edit'])->name('products.edit');
    Route::patch('/produk/{product}', [UmkmProductController::class, 'update'])->name('products.update');
    Route::delete('/produk/{product}', [UmkmProductController::class, 'destroy'])->name('products.destroy');

    Route::get('/pesanan', [UmkmOrderController::class, 'index'])->name('orders.index');
    Route::get('/pesanan/{order}', [UmkmOrderController::class, 'show'])->name('orders.show');
    Route::patch('/pesanan/{order}/status', [UmkmOrderController::class, 'updateStatus'])->name('orders.status');

    Route::get('/permintaan', [UmkmDemandController::class, 'index'])->name('demands.index');
    Route::get('/permintaan/{demand}', [UmkmDemandController::class, 'show'])->name('demands.show');
    Route::post('/permintaan/{demand}/penawaran', [UmkmDemandController::class, 'storeOffer'])->name('demands.offer');

    Route::get('/keuangan', [UmkmFinanceController::class, 'index'])->name('finance.index');
    Route::post('/keuangan', [UmkmFinanceController::class, 'store'])->name('finance.store');
    Route::delete('/keuangan/{transaction}', [UmkmFinanceController::class, 'destroy'])->name('finance.destroy');

    Route::get('/pengaturan', [UmkmSettingsController::class, 'edit'])->name('settings.edit');
    Route::patch('/pengaturan', [UmkmSettingsController::class, 'update'])->name('settings.update');
});

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/', AdminDashboardController::class)->name('dashboard');

    Route::get('/umkm', [AdminBusinessController::class, 'index'])->name('businesses.index');
    Route::patch('/umkm/{business}/approve', [AdminBusinessController::class, 'approve'])->name('businesses.approve');
    Route::patch('/umkm/{business}/reject', [AdminBusinessController::class, 'reject'])->name('businesses.reject');

    Route::get('/produk', [AdminProductController::class, 'index'])->name('products.index');
    Route::patch('/produk/{product}/toggle', [AdminProductController::class, 'toggle'])->name('products.toggle');

    Route::get('/permintaan', [AdminDemandController::class, 'index'])->name('demands.index');

    Route::get('/pesanan', [AdminOrderController::class, 'index'])->name('orders.index');
    Route::get('/pesanan/{order}', [AdminOrderController::class, 'show'])->name('orders.show');
});

Route::get('/umkm/{business}', [BusinessController::class, 'show'])->name('businesses.show');
