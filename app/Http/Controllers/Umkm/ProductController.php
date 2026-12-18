<?php

namespace App\Http\Controllers\Umkm;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductBundle;
use App\Models\ProductBundleItem;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $business = $request->user()->businessProfile()->firstOrFail();

        $products = Product::query()
            ->with(['category', 'primaryImage', 'variants'])
            ->where('business_id', $business->id)
            ->when($request->filled('q'), fn ($query) => $query->where('name', 'like', '%'.$request->string('q').'%'))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('umkm.products.index', [
            'business' => $business,
            'products' => $products,
            'search' => $request->string('q')->toString(),
            'status' => $request->string('status')->toString(),
        ]);
    }

    public function movements(Request $request, Product $product): View
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        abort_unless($product->business_id === $business->id, 403);

        $movements = $product->inventoryMovements()
            ->with('order')
            ->latest()
            ->paginate(20);

        return view('umkm.products.movements', [
            'business' => $business,
            'product' => $product,
            'movements' => $movements,
        ]);
    }

    public function create(Request $request): View
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        abort_unless($business->canSell(), 403, 'Usaha Anda belum aktif untuk berjualan.');

        return view('umkm.products.form', [
            'business' => $business,
            'product' => new Product,
            'categories' => Category::query()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        abort_unless($business->canSell(), 403, 'Usaha Anda belum aktif untuk berjualan.');

        $validated = $this->validateProduct($request);

        $product = DB::transaction(function () use ($validated, $business, $request): Product {
            $product = Product::create([
                'business_id' => $business->id,
                'category_id' => $validated['category_id'],
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'cost_price' => $validated['cost_price'] ?? null,
                'price' => $validated['price'],
                'compare_at_price' => $validated['compare_at_price'] ?? null,
                'stock' => $validated['stock'],
                'status' => $validated['status'],
                'is_preorder' => $request->boolean('is_preorder'),
                'preorder_days' => $request->boolean('is_preorder') ? ($validated['preorder_days'] ?? 3) : null,
            ]);

            if ($product->stock > 0) {
                InventoryMovement::create([
                    'product_id' => $product->id,
                    'business_id' => $business->id,
                    'type' => InventoryMovement::TYPE_IN,
                    'quantity' => $product->stock,
                    'note' => 'Stok awal produk',
                ]);
            }

            $this->syncVariants($product, $validated['variants'] ?? []);
            $this->storeImages($product, $request->file('images', []));

            return $product;
        });

        return redirect()
            ->route('umkm.products.index')
            ->with('success', "Produk {$product->name} berhasil ditambahkan.");
    }

    public function edit(Request $request, Product $product): View
    {
        Gate::authorize('update', $product);
        abort_unless($request->user()->businessProfile?->canSell(), 403, 'Usaha Anda belum aktif untuk berjualan.');

        return view('umkm.products.form', [
            'business' => $request->user()->businessProfile,
            'product' => $product->load(['images', 'variants']),
            'categories' => Category::query()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        Gate::authorize('update', $product);

        $validated = $this->validateProduct($request);

        if ($product->moderation_reason !== null && $validated['status'] === Product::STATUS_ACTIVE) {
            return back()
                ->withInput()
                ->withErrors(['status' => 'Produk ini dinonaktifkan oleh admin ('.$product->moderation_reason.'). Hanya admin yang dapat mengaktifkannya kembali.']);
        }

        $business = $request->user()->businessProfile;
        $newImages = $request->file('images', []);

        $removeAll = $request->boolean('remove_images');
        $removeIds = collect($validated['remove_image_ids'] ?? [])->map(fn ($id): int => (int) $id)->filter()->all();
        $existingCount = $product->images()->count();
        $removingCount = $removeAll
            ? $existingCount
            : ($removeIds !== [] ? $product->images()->whereIn('id', $removeIds)->count() : 0);

        if (($existingCount - $removingCount + count($newImages)) > 4) {
            return back()
                ->withInput()
                ->withErrors(['images' => 'Total foto produk maksimal 4 file. Hapus sebagian foto lama terlebih dahulu.']);
        }

        DB::transaction(function () use ($validated, $product, $business, $newImages, $removeAll, $removeIds, $request): void {
            $stockBefore = $product->stock;

            $product->update([
                'category_id' => $validated['category_id'],
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'cost_price' => $validated['cost_price'] ?? null,
                'price' => $validated['price'],
                'compare_at_price' => $validated['compare_at_price'] ?? null,
                'stock' => $validated['stock'],
                'status' => $validated['status'],
                'is_preorder' => $request->boolean('is_preorder'),
                'preorder_days' => $request->boolean('is_preorder') ? ($validated['preorder_days'] ?? 3) : null,
            ]);

            if ($stockBefore !== (int) $validated['stock']) {
                $difference = (int) $validated['stock'] - $stockBefore;

                InventoryMovement::create([
                    'product_id' => $product->id,
                    'business_id' => $business->id,
                    'type' => $difference > 0 ? InventoryMovement::TYPE_IN : InventoryMovement::TYPE_OUT,
                    'quantity' => abs($difference),
                    'note' => 'Penyesuaian stok manual',
                ]);
            }

            $this->syncVariants($product, $validated['variants'] ?? []);

            if ($removeAll) {
                $product->images()->get()->each(function (ProductImage $image): void {
                    Storage::disk('public')->delete($image->path);
                    $image->delete();
                });
            } elseif ($removeIds !== []) {
                $product->images()->whereIn('id', $removeIds)->get()->each(function (ProductImage $image): void {
                    Storage::disk('public')->delete($image->path);
                    $image->delete();
                });
            }

            $this->storeImages($product, $newImages);
        });

        return redirect()
            ->route('umkm.products.index')
            ->with('success', "Produk {$product->name} berhasil diperbarui.");
    }

    public function destroy(Product $product): RedirectResponse
    {
        Gate::authorize('delete', $product);

        $affectedBundleIds = ProductBundleItem::query()
            ->where('product_id', $product->id)
            ->pluck('product_bundle_id')
            ->unique()
            ->all();

        if ($affectedBundleIds !== []) {
            ProductBundle::query()
                ->whereIn('id', $affectedBundleIds)
                ->update(['is_active' => false]);
        }

        if ($product->orderItems()->exists()) {
            $product->update(['status' => Product::STATUS_INACTIVE]);

            return redirect()
                ->route('umkm.products.index')
                ->with('success', 'Produk sudah pernah dipesan, jadi dinonaktifkan (tidak dihapus) agar riwayat pesanan tetap utuh.');
        }

        $product->images()->get()->each(fn (ProductImage $image) => Storage::disk('public')->delete($image->path));
        $product->delete();

        return redirect()->route('umkm.products.index')->with('success', 'Produk dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateProduct(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'category_id' => ['required', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:3000'],
            'cost_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'price' => ['required', 'numeric', 'min:100', 'max:999999999'],
            'compare_at_price' => ['nullable', 'numeric', 'gt:price', 'max:999999999'],
            'stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'status' => ['required', 'in:active,inactive'],
            'is_preorder' => ['nullable', 'boolean'],
            'preorder_days' => ['nullable', 'integer', 'min:1', 'max:60'],
            'images' => ['nullable', 'array', 'max:4'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'remove_images' => ['nullable', 'boolean'],
            'remove_image_ids' => ['nullable', 'array'],
            'remove_image_ids.*' => ['integer'],
            'variants' => ['nullable', 'array', 'max:15'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.name' => ['nullable', 'string', 'max:120'],
            'variants.*.sku' => ['nullable', 'string', 'max:60'],
            'variants.*.price' => ['nullable', 'numeric', 'min:100'],
            'variants.*.stock' => ['nullable', 'integer', 'min:0'],
        ], [
            'name.required' => 'Nama produk wajib diisi.',
            'price.required' => 'Harga jual wajib diisi.',
            'price.min' => 'Harga minimal Rp 100.',
            'compare_at_price.gt' => 'Harga coret harus lebih tinggi dari harga jual.',
            'images.*.image' => 'File foto harus berupa gambar.',
            'images.*.mimes' => 'Format foto harus JPG, PNG, atau WebP.',
            'images.*.max' => 'Ukuran foto maksimal 3 MB.',
        ], [
            'name' => 'nama produk',
            'category_id' => 'kategori',
            'description' => 'deskripsi',
            'cost_price' => 'harga beli',
            'price' => 'harga jual',
            'compare_at_price' => 'harga coret',
            'stock' => 'stok',
            'status' => 'status',
            'images' => 'foto produk',
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $variantsInput
     */
    private function syncVariants(Product $product, array $variantsInput): void
    {
        $keptIds = [];

        foreach ($variantsInput as $row) {
            $name = trim((string) ($row['name'] ?? ''));

            if ($name === '') {
                continue;
            }

            $variantId = isset($row['id']) ? (int) $row['id'] : null;
            $payload = [
                'name' => $name,
                'sku' => trim((string) ($row['sku'] ?? '')) ?: null,
                'price' => (float) ($row['price'] ?? $product->price),
                'stock' => (int) ($row['stock'] ?? 0),
                'is_active' => true,
            ];

            if ($variantId) {
                $existing = ProductVariant::query()->where('product_id', $product->id)->find($variantId);

                if ($existing) {
                    $existing->update($payload);
                    $keptIds[] = $existing->id;

                    continue;
                }
            }

            $created = $product->variants()->create($payload);
            $keptIds[] = $created->id;
        }

        if ($product->variants()->exists()) {
            $removedVariants = $product->variants()->whereNotIn('id', $keptIds)->get();
            $usedVariantIds = OrderItem::query()
                ->whereNotNull('product_variant_id')
                ->whereIn('product_variant_id', $removedVariants->pluck('id'))
                ->pluck('product_variant_id')
                ->all();

            foreach ($removedVariants as $variant) {
                if (in_array($variant->id, $usedVariantIds, true)) {
                    // Keep variants that already appear in orders so cancellation/restock still works.
                    $variant->update(['is_active' => false]);
                } else {
                    $variant->delete();
                }
            }
        }
    }

    /**
     * @param  array<int, UploadedFile>  $images
     */
    private function storeImages(Product $product, array $images): void
    {
        $sort = (int) $product->images()->max('sort_order');

        foreach ($images as $image) {
            $path = $image->store('products', 'public');

            ProductImage::create([
                'product_id' => $product->id,
                'path' => $path,
                'sort_order' => ++$sort,
            ]);
        }
    }
}
