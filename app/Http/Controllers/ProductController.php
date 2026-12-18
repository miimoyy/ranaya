<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\Wishlist;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function show(Request $request, Product $product): View
    {
        abort_unless($product->isActive() && $product->business->isApproved(), 404);

        $product->load(['images', 'business.category', 'category', 'activeVariants']);

        $related = Product::query()
            ->with(['business', 'primaryImage', 'variants'])
            ->where('category_id', $product->category_id)
            ->whereKeyNot($product->id)
            ->where('status', Product::STATUS_ACTIVE)
            ->whereHas('business', fn ($query) => $query->where('status', BusinessProfile::STATUS_APPROVED))
            ->take(4)
            ->get();

        $otherProducts = Product::query()
            ->with(['primaryImage', 'variants'])
            ->where('business_id', $product->business_id)
            ->whereKeyNot($product->id)
            ->where('status', Product::STATUS_ACTIVE)
            ->take(4)
            ->get();

        $ratingFilter = $request->integer('ulasan_rating') ?: null;
        $withPhotoOnly = $request->boolean('ulasan_foto');

        $baseReviewsQuery = Review::query()
            ->where('business_id', $product->business_id)
            ->where(fn ($q) => $q->where('product_id', $product->id)->orWhereNull('product_id'));

        $allReviewsForStats = (clone $baseReviewsQuery)->get(['rating']);
        $starBreakdown = collect([5, 4, 3, 2, 1])->mapWithKeys(fn (int $star) => [
            $star => $allReviewsForStats->where('rating', $star)->count(),
        ]);

        $reviews = (clone $baseReviewsQuery)
            ->with(['customer', 'product'])
            ->when($ratingFilter, fn ($q, $r) => $q->where('rating', $r))
            ->when($withPhotoOnly, fn ($q) => $q->whereNotNull('photo_path'))
            ->latest()
            ->take(10)
            ->get();

        $user = auth()->user();
        $isWishlisted = $user && $user->isCustomer()
            ? Wishlist::query()
                ->where('user_id', $user->id)
                ->where('product_id', $product->id)
                ->exists()
            : false;

        $canReviewProduct = false;
        if ($user && $user->isCustomer()) {
            $canReviewProduct = Order::query()
                ->where('user_id', $user->id)
                ->whereHas('items', fn ($q) => $q->where('product_id', $product->id))
                ->whereHas('orderBusinesses', fn ($q) => $q
                    ->where('business_id', $product->business_id)
                    ->where('status', Order::STATUS_COMPLETED))
                ->whereDoesntHave('reviews', fn ($q) => $q->where('business_id', $product->business_id))
                ->exists();
        }

        return view('catalog.show', [
            'product' => $product,
            'related' => $related,
            'otherProducts' => $otherProducts,
            'reviews' => $reviews,
            'reviewsTotal' => $allReviewsForStats->count(),
            'starBreakdown' => $starBreakdown,
            'ratingFilter' => $ratingFilter,
            'withPhotoOnly' => $withPhotoOnly,
            'isWishlisted' => $isWishlisted,
            'canReviewProduct' => $canReviewProduct,
        ]);
    }
}
