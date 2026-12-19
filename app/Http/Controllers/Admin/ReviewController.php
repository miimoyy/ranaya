<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReviewController extends Controller
{
    public function index(Request $request): View
    {
        $reviews = Review::query()
            ->with(['business', 'customer', 'order'])
            ->when($request->filled('rating'), fn ($query) => $query->where('rating', $request->integer('rating')))
            ->when($request->filled('q'), function ($query) use ($request): void {
                $term = '%'.$request->string('q')->trim().'%';
                $query->where(fn ($inner) => $inner
                    ->whereHas('business', fn ($business) => $business->where('name', 'like', $term))
                    ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', $term)));
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.reviews.index', [
            'reviews' => $reviews,
            'rating' => $request->string('rating')->toString(),
            'search' => $request->string('q')->toString(),
        ]);
    }

    public function destroy(Review $review): RedirectResponse
    {
        $businessId = $review->business_id;
        $productId = $review->product_id;
        // Ulasan produk terhitung untuk pemilik produk saat ini, yang bisa
        // berbeda dari business_id legacy pada ulasan lama.
        $productBusinessId = $productId !== null
            ? Product::withTrashed()->whereKey($productId)->value('business_id')
            : null;

        $review->delete();

        BusinessProfile::query()->find($businessId)?->syncCachedMetrics();

        if ($productBusinessId !== null && (int) $productBusinessId !== (int) $businessId) {
            BusinessProfile::query()->find($productBusinessId)?->syncCachedMetrics();
        }

        if ($productId !== null) {
            Product::query()->find($productId)?->syncCachedRating();
        }

        return back()->with('success', 'Ulasan dihapus.');
    }
}
