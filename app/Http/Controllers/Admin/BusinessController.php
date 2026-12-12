<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BusinessController extends Controller
{
    public function index(Request $request): View
    {
        $businesses = BusinessProfile::query()
            ->with(['user', 'category'])
            ->withCount('products')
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

    public function approve(BusinessProfile $business): RedirectResponse
    {
        $business->update([
            'status' => BusinessProfile::STATUS_APPROVED,
            'rejection_reason' => null,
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
}
