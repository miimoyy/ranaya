<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DemandRequest;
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
}
