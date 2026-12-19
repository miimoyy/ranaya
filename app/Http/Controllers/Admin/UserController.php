<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Models\BusinessSanction;
use App\Models\DemandRequest;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class UserController extends Controller
{
    private const OWNER_SUSPENSION_PREFIX = 'Akun pemilik ditangguhkan: ';

    public function index(Request $request): View
    {
        $users = User::query()
            ->when($request->filled('q'), function ($query) use ($request): void {
                $term = '%'.$request->string('q')->trim().'%';
                $query->where(fn ($inner) => $inner->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->when($request->filled('role'), fn ($query) => $query->where('role', $request->string('role')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'search' => $request->string('q')->toString(),
            'role' => $request->string('role')->toString(),
            'status' => $request->string('status')->toString(),
        ]);
    }

    public function show(User $user): View
    {
        $user->load(['businessProfile.category', 'addresses']);
        $user->loadCount('reports');

        $recentOrders = Order::query()
            ->where('user_id', $user->id)
            // FR-41b: items dimuat agar displayTotal() pesanan batal tidak N+1.
            ->with(['items', 'orderBusinesses'])
            ->withCount('items')
            ->latest()
            ->take(6)
            ->get();

        return view('admin.users.show', [
            'user' => $user,
            'recentOrders' => $recentOrders,
            'counts' => [
                'orders' => Order::query()->where('user_id', $user->id)->count(),
                'demands' => DemandRequest::query()->where('user_id', $user->id)->count(),
                'reviews' => Review::query()->where('user_id', $user->id)->count(),
                'reports' => $user->reports_count,
            ],
        ]);
    }

    public function suspend(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is($request->user()), 403, 'Anda tidak dapat menangguhkan akun sendiri.');

        $validated = $request->validate([
            'suspension_reason' => ['required', 'string', 'max:500'],
        ], [
            'suspension_reason.required' => 'Alasan penangguhan wajib diisi.',
        ], ['suspension_reason' => 'alasan penangguhan']);

        $user->update([
            'status' => User::STATUS_SUSPENDED,
            'suspension_reason' => $validated['suspension_reason'],
        ]);

        $business = $user->businessProfile;

        if ($business && $business->isApproved()) {
            $reason = self::OWNER_SUSPENSION_PREFIX.$validated['suspension_reason'];

            DB::transaction(function () use ($business, $request, $reason): void {
                $business->update([
                    'status' => BusinessProfile::STATUS_SUSPENDED,
                    'suspension_reason' => $reason,
                    'suspended_at' => now(),
                ]);

                BusinessSanction::create([
                    'business_id' => $business->id,
                    'admin_id' => $request->user()->id,
                    'type' => BusinessSanction::TYPE_SUSPEND,
                    'reason' => $reason,
                ]);
            });
        }

        return back()->with('success', "Akun {$user->name} ditangguhkan.");
    }

    public function reactivate(Request $request, User $user): RedirectResponse
    {
        $user->update([
            'status' => User::STATUS_ACTIVE,
            'suspension_reason' => null,
        ]);

        $business = $user->businessProfile;

        if ($business && $business->isSuspended() && str_starts_with((string) $business->suspension_reason, self::OWNER_SUSPENSION_PREFIX)) {
            DB::transaction(function () use ($business, $request): void {
                $business->update([
                    'status' => BusinessProfile::STATUS_APPROVED,
                    'suspension_reason' => null,
                    'suspended_at' => null,
                ]);

                BusinessSanction::create([
                    'business_id' => $business->id,
                    'admin_id' => $request->user()->id,
                    'type' => BusinessSanction::TYPE_UNSUSPEND,
                    'reason' => 'Akun pemilik diaktifkan kembali oleh admin.',
                ]);
            });
        }

        return back()->with('success', "Akun {$user->name} diaktifkan kembali.");
    }

    public function storeAdmin(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasAdminPermission('super'), 403, 'Hanya Super Admin yang dapat menambah akun admin.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'in:super,verification,finance,moderation'],
        ], [], [
            'name' => 'nama admin',
            'email' => 'email',
            'password' => 'kata sandi',
        ]);

        $admin = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => User::ROLE_ADMIN,
            'admin_permissions' => $validated['permissions'] ?? ['verification', 'moderation'],
            'status' => User::STATUS_ACTIVE,
        ]);

        return back()->with('success', "Akun admin {$admin->name} berhasil ditambahkan.");
    }
}
