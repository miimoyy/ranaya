<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BusinessController extends Controller
{
    public function show(Request $request, BusinessProfile $business): View
    {
        abort_unless($business->isApproved() || $business->isSuspended(), 404);

        $business->load('category');
        $frozen = $business->isSuspended();
        $search = trim($request->string('q')->toString());
        $sort = $request->string('urut')->toString();
        $ratingFilter = $request->integer('ulasan_rating') ?: null;

        $products = Product::query()
            ->with(['business', 'primaryImage', 'category', 'variants'])
            ->withCount('reviews')
            ->withAvg('reviews', 'rating')
            ->where('business_id', $business->id)
            ->where('status', Product::STATUS_ACTIVE)
            ->when($frozen, fn ($query) => $query->whereRaw('1 = 0'))
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->when($sort === 'harga-rendah', fn ($query) => $query->orderBy('price'))
            ->when($sort === 'harga-tinggi', fn ($query) => $query->orderByDesc('price'))
            ->when($sort === 'terlaris', fn ($query) => $query->orderByDesc('sold_count')->latest())
            ->when(! in_array($sort, ['harga-rendah', 'harga-tinggi', 'terlaris'], true), fn ($query) => $query->latest())
            ->paginate(12)
            ->withQueryString();

        // Daftar ulasan memakai sumber yang sama dengan rating toko
        // (termasuk ulasan legacy yang business_id-nya masih toko lama).
        $reviews = $business->storeReviewsQuery()
            ->with(['customer', 'product'])
            ->when($ratingFilter, fn ($q, $r) => $q->where('rating', $r))
            ->latest()
            ->take(12)
            ->get();

        return view('business.show', [
            'business' => $business,
            'products' => $products,
            'frozen' => $frozen,
            'search' => $search,
            'sort' => $sort,
            'ratingFilter' => $ratingFilter,
            'reviews' => $reviews,
            'averageRating' => $business->averageRating(),
            'reviewCount' => $business->reviewsCount(),
            'followersCount' => $business->followers()->count(),
            'isFollowing' => auth()->check() && $business->followers()->where('user_id', auth()->id())->exists(),
            'bundles' => $business->bundles()->with(['items.product', 'partnerBusiness'])->where('is_active', true)->get(),
        ]);
    }
}
