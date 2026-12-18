<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Notifications\SystemNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ProductReviewController extends Controller
{
    public function store(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->isActive() && $product->business?->isApproved(), 404);
        abort_unless($request->user()->isCustomer(), 403);

        $validated = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:500'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ], [
            'rating.required' => 'Pilih rating bintang 1 sampai 5.',
        ], [
            'rating' => 'rating',
            'comment' => 'ulasan',
            'photo' => 'foto ulasan',
        ]);

        $user = $request->user();

        $eligibleOrder = Order::query()
            ->where('user_id', $user->id)
            ->whereHas('items', fn ($q) => $q->where('product_id', $product->id))
            ->whereHas('orderBusinesses', fn ($q) => $q
                ->where('business_id', $product->business_id)
                ->where('status', Order::STATUS_COMPLETED))
            ->whereDoesntHave('reviews', fn ($q) => $q->where('product_id', $product->id))
            ->latest()
            ->first();

        if (! $eligibleOrder) {
            throw ValidationException::withMessages([
                'rating' => 'Ulasan produk hanya dapat dikirim setelah Anda menyelesaikan pembelian produk ini (dan belum mengulas produk ini pada pesanan tersebut).',
            ]);
        }

        $photoPath = $request->hasFile('photo')
            ? $request->file('photo')->store('reviews', 'public')
            : null;

        Review::create([
            'order_id' => $eligibleOrder->id,
            'product_id' => $product->id,
            'business_id' => $product->business_id,
            'user_id' => $user->id,
            'rating' => $validated['rating'],
            'comment' => $validated['comment'] ?? null,
            'photo_path' => $photoPath,
        ]);

        $product->business->syncCachedMetrics();

        $productAvg = Review::query()->where('product_id', $product->id)->avg('rating');
        $product->update([
            'rating_avg' => $productAvg !== null ? round((float) $productAvg, 2) : (float) $product->business->fresh()->rating_avg,
        ]);

        $product->business->user?->notify(new SystemNotification(
            'Ulasan produk '.$product->name.' ('.$validated['rating'].'★)',
            $user->name.' memberi ulasan pada '.$product->name.'.',
            route('umkm.reviews.index'),
            'star',
        ));

        return redirect(route('products.show', $product).'#ulasan-pembeli')
            ->with('success', 'Terima kasih! Ulasan produk Anda telah ditambahkan.');
    }
}
