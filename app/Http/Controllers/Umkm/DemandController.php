<?php

namespace App\Http\Controllers\Umkm;

use App\Http\Controllers\Controller;
use App\Models\DemandOffer;
use App\Models\DemandRequest;
use App\Services\InsightService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class DemandController extends Controller
{
    public function index(Request $request, InsightService $insights): View
    {
        $business = $request->user()->businessProfile()->firstOrFail();

        $demands = $insights->matchingDemands($business)
            ->with(['category'])
            ->withCount('offers')
            ->latest()
            ->paginate(10);

        $myOffers = DemandOffer::query()
            ->where('business_id', $business->id)
            ->whereIn('demand_request_id', $demands->pluck('id'))
            ->get()
            ->keyBy('demand_request_id');

        return view('umkm.demands.index', [
            'business' => $business,
            'demands' => $demands,
            'myOffers' => $myOffers,
        ]);
    }

    public function show(Request $request, DemandRequest $demand): View
    {
        Gate::authorize('view', $demand);

        $business = $request->user()->businessProfile;
        $demand->load(['category', 'customer', 'offers.business']);

        return view('umkm.demands.show', [
            'business' => $business,
            'demand' => $demand,
            'myOffer' => $demand->offers->firstWhere('business_id', $business->id),
            'offerCount' => $demand->offers->count(),
        ]);
    }

    public function storeOffer(Request $request, DemandRequest $demand): RedirectResponse
    {
        Gate::authorize('view', $demand);

        $business = $request->user()->businessProfile()->firstOrFail();
        abort_unless($business->isApproved(), 403, 'Usaha Anda belum diverifikasi admin.');

        $validated = $request->validate([
            'price' => ['required', 'numeric', 'min:1000', 'max:999999999'],
            'estimated_days' => ['required', 'integer', 'min:1', 'max:90'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [
            'price.min' => 'Harga penawaran minimal Rp 1.000.',
            'estimated_days.max' => 'Estimasi selesai maksimal 90 hari.',
        ], [
            'price' => 'harga penawaran',
            'estimated_days' => 'estimasi selesai',
            'notes' => 'catatan',
        ]);

        DemandOffer::query()->updateOrCreate(
            [
                'demand_request_id' => $demand->id,
                'business_id' => $business->id,
            ],
            [
                ...$validated,
                'status' => DemandOffer::STATUS_OFFERED,
            ],
        );

        return redirect()
            ->route('umkm.demands.show', $demand)
            ->with('success', 'Penawaran terkirim. Customer akan membandingkan penawaran.');
    }
}
