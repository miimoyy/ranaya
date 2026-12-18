<?php

use App\Http\Controllers\Admin\AuditLogController as AdminAuditLogController;
use App\Http\Controllers\Admin\BusinessController as AdminBusinessController;
use App\Http\Controllers\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\DemandController as AdminDemandController;
use App\Http\Controllers\Admin\DisputeController as AdminDisputeController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\PayoutController as AdminPayoutController;
use App\Http\Controllers\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Admin\SettingController as AdminSettingController;
use App\Http\Controllers\Admin\TransactionController as AdminTransactionController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\ResetPasswordController;
use App\Http\Controllers\BundleCartController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\BusinessFollowController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\CustomerProfileController;
use App\Http\Controllers\DemandController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\MapController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderDisputeController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductReviewController;
use App\Http\Controllers\QrCodeController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\SandboxPaymentController;
use App\Http\Controllers\Umkm\BundleController as UmkmBundleController;
use App\Http\Controllers\Umkm\DashboardController as UmkmDashboardController;
use App\Http\Controllers\Umkm\DemandController as UmkmDemandController;
use App\Http\Controllers\Umkm\FinanceController as UmkmFinanceController;
use App\Http\Controllers\Umkm\OrderController as UmkmOrderController;
use App\Http\Controllers\Umkm\ProductController as UmkmProductController;
use App\Http\Controllers\Umkm\ReviewController as UmkmReviewController;
use App\Http\Controllers\Umkm\SettingsController as UmkmSettingsController;
use App\Http\Controllers\Umkm\TransactionController as UmkmTransactionController;
use App\Http\Controllers\Umkm\VoucherController as UmkmVoucherController;
use App\Http\Controllers\Umkm\WalletController as UmkmWalletController;
use App\Http\Controllers\UserAddressController;
use App\Http\Controllers\WishlistController;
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
    Route::get('/lupa-sandi', [ForgotPasswordController::class, 'create'])->name('password.request');
    Route::post('/lupa-sandi', [ForgotPasswordController::class, 'store'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-sandi/{token}', [ResetPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-sandi', [ResetPasswordController::class, 'store'])->middleware('throttle:5,1')->name('password.update');
});

Route::middleware(['auth', 'active'])->group(function (): void {
    Route::post('/keluar', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/profil', [CustomerProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profil', [CustomerProfileController::class, 'update'])->name('profile.update');
    Route::patch('/profil/sandi', [CustomerProfileController::class, 'updatePassword'])->name('profile.password');
    Route::post('/email/verifikasi', [EmailVerificationController::class, 'send'])->middleware('throttle:6,1')->name('verification.send');
    Route::get('/email/verifikasi/{user}/{hash}', [EmailVerificationController::class, 'verify'])->name('verification.verify');

    Route::get('/notifikasi', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifikasi/terbaru', [NotificationController::class, 'recent'])->name('notifications.recent');
    Route::post('/notifikasi/baca-semua', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::get('/notifikasi/{notification}/baca', [NotificationController::class, 'read'])->name('notifications.read');

    Route::get('/chat', [ChatController::class, 'index'])->name('chat.index');
    Route::get('/chat/{conversation}', [ChatController::class, 'show'])->name('chat.show');
    Route::post('/chat/{conversation}', [ChatController::class, 'store'])->middleware('throttle:30,1')->name('chat.store');

    Route::get('/pesanan/{order}/bagian/{part}/bukti-transfer', [OrderController::class, 'showProof'])->name('orders.proof.show');
    Route::get('/komplain/{dispute}/bukti', [OrderDisputeController::class, 'showEvidence'])->name('disputes.evidence');
});

Route::middleware(['auth', 'role:customer'])->group(function (): void {
    Route::post('/produk/{product}/ulasan', [ProductReviewController::class, 'store'])->middleware('throttle:15,1')->name('products.reviews.store');
    Route::post('/alamat', [UserAddressController::class, 'store'])->name('addresses.store');
    Route::patch('/alamat/{address}/utama', [UserAddressController::class, 'setDefault'])->name('addresses.default');
    Route::delete('/alamat/{address}', [UserAddressController::class, 'destroy'])->name('addresses.destroy');

    Route::get('/favorit', [WishlistController::class, 'index'])->name('wishlist.index');
    Route::post('/favorit/{product}', [WishlistController::class, 'toggle'])->name('wishlist.toggle');
    Route::post('/toko/{business}/ikuti', [BusinessFollowController::class, 'toggle'])->name('businesses.follow');
    Route::post('/paket/{bundle}/keranjang', [BundleCartController::class, 'add'])->name('bundles.cart');
    Route::post('/chat/mulai/{business}', [ChatController::class, 'start'])->name('chat.start');

    Route::get('/keranjang', [CartController::class, 'index'])->name('cart.index');
    Route::post('/keranjang/pilih', [CartController::class, 'select'])->name('cart.select');
    Route::post('/keranjang/checkout-item', [CartController::class, 'checkoutItem'])->name('cart.checkout-item');
    Route::post('/keranjang/voucher', [CartController::class, 'applyVoucher'])->name('cart.voucher.apply');
    Route::delete('/keranjang/voucher', [CartController::class, 'removeVoucher'])->name('cart.voucher.remove');
    Route::post('/keranjang/{product}', [CartController::class, 'store'])->name('cart.store');
    Route::patch('/keranjang/{product}', [CartController::class, 'update'])->name('cart.update');
    Route::delete('/keranjang/{product}', [CartController::class, 'destroy'])->name('cart.destroy');

    Route::get('/checkout', [CheckoutController::class, 'index'])->name('checkout.index');
    Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:15,1')->name('checkout.store');

    Route::get('/pesanan', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/pesanan/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::get('/pesanan/{order}/sandbox', [SandboxPaymentController::class, 'show'])->name('orders.sandbox');
    Route::post('/pesanan/{order}/sandbox', [SandboxPaymentController::class, 'simulate'])->middleware('throttle:15,1')->name('orders.sandbox.simulate');
    Route::get('/pesanan/{order}/status-pembayaran', [OrderController::class, 'paymentStatus'])->name('orders.payment-status');
    Route::post('/pesanan/{order}/batal', [OrderController::class, 'cancel'])->middleware('throttle:10,1')->name('orders.cancel');
    Route::post('/pesanan/{order}/beli-lagi', [OrderController::class, 'reorder'])->name('orders.reorder');
    Route::get('/pesanan/{order}/nota', [OrderController::class, 'receipt'])->name('orders.receipt');
    Route::post('/pesanan/{order}/bagian/{part}/bukti-transfer', [OrderController::class, 'uploadProof'])->middleware('throttle:20,1')->name('orders.proof');
    Route::post('/pesanan/{order}/bagian/{part}/terima', [OrderController::class, 'confirmReceipt'])->name('orders.confirm-receipt');
    Route::post('/pesanan/{order}/bagian/{part}/komplain', [OrderDisputeController::class, 'store'])->middleware('throttle:10,1')->name('orders.disputes.store');
    Route::post('/laporan', [ReportController::class, 'store'])->middleware('throttle:20,1')->name('reports.store');
    Route::post('/pesanan/{order}/ulasan', [ReviewController::class, 'store'])->middleware('throttle:20,1')->name('reviews.store');

    Route::get('/permintaan', [DemandController::class, 'index'])->name('demands.index');
    Route::get('/permintaan/baru', [DemandController::class, 'create'])->name('demands.create');
    Route::post('/permintaan', [DemandController::class, 'store'])->middleware('throttle:20,1')->name('demands.store');
    Route::get('/permintaan/{demand}', [DemandController::class, 'show'])->name('demands.show');
    Route::post('/permintaan/{demand}/pilih/{offer}', [DemandController::class, 'selectOffer'])->name('demands.select');
    Route::post('/permintaan/{demand}/batal', [DemandController::class, 'cancel'])->name('demands.cancel');
});

Route::middleware(['auth', 'role:umkm'])->prefix('umkm')->name('umkm.')->group(function (): void {
    Route::get('/dashboard', UmkmDashboardController::class)->name('dashboard');

    Route::get('/produk', [UmkmProductController::class, 'index'])->name('products.index');
    Route::get('/produk/baru', [UmkmProductController::class, 'create'])->name('products.create');
    Route::post('/produk', [UmkmProductController::class, 'store'])->middleware('throttle:30,1')->name('products.store');
    Route::get('/produk/{product}/edit', [UmkmProductController::class, 'edit'])->name('products.edit');
    Route::get('/produk/{product}/riwayat-stok', [UmkmProductController::class, 'movements'])->name('products.movements');
    Route::patch('/produk/{product}', [UmkmProductController::class, 'update'])->name('products.update');
    Route::delete('/produk/{product}', [UmkmProductController::class, 'destroy'])->name('products.destroy');

    Route::get('/paket', [UmkmBundleController::class, 'index'])->name('bundles.index');
    Route::post('/paket', [UmkmBundleController::class, 'store'])->name('bundles.store');
    Route::patch('/paket/{bundle}/toggle', [UmkmBundleController::class, 'toggle'])->name('bundles.toggle');

    Route::get('/voucher', [UmkmVoucherController::class, 'index'])->name('vouchers.index');
    Route::post('/voucher', [UmkmVoucherController::class, 'store'])->name('vouchers.store');
    Route::patch('/voucher/{voucher}/toggle', [UmkmVoucherController::class, 'toggle'])->name('vouchers.toggle');

    Route::get('/pesanan', [UmkmOrderController::class, 'index'])->name('orders.index');
    Route::get('/daftar-antar', [UmkmOrderController::class, 'deliveries'])->name('orders.deliveries');
    Route::get('/pesanan/{order}', [UmkmOrderController::class, 'show'])->name('orders.show');
    Route::get('/pesanan/{order}/label-kirim', [UmkmOrderController::class, 'packingSlip'])->name('orders.packing-slip');
    Route::patch('/pesanan/{order}/status', [UmkmOrderController::class, 'updateStatus'])->name('orders.status');
    Route::patch('/pesanan/{order}/tracking', [UmkmOrderController::class, 'updateTracking'])->name('orders.tracking');
    Route::patch('/pesanan/{order}/pembayaran/konfirmasi', [UmkmOrderController::class, 'confirmPayment'])->name('orders.payment.confirm');
    Route::patch('/pesanan/{order}/pembayaran/cod', [UmkmOrderController::class, 'confirmCodPayment'])->name('orders.payment.cod');
    Route::patch('/pesanan/{order}/pembayaran/tolak', [UmkmOrderController::class, 'rejectPayment'])->name('orders.payment.reject');
    Route::post('/pesanan/{order}/komplain/{dispute}/tanggapi', [UmkmOrderController::class, 'respondDispute'])->name('orders.disputes.respond');

    Route::get('/permintaan', [UmkmDemandController::class, 'index'])->name('demands.index');
    Route::get('/permintaan/{demand}', [UmkmDemandController::class, 'show'])->name('demands.show');
    Route::post('/permintaan/{demand}/penawaran', [UmkmDemandController::class, 'storeOffer'])->middleware('throttle:20,1')->name('demands.offer');

    Route::get('/ulasan', [UmkmReviewController::class, 'index'])->name('reviews.index');
    Route::post('/ulasan/{review}/balas', [UmkmReviewController::class, 'reply'])->name('reviews.reply');

    Route::get('/dompet', [UmkmWalletController::class, 'index'])->name('wallet.index');
    Route::post('/dompet/tarik', [UmkmWalletController::class, 'withdraw'])->middleware('throttle:10,1')->name('wallet.withdraw');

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
    Route::patch('/umkm/{business}/approve', [AdminBusinessController::class, 'approve'])->middleware('admin.permission:verification')->name('businesses.approve');
    Route::patch('/umkm/{business}/reject', [AdminBusinessController::class, 'reject'])->middleware('admin.permission:verification')->name('businesses.reject');
    Route::patch('/umkm/{business}/suspend', [AdminBusinessController::class, 'suspend'])->middleware('admin.permission:verification')->name('businesses.suspend');
    Route::patch('/umkm/{business}/reactivate', [AdminBusinessController::class, 'reactivate'])->middleware('admin.permission:verification')->name('businesses.reactivate');

    Route::get('/kategori', [AdminCategoryController::class, 'index'])->name('categories.index');
    Route::post('/kategori', [AdminCategoryController::class, 'store'])->middleware('admin.permission:super')->name('categories.store');
    Route::patch('/kategori/{category}', [AdminCategoryController::class, 'update'])->middleware('admin.permission:super')->name('categories.update');
    Route::delete('/kategori/{category}', [AdminCategoryController::class, 'destroy'])->middleware('admin.permission:super')->name('categories.destroy');

    Route::get('/pengguna', [AdminUserController::class, 'index'])->middleware('admin.permission:super')->name('users.index');
    Route::get('/pengguna/{user}', [AdminUserController::class, 'show'])->middleware('admin.permission:super')->name('users.show');
    Route::post('/pengguna/admin', [AdminUserController::class, 'storeAdmin'])->middleware('admin.permission:super')->name('users.store-admin');
    Route::patch('/pengguna/{user}/suspend', [AdminUserController::class, 'suspend'])->middleware('admin.permission:super')->name('users.suspend');
    Route::patch('/pengguna/{user}/reactivate', [AdminUserController::class, 'reactivate'])->middleware('admin.permission:super')->name('users.reactivate');

    Route::get('/produk', [AdminProductController::class, 'index'])->name('products.index');
    Route::patch('/produk/{product}/toggle', [AdminProductController::class, 'toggle'])->middleware('admin.permission:moderation')->name('products.toggle');

    Route::get('/permintaan', [AdminDemandController::class, 'index'])->name('demands.index');
    Route::get('/permintaan/{demand}', [AdminDemandController::class, 'show'])->name('demands.show');
    Route::patch('/permintaan/{demand}/tutup', [AdminDemandController::class, 'forceClose'])->middleware('admin.permission:moderation')->name('demands.close');

    Route::get('/pesanan', [AdminOrderController::class, 'index'])->name('orders.index');
    Route::get('/pesanan/{order}', [AdminOrderController::class, 'show'])->name('orders.show');
    Route::patch('/pesanan/{order}/refund-selesai', [AdminOrderController::class, 'markRefunded'])->middleware('admin.permission:finance')->name('orders.refunded');

    Route::get('/transaksi', [AdminTransactionController::class, 'index'])->middleware('admin.permission:finance')->name('transactions.index');
    Route::get('/transaksi/pdf', [AdminTransactionController::class, 'pdf'])->middleware('admin.permission:finance')->name('transactions.pdf');

    Route::get('/pencairan', [AdminPayoutController::class, 'index'])->middleware('admin.permission:finance')->name('payouts.index');
    Route::patch('/pencairan/{payout}/setujui', [AdminPayoutController::class, 'approve'])->middleware('admin.permission:finance')->name('payouts.approve');
    Route::patch('/pencairan/{payout}/tolak', [AdminPayoutController::class, 'reject'])->middleware('admin.permission:finance')->name('payouts.reject');

    Route::get('/sengketa', [AdminDisputeController::class, 'index'])->middleware('admin.permission:moderation,finance')->name('disputes.index');
    Route::patch('/sengketa/{dispute}/refund', [AdminDisputeController::class, 'resolveRefund'])->middleware('admin.permission:finance')->name('disputes.refund');
    Route::patch('/sengketa/{dispute}/tolak', [AdminDisputeController::class, 'reject'])->middleware('admin.permission:moderation')->name('disputes.reject');

    Route::get('/laporan', [AdminReportController::class, 'index'])->middleware('admin.permission:moderation')->name('reports.index');
    Route::get('/laporan/{report}', [AdminReportController::class, 'show'])->middleware('admin.permission:moderation')->name('reports.show');
    Route::patch('/laporan/{report}/proses', [AdminReportController::class, 'process'])->middleware('admin.permission:moderation')->name('reports.process');
    Route::patch('/laporan/{report}/tolak', [AdminReportController::class, 'reject'])->middleware('admin.permission:moderation')->name('reports.reject');
    Route::patch('/laporan/{report}/peringatkan', [AdminReportController::class, 'warn'])->middleware('admin.permission:moderation')->name('reports.warn');
    Route::patch('/laporan/{report}/tangguhkan', [AdminReportController::class, 'suspend'])->middleware('admin.permission:moderation')->name('reports.suspend');

    Route::get('/ulasan', [AdminReviewController::class, 'index'])->middleware('admin.permission:moderation')->name('reviews.index');
    Route::delete('/ulasan/{review}', [AdminReviewController::class, 'destroy'])->middleware('admin.permission:moderation')->name('reviews.destroy');

    Route::get('/pengaturan', [AdminSettingController::class, 'edit'])->middleware('admin.permission:super')->name('settings.edit');
    Route::patch('/pengaturan', [AdminSettingController::class, 'update'])->middleware('admin.permission:super')->name('settings.update');

    Route::get('/log-audit', [AdminAuditLogController::class, 'index'])->middleware('admin.permission:super')->name('audit-logs.index');
});

Route::get('/umkm/{business}', [BusinessController::class, 'show'])->name('businesses.show');
Route::get('/umkm/{business}/qr/{format}', [QrCodeController::class, 'downloadPublic'])->name('businesses.qr')->whereIn('format', ['png', 'svg']);
