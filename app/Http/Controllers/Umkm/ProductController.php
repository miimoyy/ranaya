<?php

namespace App\Http\Controllers\Umkm;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductImage;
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
            ->with(['category', 'primaryImage'])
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
                'stock' => $validated['stock'],
                'status' => $validated['status'],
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
            'product' => $product->load('images'),
            'categories' => Category::query()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        Gate::authorize('update', $product);

        $validated = $this->validateProduct($request);
        $business = $request->user()->businessProfile;

        DB::transaction(function () use ($validated, $product, $business, $request): void {
            $stockBefore = $product->stock;

            $product->update([
                'category_id' => $validated['category_id'],
                'name' => $validated['name'],
                'description' => $validated['description'] ?? null,
                'cost_price' => $validated['cost_price'] ?? null,
                'price' => $validated['price'],
                'stock' => $validated['stock'],
                'status' => $validated['status'],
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

            $this->storeImages($product, $request->file('images', []));

            if ($request->boolean('remove_images')) {
                $product->images()->get()->each(function (ProductImage $image): void {
                    Storage::disk('public')->delete($image->path);
                    $image->delete();
                });
            }
        });

        return redirect()
            ->route('umkm.products.index')
            ->with('success', "Produk {$product->name} berhasil diperbarui.");
    }

    public function destroy(Product $product): RedirectResponse
    {
        Gate::authorize('delete', $product);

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
            'stock' => ['required', 'integer', 'min:0', 'max:1000000'],
            'status' => ['required', 'in:active,inactive'],
            'images' => ['nullable', 'array', 'max:4'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
            'remove_images' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Nama produk wajib diisi.',
            'price.required' => 'Harga jual wajib diisi.',
            'price.min' => 'Harga minimal Rp 100.',
            'images.*.image' => 'File foto harus berupa gambar.',
            'images.*.mimes' => 'Format foto harus JPG, PNG, atau WebP.',
            'images.*.max' => 'Ukuran foto maksimal 3 MB.',
        ], [
            'name' => 'nama produk',
            'category_id' => 'kategori',
            'description' => 'deskripsi',
            'cost_price' => 'harga beli',
            'price' => 'harga jual',
            'stock' => 'stok',
            'status' => 'status',
            'images' => 'foto produk',
        ]);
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
