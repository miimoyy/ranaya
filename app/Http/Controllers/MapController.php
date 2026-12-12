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

        if ($request->filled('kategori')) {
            $selectedCategory = Category::query()->where('slug', $request->string('kategori'))->first();
        }

        $businesses = BusinessProfile::query()
            ->with('category')
            ->where('status', BusinessProfile::STATUS_APPROVED)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->when($selectedCategory, fn ($query) => $query->where('category_id', $selectedCategory->id))
            ->orderBy('name')
            ->get();

        $markers = $businesses->map(fn (BusinessProfile $business): array => [
            'name' => $business->name,
            'category' => $business->category?->name,
            'address' => $business->address,
            'city' => $business->city,
            'rating' => $business->averageRating(),
            'reviews' => $business->reviewsCount(),
            'lat' => (float) $business->latitude,
            'lng' => (float) $business->longitude,
            'url' => route('businesses.show', $business),
        ])->values();

        return view('map.index', [
            'categories' => Category::query()->orderBy('name')->get(),
            'selectedCategory' => $selectedCategory,
            'businesses' => $businesses,
            'markers' => $markers,
        ]);
    }
}
