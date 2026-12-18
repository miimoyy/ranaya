<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Product;
use App\Notifications\SystemNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $products = Product::query()
            ->with(['business', 'category', 'primaryImage', 'variants'])
            ->when($request->filled('q'), fn ($query) => $query->where('name', 'like', '%'.$request->string('q').'%'))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('admin.products.index', [
            'products' => $products,
            'search' => $request->string('q')->toString(),
            'status' => $request->string('status')->toString(),
        ]);
    }

    public function toggle(Request $request, Product $product): RedirectResponse
    {
        $validated = $request->validate([
            'moderation_reason' => ['nullable', 'string', 'max:500'],
        ], [], ['moderation_reason' => 'alasan moderasi']);

        $nextStatus = $product->isActive() ? Product::STATUS_INACTIVE : Product::STATUS_ACTIVE;
        $reason = trim((string) ($validated['moderation_reason'] ?? ''));

        if ($nextStatus === Product::STATUS_INACTIVE && $reason === '') {
            $reason = 'Dinonaktifkan oleh admin saat moderasi produk.';
        }

        $product->update([
            'status' => $nextStatus,
            'moderation_reason' => $nextStatus === Product::STATUS_INACTIVE ? $reason : null,
        ]);

        $product->load('business.user');

        $product->business?->user?->notify(new SystemNotification(
            $nextStatus === Product::STATUS_INACTIVE
                ? 'Produk '.$product->name.' dinonaktifkan'
                : 'Produk '.$product->name.' diaktifkan kembali',
            $nextStatus === Product::STATUS_INACTIVE
                ? 'Alasan moderasi: '.$reason
                : 'Produk Anda sudah aktif kembali di katalog.',
            route('umkm.products.edit', $product),
            $nextStatus === Product::STATUS_INACTIVE ? 'alert-triangle' : 'check-circle-2',
        ));

        AuditLog::record('product.moderated', $product, [
            'status' => $nextStatus,
            'reason' => $nextStatus === Product::STATUS_INACTIVE ? $reason : null,
        ]);

        $statusLabel = $nextStatus === Product::STATUS_ACTIVE ? 'Aktif' : 'Nonaktif';

        return back()->with('success', "Produk {$product->name} berhasil diubah statusnya menjadi {$statusLabel}.");
    }
}
