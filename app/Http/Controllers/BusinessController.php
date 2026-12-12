<?php

namespace App\Http\Controllers;

use App\Models\BusinessProfile;
use App\Models\Product;
use Illuminate\View\View;

class BusinessController extends Controller
{
    public function show(BusinessProfile $business): View
    {
        abort_unless($business->isApproved(), 404);

        $business->load('category');

        $products = Product::query()
            ->with(['primaryImage', 'category'])
            ->where('business_id', $business->id)
            ->where('status', Product::STATUS_ACTIVE)
            ->latest()
            ->paginate(12);

        return view('business.show', [
            'business' => $business,
            'products' => $products,
        ]);
    }
}
