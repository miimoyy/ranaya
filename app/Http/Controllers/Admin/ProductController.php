<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $products = Product::query()
            ->with(['business', 'category', 'primaryImage'])
            ->when($request->filled('q'), fn ($query) => $query->where('name', 'like', '%'.$request->string('q').'%'))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('admin.products.index', [
            'products' => $products,
            'search' => $request->string('q')->toString(),
            'status' => $request->string('status')->toString(),
        ]);
    }

    public function toggle(Product $product): RedirectResponse
    {
        $product->update([
            'status' => $product->isActive() ? Product::STATUS_INACTIVE : Product::STATUS_ACTIVE,
        ]);

        return back()->with('success', "Produk {$product->name} berhasil diubah statusnya menjadi {$product->status}.");
    }
}
