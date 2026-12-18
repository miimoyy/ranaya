<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Notifications\SystemNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ReviewController extends Controller
{
    public function store(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        $validated = $request->validate([
            'business_id' => ['required', 'exists:business_profiles,id'],
            'product_id' => ['nullable', 'exists:products,id'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'comment' => ['nullable', 'string', 'max:500'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ], [
            'rating.required' => 'Pilih rating bintang 1 sampai 5.',
            'rating.min' => 'Rating minimal 1 bintang.',
            'rating.max' => 'Rating maksimal 5 bintang.',
            'comment.max' => 'Ulasan maksimal 500 karakter.',
        ], [
            'rating' => 'rating',
            'comment' => 'ulasan',
            'photo' => 'foto ulasan',
        ]);

        $completedPart = $order->orderBusinesses()
            ->where('business_id', $validated['business_id'])
            ->where('status', Order::STATUS_COMPLETED)
            ->exists();

        if (! $completedPart) {
            throw ValidationException::withMessages([
                'rating' => 'Ulasan hanya bisa diberikan setelah bagian pesanan dari UMKM ini selesai.',
            ]);
        }

        $linkedProductId = null;

        if (! empty($validated['product_id'])) {
            $belongsToOrder = $order->items()
                ->where('business_id', $validated['business_id'])
                ->where('product_id', (int) $validated['product_id'])
                ->exists();

            if (! $belongsToOrder) {
                throw ValidationException::withMessages([
                    'product_id' => 'Produk yang diulas tidak terkait dengan pesanan ini.',
                ]);
            }

            $linkedProductId = (int) $validated['product_id'];
        } else {
            $linkedProductId = $order->items()->where('business_id', $validated['business_id'])->whereNotNull('product_id')->value('product_id');
        }

        $alreadyReviewed = Review::query()
            ->where('order_id', $order->id)
            ->where('business_id', $validated['business_id'])
            ->exists();

        if ($alreadyReviewed) {
            throw ValidationException::withMessages([
                'rating' => 'Anda sudah memberi ulasan untuk UMKM ini pada pesanan ini.',
            ]);
        }

        $photoPath = $request->hasFile('photo')
            ? $request->file('photo')->store('reviews', 'public')
            : null;

        Review::create([
            'order_id' => $order->id,
            'product_id' => $linkedProductId,
            'business_id' => $validated['business_id'],
            'user_id' => $request->user()->id,
            'rating' => $validated['rating'],
            'comment' => $validated['comment'] ?? null,
            'photo_path' => $photoPath,
        ]);

        $business = BusinessProfile::query()->find($validated['business_id']);
        $business?->syncCachedMetrics();

        if ($business) {
            $productIds = $order->items()
                ->where('business_id', $business->id)
                ->whereNotNull('product_id')
                ->pluck('product_id');

            $businessAvg = (float) $business->fresh()->rating_avg;

            foreach (Product::query()->whereIn('id', $productIds)->get() as $orderProduct) {
                $productAvg = Review::query()->where('product_id', $orderProduct->id)->avg('rating');
                $orderProduct->update([
                    'rating_avg' => $productAvg !== null ? round((float) $productAvg, 2) : $businessAvg,
                ]);
            }
        }

        $business?->user?->notify(new SystemNotification(
            'Ulasan baru '.$validated['rating'].' bintang',
            $request->user()->name.' memberi ulasan untuk pesanan '.$order->code.(! empty($validated['comment']) ? ': "'.str($validated['comment'])->limit(80).'"' : '.'),
            route('umkm.reviews.index'),
            'star',
        ));

        return back()->with('success', 'Terima kasih, ulasan Anda sudah tersimpan.');
    }
}
