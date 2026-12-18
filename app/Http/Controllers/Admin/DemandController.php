<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DemandRequest;
use App\Notifications\SystemNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DemandController extends Controller
{
    public function index(Request $request): View
    {
        $demands = DemandRequest::query()
            ->with(['category', 'customer'])
            ->withCount('offers')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->string('status')))
            ->when($request->filled('q'), fn ($query) => $query->where('title', 'like', '%'.$request->string('q').'%'))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('admin.demands.index', [
            'demands' => $demands,
            'status' => $request->string('status')->toString(),
            'search' => $request->string('q')->toString(),
        ]);
    }

    public function show(DemandRequest $demand): View
    {
        $demand->load(['category', 'customer', 'offers.business.category', 'order']);

        return view('admin.demands.show', [
            'demand' => $demand,
            'offers' => $demand->offers->sortBy('price'),
        ]);
    }

    public function forceClose(Request $request, DemandRequest $demand): RedirectResponse
    {
        abort_unless($demand->isOpen(), 422, 'Hanya permintaan berstatus terbuka yang dapat ditutup.');

        $demand->update(['status' => DemandRequest::STATUS_CANCELLED]);

        AuditLog::record('demand.force_closed', $demand, ['title' => $demand->title]);

        $demand->customer?->notify(new SystemNotification(
            'Permintaan '.$demand->title.' ditutup admin',
            'Permintaan Anda ditutup oleh tim moderasi RANAYA.',
            route('demands.show', $demand),
            'info',
        ));

        return back()->with('success', 'Permintaan berhasil ditutup oleh admin.');
    }
}
