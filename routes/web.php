<?php

use App\Http\Controllers\Admin\BusinessController as AdminBusinessController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DemandController as AdminDemandController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Admin\TransactionController as AdminTransactionController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\DemandController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\QrCodeController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\Umkm\DashboardController as UmkmDashboardController;
use App\Http\Controllers\Umkm\DemandController as UmkmDemandController;
use App\Http\Controllers\Umkm\FinanceController as UmkmFinanceController;
use App\Http\Controllers\Umkm\OrderController as UmkmOrderController;
use App\Http\Controllers\Umkm\ProductController as UmkmProductController;
use App\Http\Controllers\Umkm\SettingsController as UmkmSettingsController;
use App\Http\Controllers\Umkm\TransactionController as UmkmTransactionController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/peta', [MapController::class, 'index'])->name('map.index');
Route::get('/katalog', [CatalogController::class, 'index'])->name('catalog.index');
Route::get('/produk/{product}', [ProductController::class, 'show'])->name('products.show');

Route::middleware('guest')->group(function (): void {
    Route::get('/masuk', [LoginController::class, 'create'])->name('login');
    Route::post('/masuk', [LoginController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
    Route::get('/daftar', [RegisterController::class, 'create'])->name('register');
    Route::post('/daftar', [RegisterController::class, 'store'])->middleware('throttle:10,1')->name('register.store');
});

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::post('/keluar', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/notifikasi', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifikasi/terbaru', [NotificationController::class, 'recent'])->name('notifications.recent');
    Route::post('/notifikasi/baca-semua', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifikasi/{notification}/baca', [NotificationController::class, 'read'])->name('notifications.read');

    Route::get('/pesanan/{order}/bagian/{part}/bukti-transfer', [OrderController::class, 'showProof'])->name('orders.proof.show');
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
    Route::get('/pesanan/{order}/status-pembayaran', [OrderController::class, 'paymentStatus'])->name('orders.payment-status');
    Route::post('/pesanan/{order}/batal', [OrderController::class, 'cancel'])->middleware('throttle:10,1')->name('orders.cancel');
    Route::get('/pesanan/{order}/nota', [OrderController::class, 'receipt'])->name('orders.receipt');
    Route::post('/pesanan/{order}/bagian/{part}/bukti-transfer', [OrderController::class, 'uploadProof'])->middleware('throttle:20,1')->name('orders.proof');
    Route::post('/laporan', [ReportController::class, 'store'])->middleware('throttle:20,1')->name('reports.store');
    Route::post('/pesanan/{order}/ulasan', [ReviewController::class, 'store'])->middleware('throttle:20,1')->name('reviews.store');

    Route::get('/permintaan', [DemandController::class, 'index'])->name('demands.index');
    Route::get('/permintaan/baru', [DemandController::class, 'create'])->name('demands.create');
    Route::post('/permintaan', [DemandController::class, 'store'])->middleware('throttle:20,1')->name('demands.store');
    Route::get('/permintaan/{demand}', [DemandController::class, 'show'])->name('demands.show');
    Route::post('/permintaan/{demand}/pilih/{offer}', [DemandController::class, 'selectOffer'])->name('demands.select');
});

Route::middleware(['auth', 'role:umkm'])->prefix('umkm')->name('umkm.')->group(function (): void {
    Route::get('/dashboard', UmkmDashboardController::class)->name('dashboard');

    Route::get('/produk', [UmkmProductController::class, 'index'])->name('products.index');
    Route::get('/produk/baru', [UmkmProductController::class, 'create'])->name('products.create');
    Route::post('/produk', [UmkmProductController::class, 'store'])->middleware('throttle:30,1')->name('products.store');
    Route::get('/produk/{product}/edit', [UmkmProductController::class, 'edit'])->name('products.edit');
    Route::patch('/produk/{product}', [UmkmProductController::class, 'update'])->name('products.update');
    Route::delete('/produk/{product}', [UmkmProductController::class, 'destroy'])->name('products.destroy');

    Route::get('/pesanan', [UmkmOrderController::class, 'index'])->name('orders.index');
    Route::get('/pesanan/{order}', [UmkmOrderController::class, 'show'])->name('orders.show');
    Route::patch('/pesanan/{order}/status', [UmkmOrderController::class, 'updateStatus'])->name('orders.status');
    Route::patch('/pesanan/{order}/pembayaran/konfirmasi', [UmkmOrderController::class, 'confirmPayment'])->name('orders.payment.confirm');
    Route::patch('/pesanan/{order}/pembayaran/tolak', [UmkmOrderController::class, 'rejectPayment'])->name('orders.payment.reject');

    Route::get('/permintaan', [UmkmDemandController::class, 'index'])->name('demands.index');
    Route::get('/permintaan/{demand}', [UmkmDemandController::class, 'show'])->name('demands.show');
    Route::post('/permintaan/{demand}/penawaran', [UmkmDemandController::class, 'storeOffer'])->middleware('throttle:20,1')->name('demands.offer');

    Route::get('/keuangan', [UmkmFinanceController::class, 'index'])->name('finance.index');
    Route::get('/keuangan/pdf', [UmkmFinanceController::class, 'pdf'])->name('finance.pdf');
    Route::post('/keuangan', [UmkmFinanceController::class, 'store'])->middleware('throttle:30,1')->name('finance.store');
    Route::delete('/keuangan/{transaction}', [UmkmFinanceController::class, 'destroy'])->name('finance.destroy');

    Route::get('/transaksi', [UmkmTransactionController::class, 'index'])->name('transactions.index');
    Route::get('/transaksi/pdf', [UmkmTransactionController::class, 'pdf'])->name('transactions.pdf');

    Route::get('/pengaturan', [UmkmSettingsController::class, 'edit'])->name('settings.edit');
    Route::patch('/pengaturan', [UmkmSettingsController::class, 'update'])->name('settings.update');

    Route::get('/qr/{format}', [QrCodeController::class, 'download'])->name('qr.download')->whereIn('format', ['png', 'svg']);
});

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/', AdminDashboardController::class)->name('dashboard');

    Route::get('/umkm', [AdminBusinessController::class, 'index'])->name('businesses.index');
    Route::get('/umkm/{business}', [AdminBusinessController::class, 'show'])->name('businesses.show');
    Route::patch('/umkm/{business}/approve', [AdminBusinessController::class, 'approve'])->name('businesses.approve');
    Route::patch('/umkm/{business}/reject', [AdminBusinessController::class, 'reject'])->name('businesses.reject');
    Route::patch('/umkm/{business}/suspend', [AdminBusinessController::class, 'suspend'])->name('businesses.suspend');
    Route::patch('/umkm/{business}/reactivate', [AdminBusinessController::class, 'reactivate'])->name('businesses.reactivate');

    Route::get('/pengguna', [AdminUserController::class, 'index'])->name('users.index');
    Route::patch('/pengguna/{user}/suspend', [AdminUserController::class, 'suspend'])->name('users.suspend');
    Route::patch('/pengguna/{user}/reactivate', [AdminUserController::class, 'reactivate'])->name('users.reactivate');

    Route::get('/produk', [AdminProductController::class, 'index'])->name('products.index');
    Route::patch('/produk/{product}/toggle', [AdminProductController::class, 'toggle'])->name('products.toggle');

    Route::get('/permintaan', [AdminDemandController::class, 'index'])->name('demands.index');

    Route::get('/pesanan', [AdminOrderController::class, 'index'])->name('orders.index');
    Route::get('/pesanan/{order}', [AdminOrderController::class, 'show'])->name('orders.show');

    Route::get('/transaksi', [AdminTransactionController::class, 'index'])->name('transactions.index');
    Route::get('/transaksi/pdf', [AdminTransactionController::class, 'pdf'])->name('transactions.pdf');

    Route::get('/laporan', [AdminReportController::class, 'index'])->name('reports.index');
    Route::get('/laporan/{report}', [AdminReportController::class, 'show'])->name('reports.show');
    Route::patch('/laporan/{report}/proses', [AdminReportController::class, 'process'])->name('reports.process');
    Route::patch('/laporan/{report}/tolak', [AdminReportController::class, 'reject'])->name('reports.reject');
    Route::patch('/laporan/{report}/peringatkan', [AdminReportController::class, 'warn'])->name('reports.warn');
    Route::patch('/laporan/{report}/tangguhkan', [AdminReportController::class, 'suspend'])->name('reports.suspend');

    Route::get('/ulasan', [AdminReviewController::class, 'index'])->name('reviews.index');
    Route::delete('/ulasan/{review}', [AdminReviewController::class, 'destroy'])->name('reviews.destroy');
});

Route::get('/umkm/{business}', [BusinessController::class, 'show'])->name('businesses.show');
Route::get('/umkm/{business}/qr/{format}', [QrCodeController::class, 'downloadPublic'])->name('businesses.qr')->whereIn('format', ['png', 'svg']);
