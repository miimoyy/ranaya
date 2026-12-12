<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\Product;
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

        $products = Product::query()
            ->with(['business', 'primaryImage', 'category'])
            ->where('status', Product::STATUS_ACTIVE)
            ->whereHas('business', fn ($query) => $query->where('status', BusinessProfile::STATUS_APPROVED))
            ->when($request->filled('q'), function ($query) use ($request): void {
                $term = '%'.$request->string('q')->trim()->toString().'%';
                $query->where(fn ($inner) => $inner->where('name', 'like', $term)->orWhere('description', 'like', $term));
            })
            ->when($selectedCategory, fn ($query) => $query->where('category_id', $selectedCategory->id))
            ->when($sort === 'harga-rendah', fn ($query) => $query->orderBy('price'))
            ->when($sort === 'harga-tinggi', fn ($query) => $query->orderByDesc('price'))
            ->when(! in_array($sort, ['harga-rendah', 'harga-tinggi'], true), fn ($query) => $query->latest())
            ->paginate(12)
            ->withQueryString();

        return view('catalog.index', [
            'categories' => Category::query()->orderBy('name')->get(),
            'products' => $products,
            'selectedCategory' => $selectedCategory,
            'search' => $request->string('q')->toString(),
            'sort' => $sort,
        ]);
    }
}
