<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\DemandRequest;
use App\Models\Product;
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
            ->with(['business', 'primaryImage', 'category'])
            ->where('status', Product::STATUS_ACTIVE)
            ->whereHas('business', fn ($query) => $query->where('status', BusinessProfile::STATUS_APPROVED))
            ->latest()
            ->take(8)
            ->get();

        $businesses = BusinessProfile::query()
            ->with('category')
            ->withCount('products')
            ->where('status', BusinessProfile::STATUS_APPROVED)
            ->latest()
            ->take(4)
            ->get();

        return view('home', [
            'categories' => $categories,
            'products' => $products,
            'businesses' => $businesses,
            'openDemandCount' => DemandRequest::query()->where('status', DemandRequest::STATUS_OPEN)->count(),
            'approvedBusinessCount' => BusinessProfile::query()->where('status', BusinessProfile::STATUS_APPROVED)->count(),
            'activeProductCount' => Product::query()
                ->where('status', Product::STATUS_ACTIVE)
                ->whereHas('business', fn ($query) => $query->where('status', BusinessProfile::STATUS_APPROVED))
                ->count(),
        ]);
    }
}
