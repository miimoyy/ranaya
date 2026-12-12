<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Models\BusinessSanction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BusinessController extends Controller
{
    public function index(Request $request): View
    {
        $businesses = BusinessProfile::query()
            ->with(['user', 'category'])
            ->withCount(['products', 'sanctions', 'reports'])
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('q'), fn ($query) => $query->where('name', 'like', '%'.$request->string('q').'%'))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('admin.businesses.index', [
            'businesses' => $businesses,
            'status' => $request->string('status')->toString(),
            'search' => $request->string('q')->toString(),
        ]);
    }

    public function show(BusinessProfile $business): View
    {
        $business->load(['user', 'category', 'sanctions.admin']);
        $business->loadCount('products');

        return view('admin.businesses.show', ['business' => $business]);
    }

    public function approve(BusinessProfile $business): RedirectResponse
    {
        $business->update([
            'status' => BusinessProfile::STATUS_APPROVED,
            'rejection_reason' => null,
            'suspension_reason' => null,
            'suspended_at' => null,
            'approved_at' => now(),
        ]);

        return back()->with('success', "Usaha {$business->name} diverifikasi.");
    }

    public function reject(Request $request, BusinessProfile $business): RedirectResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:500'],
        ], [
            'rejection_reason.required' => 'Alasan penolakan wajib diisi.',
        ], ['rejection_reason' => 'alasan penolakan']);

        $business->update([
            'status' => BusinessProfile::STATUS_REJECTED,
            'rejection_reason' => $validated['rejection_reason'],
            'approved_at' => null,
        ]);

        return back()->with('success', "Usaha {$business->name} ditolak. Alasan sudah dicatat.");
    }

    public function suspend(Request $request, BusinessProfile $business): RedirectResponse
    {
        abort_if($business->isSuspended(), 422, 'Usaha ini sudah ditangguhkan.');

        $validated = $request->validate([
            'suspension_reason' => ['required', 'string', 'max:1000'],
        ], [
            'suspension_reason.required' => 'Alasan penangguhan wajib diisi.',
        ], ['suspension_reason' => 'alasan penangguhan']);

        DB::transaction(function () use ($business, $request, $validated): void {
            $business->update([
                'status' => BusinessProfile::STATUS_SUSPENDED,
                'suspension_reason' => $validated['suspension_reason'],
                'suspended_at' => now(),
            ]);

            BusinessSanction::create([
                'business_id' => $business->id,
                'admin_id' => $request->user()->id,
                'type' => BusinessSanction::TYPE_SUSPEND,
                'reason' => $validated['suspension_reason'],
            ]);
        });

        return back()->with('success', "Usaha {$business->name} ditangguhkan.");
    }

    public function reactivate(Request $request, BusinessProfile $business): RedirectResponse
    {
        abort_unless($business->isSuspended(), 422, 'Usaha ini tidak sedang ditangguhkan.');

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
                'reason' => 'Penangguhan dicabut oleh admin.',
            ]);
        });

        return back()->with('success', "Usaha {$business->name} aktif kembali.");
    }
}
