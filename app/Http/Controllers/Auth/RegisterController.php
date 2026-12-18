<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Models\Category;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register', [
            'categories' => Category::query()->orderBy('name')->get(),
            'selectedRole' => old('role', request('role', User::ROLE_CUSTOMER)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'role' => ['required', Rule::in([User::ROLE_CUSTOMER, User::ROLE_UMKM])],
            'business_name' => ['required_if:role,umkm', 'nullable', 'string', 'max:120'],
            'business_category_id' => ['required_if:role,umkm', 'nullable', 'exists:categories,id'],
            'business_city' => ['nullable', 'string', 'max:60'],
            'business_address' => ['nullable', 'string', 'max:255'],
            'business_description' => ['nullable', 'string', 'max:1000'],
        ], [
            'business_name.required_if' => 'Nama usaha wajib diisi untuk akun UMKM.',
            'business_category_id.required_if' => 'Kategori usaha wajib dipilih untuk akun UMKM.',
        ]);

        $user = DB::transaction(function () use ($data): User {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
                'role' => $data['role'],
                'password' => $data['password'],
            ]);

            if ($data['role'] === User::ROLE_UMKM) {
                BusinessProfile::create([
                    'user_id' => $user->id,
                    'category_id' => $data['business_category_id'],
                    'name' => $data['business_name'],
                    'slug' => $this->uniqueSlug($data['business_name']),
                    'description' => $data['business_description'] ?? null,
                    'address' => $data['business_address'] ?? null,
                    'city' => normalize_city($data['business_city'] ?? null),
                    'phone' => $data['phone'] ?? null,
                    'status' => BusinessProfile::STATUS_PENDING,
                ]);
            }

            return $user;
        });

        Auth::login($user);

        if ($user->isUmkm()) {
            $pendingBusiness = $user->businessProfile;

            $admins = User::query()->where('role', User::ROLE_ADMIN)->get();

            foreach ($admins as $admin) {
                $admin->notify(new SystemNotification(
                    'UMKM baru menunggu verifikasi',
                    $pendingBusiness->name.' dari '.$pendingBusiness->city.' mendaftar dan menunggu verifikasi.',
                    route('admin.businesses.show', $pendingBusiness),
                    'store',
                ));
            }
        }

        return redirect()
            ->route($user->isUmkm() ? 'umkm.dashboard' : 'home')
            ->with('success', $user->isUmkm()
                ? 'Akun UMKM dibuat. Lengkapi profil usaha dan tunggu verifikasi admin.'
                : 'Selamat datang di RANAYA.');
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'usaha';
        $slug = $base;
        $counter = 2;

        while (BusinessProfile::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }
}
