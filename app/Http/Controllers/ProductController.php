<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Models\Product;
use App\Models\Review;
use App\Models\Wishlist;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function show(Product $product): View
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

        $reviews = Review::query()
            ->with('customer')
            ->where('business_id', $product->business_id)
            ->latest()
            ->take(6)
            ->get();

        $isWishlisted = auth()->check() && auth()->user()->isCustomer()
            ? Wishlist::query()
                ->where('user_id', auth()->id())
                ->where('product_id', $product->id)
                ->exists()
            : false;

        return view('catalog.show', [
            'product' => $product,
            'related' => $related,
            'otherProducts' => $otherProducts,
            'reviews' => $reviews,
            'isWishlisted' => $isWishlisted,
        ]);
    }
}
