<?php

namespace App\Http\Controllers\Umkm;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Models\Product;
use App\Models\ProductBundle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BundleController extends Controller
{
    public function index(Request $request): View
    {
        $business = $request->user()->businessProfile()->firstOrFail();

        $bundles = $business->bundles()
            ->with(['items.product', 'partnerBusiness'])
            ->latest()
            ->paginate(10);

        $ownProducts = $business->products()->where('status', Product::STATUS_ACTIVE)->orderBy('name')->get();
        $partners = BusinessProfile::query()
            ->where('status', BusinessProfile::STATUS_APPROVED)
            ->whereKeyNot($business->id)
            ->orderBy('name')
            ->get(['id', 'name', 'city']);

        $partnerProducts = Product::query()
            ->with('business:id,name')
            ->where('status', Product::STATUS_ACTIVE)
            ->where('business_id', '!=', $business->id)
            ->whereHas('business', fn ($q) => $q->where('status', BusinessProfile::STATUS_APPROVED))
            ->orderBy('name')
            ->take(50)
            ->get();

        return view('umkm.bundles.index', [
            'business' => $business,
            'bundles' => $bundles,
            'ownProducts' => $ownProducts,
            'partners' => $partners,
            'partnerProducts' => $partnerProducts,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        abort_unless($business->canSell(), 403, 'Usaha Anda belum aktif untuk membuat paket bundling.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'partner_business_id' => ['nullable', 'exists:business_profiles,id'],
            'description' => ['nullable', 'string', 'max:1000'],
            'bundle_price' => ['required', 'numeric', 'min:1000'],
            'product_ids' => ['required', 'array', 'min:2'],
            'product_ids.*' => ['required', 'exists:products,id'],
        ], [
            'product_ids.min' => 'Pilih minimal 2 produk untuk membuat paket bundling.',
        ], [
            'name' => 'nama paket',
            'bundle_price' => 'harga paket',
            'product_ids' => 'produk dalam paket',
        ]);

        $partnerId = filled($validated['partner_business_id'] ?? null)
            ? (int) $validated['partner_business_id']
            : null;
        $allowedBusinessIds = [$business->id];

        if ($partnerId !== null) {
            if ($partnerId === $business->id) {
                throw ValidationException::withMessages([
                    'partner_business_id' => 'Mitra kolaborasi tidak boleh usaha sendiri.',
                ]);
            }

            $partner = BusinessProfile::query()
                ->whereKey($partnerId)
                ->where('status', BusinessProfile::STATUS_APPROVED)
                ->first();

            if (! $partner) {
                throw ValidationException::withMessages([
                    'partner_business_id' => 'Mitra kolaborasi tidak ditemukan atau belum disetujui.',
                ]);
            }

            $allowedBusinessIds[] = $partner->id;
        }

        $productIds = array_values(array_unique(array_map('intval', $validated['product_ids'])));
        $products = Product::query()
            ->whereIn('id', $productIds)
            ->where('status', Product::STATUS_ACTIVE)
            ->get();

        $hasInvalidProduct = $products->count() !== count($productIds)
            || $products->contains(fn (Product $product): bool => ! in_array($product->business_id, $allowedBusinessIds, true));

        if ($hasInvalidProduct) {
            throw ValidationException::withMessages([
                'product_ids' => 'Produk paket hanya boleh berasal dari usaha Anda sendiri atau mitra kolaborasi yang dipilih dan berstatus aktif.',
            ]);
        }

        DB::transaction(function () use ($business, $validated, $partnerId, $productIds): void {
            $baseSlug = Str::slug($validated['name']) ?: 'paket';
            $slug = $baseSlug.'-'.Str::lower(Str::random(4));

            $bundle = $business->bundles()->create([
                'partner_business_id' => $partnerId,
                'name' => $validated['name'],
                'slug' => $slug,
                'description' => $validated['description'] ?? null,
                'bundle_price' => $validated['bundle_price'],
                'is_active' => true,
            ]);

            foreach ($productIds as $productId) {
                $bundle->items()->create([
                    'product_id' => (int) $productId,
                    'quantity' => 1,
                ]);
            }
        });

        return back()->with('success', 'Paket bundling berhasil dibuat dan tampil di halaman toko.');
    }

    public function toggle(Request $request, ProductBundle $bundle): RedirectResponse
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        abort_unless($bundle->business_id === $business->id, 403);

        $bundle->update(['is_active' => ! $bundle->is_active]);

        return back()->with('success', 'Status paket bundling diperbarui.');
    }
}
