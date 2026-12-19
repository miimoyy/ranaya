<?php

namespace App\Http\Controllers\Umkm;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use App\Notifications\SystemNotification;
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

        $partnerPendingItems = ProductBundleItem::query()
            ->with(['bundle.business', 'bundle.items.product', 'product'])
            ->where('approval_status', ProductBundleItem::APPROVAL_PENDING)
            ->whereHas('product', fn ($q) => $q->where('business_id', $business->id))
            ->latest()
            ->get();

        // Bundel milik UMKM lain yang memuat produk usaha ini dan sudah
        // disetujui: mitra tetap dapat melihat status publik bundel sesudah
        // menyetujui (FR-41), bukan hanya saat permintaan masih pending.
        $partnerBundles = ProductBundle::query()
            ->with(['business', 'items.product'])
            ->where('business_id', '!=', $business->id)
            ->whereHas('items', fn ($q) => $q
                ->where('approval_status', ProductBundleItem::APPROVAL_APPROVED)
                ->whereHas('product', fn ($p) => $p->where('business_id', $business->id)))
            ->latest()
            ->get();

        // Bundel yang sudah pernah dipesan tidak dapat dihapus (FR-41).
        $orderedBundleIds = $bundles->getCollection()
            ->filter(fn (ProductBundle $bundle): bool => $bundle->hasBeenOrdered())
            ->pluck('id')
            ->all();

        return view('umkm.bundles.index', [
            'business' => $business,
            'bundles' => $bundles,
            'ownProducts' => $ownProducts,
            'partners' => $partners,
            'partnerProducts' => $partnerProducts,
            'partnerPendingItems' => $partnerPendingItems,
            'partnerBundles' => $partnerBundles,
            'orderedBundleIds' => $orderedBundleIds,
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
            'allocated_prices' => ['nullable', 'array'],
            'allocated_prices.*' => ['nullable', 'numeric', 'min:100'],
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

        $hasPartnerItems = $products->contains(fn (Product $product): bool => $product->business_id !== $business->id);
        $allocatedPrices = $validated['allocated_prices'] ?? [];

        $bundle = DB::transaction(function () use ($business, $validated, $partnerId, $products, $hasPartnerItems, $allocatedPrices): ProductBundle {
            $baseSlug = Str::slug($validated['name']) ?: 'paket';
            $slug = $baseSlug.'-'.Str::lower(Str::random(4));

            $bundle = $business->bundles()->create([
                'partner_business_id' => $partnerId,
                'name' => $validated['name'],
                'slug' => $slug,
                'description' => $validated['description'] ?? null,
                'bundle_price' => $validated['bundle_price'],
                'is_active' => ! $hasPartnerItems,
            ]);

            foreach ($products as $product) {
                $isOwn = $product->business_id === $business->id;
                $allocatedPrice = isset($allocatedPrices[$product->id]) && $allocatedPrices[$product->id] !== null
                    ? (float) $allocatedPrices[$product->id]
                    : (float) $product->price;

                $bundle->items()->create([
                    'product_id' => $product->id,
                    'quantity' => 1,
                    'allocated_price' => $allocatedPrice,
                    'approval_status' => $isOwn ? ProductBundleItem::APPROVAL_APPROVED : ProductBundleItem::APPROVAL_PENDING,
                    'approved_at' => $isOwn ? now() : null,
                ]);
            }

            // Penanda komposisi: bila produk terhapus permanen (FK cascade
            // menghapus baris item), jumlah item aktual menyimpang dari
            // penanda ini dan bundel tidak layak diaktifkan/dijual.
            $bundle->update(['expected_item_count' => $bundle->items()->count()]);

            return $bundle;
        });

        if ($hasPartnerItems && $partnerId !== null) {
            $partnerUser = BusinessProfile::query()->with('user')->find($partnerId)?->user;
            $partnerUser?->notify(new SystemNotification(
                'Persetujuan paket kolaborasi '.$bundle->name,
                $business->name.' mengajukan paket bundling dengan produk Anda. Setujui di menu Paket Bundling sebelum paket dijual.',
                route('umkm.bundles.index'),
                'boxes',
            ));

            return back()->with('success', 'Paket bundling dibuat dan menunggu persetujuan mitra UMKM sebelum aktif dijual.');
        }

        return back()->with('success', 'Paket bundling berhasil dibuat dan tampil di halaman toko.');
    }

    public function approveItem(Request $request, ProductBundleItem $item): RedirectResponse
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        $item->load(['product', 'bundle.business.user']);
        abort_unless($item->product?->business_id === $business->id, 403);

        $item->update([
            'approval_status' => ProductBundleItem::APPROVAL_APPROVED,
            'approved_at' => now(),
        ]);

        $bundle = $item->bundle?->fresh(['items.product', 'business.user']);

        if ($bundle && $bundle->hasAllItemsApproved()) {
            $bundle->update(['is_active' => true]);
            $bundle->refresh();
        }

        // Pesan ke mitra harus sama dengan keadaan bundel sesudah persetujuan:
        // bila bundel otomatis aktif, katakan aktif & tampil publik (FR-41).
        $isPublic = $bundle?->isPubliclyVisible() ?? false;

        $bundle?->business?->user?->notify(new SystemNotification(
            'Item bundel disetujui mitra',
            $business->name.' menyetujui produk '.$item->product->name.' pada paket '.$bundle->name.'.'
                .($isPublic ? ' Paket kini aktif dan tampil di katalog publik.' : ''),
            route('umkm.bundles.index'),
            'check-circle-2',
        ));

        return back()->with('success', $isPublic
            ? 'Produk disetujui. Paket '.$bundle->name.' kini aktif dan tampil di katalog publik.'
            : 'Produk disetujui untuk paket bundling. '.($bundle?->publicStatusDetail(false) ?? ''));
    }

    public function rejectItem(Request $request, ProductBundleItem $item): RedirectResponse
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        $item->load(['product', 'bundle.business.user']);
        abort_unless($item->product?->business_id === $business->id, 403);

        $item->update([
            'approval_status' => ProductBundleItem::APPROVAL_REJECTED,
            'approved_at' => null,
        ]);

        $item->bundle?->update(['is_active' => false]);

        $item->bundle?->business?->user?->notify(new SystemNotification(
            'Item bundel ditolak mitra',
            $business->name.' menolak produk '.$item->product->name.' pada paket '.$item->bundle->name.'.',
            route('umkm.bundles.index'),
            'x-circle',
        ));

        return back()->with('success', 'Permintaan produk untuk paket bundling ditolak.');
    }

    public function toggle(Request $request, ProductBundle $bundle): RedirectResponse
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        abort_unless($bundle->business_id === $business->id, 403);

        // Mengaktifkan (false → true) hanya boleh bila semua item disetujui
        // mitra, produknya tersedia & aktif, dan komposisi paket utuh.
        // Menonaktifkan selalu boleh.
        if (! $bundle->is_active) {
            $blockReason = $bundle->activationBlockReason();

            if ($blockReason !== null) {
                return back()->with('error', $blockReason);
            }
        }

        $bundle->update(['is_active' => ! $bundle->is_active]);

        return back()->with('success', $bundle->is_active
            ? 'Paket bundling diaktifkan dan tampil di halaman toko.'
            : 'Paket bundling dinonaktifkan.');
    }

    /**
     * Hapus bundel milik sendiri (FR-41). Bundel yang sudah pernah dipesan
     * tidak boleh dihapus agar riwayat pesanan tetap utuh — pemilik
     * diarahkan menonaktifkannya. Mitra bukan pemilik tidak dapat menghapus.
     */
    public function destroy(Request $request, ProductBundle $bundle): RedirectResponse
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        abort_unless($bundle->business_id === $business->id, 403);

        if ($bundle->hasBeenOrdered()) {
            return back()->with('error', 'Paket '.$bundle->name.' sudah pernah dipesan, jadi tidak dapat dihapus agar riwayat pesanan tetap utuh. Nonaktifkan paket bila tidak ingin dijual lagi.');
        }

        $bundleName = $bundle->name;

        DB::transaction(function () use ($bundle): void {
            $bundle->items()->delete();
            $bundle->delete();
        });

        return back()->with('success', 'Paket bundling '.$bundleName.' berhasil dihapus.');
    }
}
