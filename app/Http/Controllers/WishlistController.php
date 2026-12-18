<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Models\Product;
use App\Models\Wishlist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class WishlistController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $wishlists = Wishlist::query()
            ->with(['product' => fn ($query) => $query->with(['business', 'primaryImage', 'category'])])
            ->where('user_id', $user->id)
            ->whereHas('product', fn ($query) => $query
                ->where('status', Product::STATUS_ACTIVE)
                ->whereHas('business', fn ($b) => $b->where('status', BusinessProfile::STATUS_APPROVED)))
            ->latest()
            ->paginate(12);

        $followedBusinesses = $user->followedBusinesses()
            ->with(['business' => fn ($q) => $q->with('category')])
            ->latest()
            ->get()
            ->pluck('business')
            ->filter();

        return view('wishlist.index', [
            'wishlists' => $wishlists,
            'followedBusinesses' => $followedBusinesses,
        ]);
    }

    public function toggle(Request $request, Product $product): RedirectResponse
    {
        abort_unless($product->isActive() && $product->business?->isApproved(), 404);

        $existing = Wishlist::query()
            ->where('user_id', $request->user()->id)
            ->where('product_id', $product->id)
            ->first();

        if ($existing) {
            $existing->delete();

            return back()->with('success', "{$product->name} dihapus dari favorit.");
        }

        Wishlist::query()->create([
            'user_id' => $request->user()->id,
            'product_id' => $product->id,
        ]);

        return back()->with('success', "{$product->name} disimpan ke favorit.");
    }
}
