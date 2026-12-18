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

        $review->delete();

        BusinessProfile::query()->find($businessId)?->syncCachedMetrics();

        if ($productId !== null) {
            $product = Product::query()->find($productId);
            if ($product) {
                $avg = Review::query()->where('product_id', $productId)->avg('rating');
                $product->update(['rating_avg' => $avg !== null ? round((float) $avg, 2) : 0]);
            }
        }

        return back()->with('success', 'Ulasan dihapus.');
    }
}
