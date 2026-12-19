<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\Review;
use App\Models\Voucher;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function index(Request $request): View
    {
        $selectedCategory = null;

        if ($request->filled('kategori')) {
            $selectedCategory = Category::query()->where('slug', $request->string('kategori'))->first();
        }

        $sort = $request->string('urut')->toString();
        $city = trim($request->string('kota')->toString());
        $minPrice = $request->filled('harga_min') ? (float) $request->input('harga_min') : null;
        $maxPrice = $request->filled('harga_max') ? (float) $request->input('harga_max') : null;
        $inStockOnly = $request->boolean('stok');
        $promoOnly = $request->boolean('promo');
        $preorderOnly = $request->boolean('po');
        $minRating = $request->filled('rating') ? (float) $request->input('rating') : null;

        $products = Product::query()
            ->with(['business', 'primaryImage', 'category', 'variants'])
            ->withCount('reviews')
            ->withAvg('reviews', 'rating')
            ->where('status', Product::STATUS_ACTIVE)
            ->whereHas('business', function ($query) use ($city, $minRating): void {
                $query->where('status', BusinessProfile::STATUS_APPROVED)
                    ->when($city !== '', fn ($q) => $q->whereRaw('INSTR(LOWER(city), ?) > 0', [mb_strtolower($city)]))
                    // Filter rating toko memakai definisi ulasan toko yang
                    // sama dengan tampilan (bukan cache rating_avg). CAST
                    // menjaga perbandingan tetap numerik di semua driver.
                    ->when($minRating !== null, fn ($q) => $q->whereRaw(BusinessProfile::storeRatingAvgSubquery().' >= CAST(? AS DECIMAL(10, 2))', [$minRating]));
            })
            ->when($request->filled('q'), function ($query) use ($request): void {
                $term = '%'.$request->string('q')->trim()->toString().'%';
                $query->where(fn ($inner) => $inner
                    ->where('name', 'like', $term)
                    ->orWhere('description', 'like', $term)
                    ->orWhereHas('business', fn ($b) => $b->where('name', 'like', $term)->orWhere('city', 'like', $term)));
            })
            ->when($selectedCategory, fn ($query) => $query->where('category_id', $selectedCategory->id))
            ->when($minPrice !== null, fn ($query) => $query->where('price', '>=', $minPrice))
            ->when($maxPrice !== null, fn ($query) => $query->where('price', '<=', $maxPrice))
            ->when($inStockOnly, fn ($query) => $query->where(fn ($q) => $q->where('stock', '>', 0)->orWhereHas('variants', fn ($v) => $v->where('is_active', true)->where('stock', '>', 0))))
            ->when($promoOnly, fn ($query) => $query->whereNotNull('compare_at_price')->whereColumn('compare_at_price', '>', 'price'))
            ->when($preorderOnly, fn ($query) => $query->where('is_preorder', true))
            ->when($sort === 'harga-rendah', fn ($query) => $query->orderBy('price'))
            ->when($sort === 'harga-tinggi', fn ($query) => $query->orderByDesc('price'))
            ->when($sort === 'terlaris', fn ($query) => $query->orderByDesc('sold_count')->latest())
            ->when($sort === 'rating', fn ($query) => $query->orderByDesc(
                Review::query()->selectRaw('COALESCE(AVG(rating), 0)')->whereColumn('product_id', 'products.id')
            )->latest())
            ->when(! in_array($sort, ['harga-rendah', 'harga-tinggi', 'terlaris', 'rating'], true), fn ($query) => $query->latest())
            ->paginate(12)
            ->withQueryString();

        // Pencarian katalog juga menyertakan paket bundling yang cocok
        // (nama paket, deskripsi, nama produk isi paket, atau nama toko).
        $searchTerm = trim($request->string('q')->toString());
        $bundles = collect();

        if ($searchTerm !== '') {
            $term = '%'.$searchTerm.'%';

            $bundles = ProductBundle::query()
                ->with(['business', 'partnerBusiness', 'items.product'])
                ->where('is_active', true)
                ->whereHas('business', function ($query) use ($city): void {
                    $query->where('status', BusinessProfile::STATUS_APPROVED)
                        ->when($city !== '', fn ($q) => $q->whereRaw('INSTR(LOWER(city), ?) > 0', [mb_strtolower($city)]));
                })
                ->where(fn ($query) => $query
                    ->where('name', 'like', $term)
                    ->orWhere('description', 'like', $term)
                    ->orWhereHas('business', fn ($b) => $b->where('name', 'like', $term))
                    ->orWhereHas('items.product', fn ($p) => $p->where('name', 'like', $term)))
                ->when($selectedCategory, fn ($query) => $query->whereHas('items.product', fn ($p) => $p->where('category_id', $selectedCategory->id)))
                ->when($minPrice !== null, fn ($query) => $query->where('bundle_price', '>=', $minPrice))
                ->when($maxPrice !== null, fn ($query) => $query->where('bundle_price', '<=', $maxPrice))
                ->latest()
                ->take(12)
                ->get()
                ->filter(fn (ProductBundle $bundle): bool => $bundle->hasAllItemsApproved())
                ->values();
        }

        $cities = BusinessProfile::query()
            ->where('status', BusinessProfile::STATUS_APPROVED)
            ->distinct()
            ->orderBy('city')
            ->pluck('city');

        $activeEvents = Voucher::query()
            ->withCount('participatingBusinesses')
            ->where('is_event', true)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->latest()
            ->take(2)
            ->get();

        return view('catalog.index', [
            'categories' => Category::query()->orderBy('name')->get(),
            'cities' => $cities,
            'products' => $products,
            'bundles' => $bundles,
            'activeEvents' => $activeEvents,
            'selectedCategory' => $selectedCategory,
            'search' => $request->string('q')->toString(),
            'sort' => $sort,
            'selectedCity' => $city,
            'minPrice' => $minPrice,
            'maxPrice' => $maxPrice,
            'inStockOnly' => $inStockOnly,
            'promoOnly' => $promoOnly,
            'preorderOnly' => $preorderOnly,
            'minRating' => $minRating,
        ]);
    }
}
