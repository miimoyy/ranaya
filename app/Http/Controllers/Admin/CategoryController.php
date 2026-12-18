<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Category;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CategoryController extends Controller
{
    /**
     * @var array<string, string>
     */
    private const ICON_OPTIONS = [
        'gift' => 'Hadiah / Hampers',
        'cake' => 'Makanan & Kue',
        'package' => 'Kemasan / Paket',
        'scissors' => 'Kerajinan',
        'utensils' => 'Kuliner / Minuman',
        'sparkles' => 'Dekorasi / Acara',
        'leaf' => 'Organik / Alam',
        'tag' => 'Umum',
    ];

    public function index(): View
    {
        $categories = Category::query()
            ->withCount(['products', 'businessProfiles'])
            ->orderBy('name')
            ->get();

        return view('admin.categories.index', [
            'categories' => $categories,
            'iconOptions' => self::ICON_OPTIONS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'icon' => ['required', 'string', 'in:'.implode(',', array_keys(self::ICON_OPTIONS))],
        ], [], [
            'name' => 'nama kategori',
            'icon' => 'ikon',
        ]);

        $base = Str::slug($validated['name']) ?: 'kategori';
        $slug = $base;
        $i = 2;

        while (Category::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        $category = Category::create([
            'name' => $validated['name'],
            'slug' => $slug,
            'icon' => $validated['icon'],
        ]);

        AuditLog::record('category.created', $category, ['name' => $category->name]);

        return back()->with('success', "Kategori {$category->name} ditambahkan.");
    }

    public function update(Request $request, Category $category): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'icon' => ['required', 'string', 'in:'.implode(',', array_keys(self::ICON_OPTIONS))],
        ], [], [
            'name' => 'nama kategori',
            'icon' => 'ikon',
        ]);

        $category->update([
            'name' => $validated['name'],
            'icon' => $validated['icon'],
        ]);

        AuditLog::record('category.updated', $category, ['name' => $category->name]);

        return back()->with('success', "Kategori {$category->name} diperbarui.");
    }

    public function destroy(Category $category): RedirectResponse
    {
        if ($category->products()->exists() || $category->businessProfiles()->exists()) {
            return back()->with('error', 'Kategori tidak dapat dihapus karena masih digunakan produk atau UMKM.');
        }

        $name = $category->name;
        $category->delete();
        AuditLog::record('category.deleted', $category, ['name' => $name]);

        return back()->with('success', "Kategori {$name} dihapus.");
    }
}
