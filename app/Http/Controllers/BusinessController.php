<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Models\Product;
use Illuminate\View\View;

class BusinessController extends Controller
{
    public function show(BusinessProfile $business): View
    {
        abort_unless($business->isApproved() || $business->isSuspended(), 404);

        $business->load('category');
        $frozen = $business->isSuspended();

        $products = Product::query()
            ->with(['primaryImage', 'category'])
            ->where('business_id', $business->id)
            ->where('status', Product::STATUS_ACTIVE)
            ->when($frozen, fn ($query) => $query->whereRaw('1 = 0'))
            ->latest()
            ->paginate(12);

        return view('business.show', [
            'business' => $business,
            'products' => $products,
            'frozen' => $frozen,
            'reviews' => $business->reviews()->with('customer')->take(12)->get(),
            'averageRating' => $business->averageRating(),
            'reviewCount' => $business->reviewsCount(),
            'followersCount' => $business->followers()->count(),
            'isFollowing' => auth()->check() && $business->followers()->where('user_id', auth()->id())->exists(),
            'bundles' => $business->bundles()->with(['items.product', 'partnerBusiness'])->where('is_active', true)->get(),
        ]);
    }
}
