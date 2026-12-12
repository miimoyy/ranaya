<?php

namespace App\Http\Controllers\Umkm;

use App\Http\Controllers\Controller;
use App\Services\InsightService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, InsightService $insights): View
    {
        $business = $request->user()->businessProfile()->firstOrFail();

        return view('umkm.dashboard', [
            'business' => $business->load('category'),
            'data' => $insights->dashboardData($business),
        ]);
    }
}
