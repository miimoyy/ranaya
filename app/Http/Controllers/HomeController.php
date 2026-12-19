<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\DemandRequest;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\Voucher;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        $categories = Category::query()
            ->withCount(['products' => fn ($query) => $query->where('status', Product::STATUS_ACTIVE)])
            ->orderBy('name')
            ->get();

        $products = Product::query()
            ->with(['business', 'primaryImage', 'category', 'variants'])
            ->withCount('reviews')
            ->withAvg('reviews', 'rating')
            ->where('status', Product::STATUS_ACTIVE)
            ->whereHas('business', fn ($query) => $query->where('status', BusinessProfile::STATUS_APPROVED))
            ->latest()
            ->take(8)
            ->get();

        $bundles = ProductBundle::query()
            ->with(['business', 'partnerBusiness', 'items.product.primaryImage'])
            ->where('is_active', true)
            ->whereHas('business', fn ($query) => $query->where('status', BusinessProfile::STATUS_APPROVED))
            ->latest()
            ->take(3)
            ->get();

        $businesses = BusinessProfile::query()
            ->with('category')
            ->withCount('products')
            ->where('status', BusinessProfile::STATUS_APPROVED)
            ->latest()
            ->take(4)
            ->get();

        $activeEvents = Voucher::query()
            ->withCount('participatingBusinesses')
            ->where('is_event', true)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->latest()
            ->take(3)
            ->get();

        return view('home', [
            'categories' => $categories,
            'products' => $products,
            'bundles' => $bundles,
            'businesses' => $businesses,
            'activeEvents' => $activeEvents,
            'openDemandCount' => DemandRequest::query()->where('status', DemandRequest::STATUS_OPEN)->count(),
            'approvedBusinessCount' => BusinessProfile::query()->where('status', BusinessProfile::STATUS_APPROVED)->count(),
            'activeProductCount' => Product::query()
                ->where('status', Product::STATUS_ACTIVE)
                ->whereHas('business', fn ($query) => $query->where('status', BusinessProfile::STATUS_APPROVED))
                ->count(),
        ]);
    }
}
