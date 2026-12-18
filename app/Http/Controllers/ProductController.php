<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Models\Product;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function show(Product $product): View
    {
        abort_unless($product->isActive() && $product->business->isApproved(), 404);

        $product->load(['images', 'business.category', 'category', 'activeVariants']);

        $related = Product::query()
            ->with(['business', 'primaryImage'])
            ->where('category_id', $product->category_id)
            ->whereKeyNot($product->id)
            ->where('status', Product::STATUS_ACTIVE)
            ->whereHas('business', fn ($query) => $query->where('status', BusinessProfile::STATUS_APPROVED))
            ->take(4)
            ->get();

        $otherProducts = Product::query()
            ->with('primaryImage')
            ->where('business_id', $product->business_id)
            ->whereKeyNot($product->id)
            ->where('status', Product::STATUS_ACTIVE)
            ->take(4)
            ->get();

        return view('catalog.show', [
            'product' => $product,
            'related' => $related,
            'otherProducts' => $otherProducts,
        ]);
    }
}
