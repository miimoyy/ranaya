<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MapController extends Controller
{
    public function index(Request $request): View
    {
        $selectedCategory = null;
        $search = trim($request->string('q')->toString());
        $openOnly = $request->boolean('buka');

        if ($request->filled('kategori')) {
            $selectedCategory = Category::query()->where('slug', $request->string('kategori'))->first();
        }

        $businesses = BusinessProfile::query()
            ->with('category')
            ->withCount(['products' => fn ($q) => $q->where('status', \App\Models\Product::STATUS_ACTIVE)])
            ->where('status', BusinessProfile::STATUS_APPROVED)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->when($selectedCategory, fn ($query) => $query->where('category_id', $selectedCategory->id))
            ->when($openOnly, fn ($query) => $query->where('is_on_holiday', false))
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.$search.'%';
                $query->where(fn ($inner) => $inner
                    ->where('name', 'like', $term)
                    ->orWhere('city', 'like', $term)
                    ->orWhere('address', 'like', $term));
            })
            ->orderBy('name')
            ->get();

        $markers = $businesses->map(fn (BusinessProfile $business): array => [
            'name' => $business->name,
            'category' => $business->category?->name,
            'address' => $business->address,
            'city' => $business->city,
            'products_count' => $business->products_count,
            'is_on_holiday' => (bool) $business->is_on_holiday,
            'rating' => $business->averageRating(),
            'reviews' => $business->reviewsCount(),
            'lat' => (float) $business->latitude,
            'lng' => (float) $business->longitude,
            'url' => route('businesses.show', $business),
        ])->values();

        return view('map.index', [
            'categories' => Category::query()->orderBy('name')->get(),
            'selectedCategory' => $selectedCategory,
            'search' => $search,
            'openOnly' => $openOnly,
            'businesses' => $businesses,
            'markers' => $markers,
        ]);
    }
}
