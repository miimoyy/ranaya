<?php

namespace App\Http\Controllers;

use App\Models\BusinessFollow;
use App\Models\BusinessProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BusinessFollowController extends Controller
{
    public function toggle(Request $request, BusinessProfile $business): RedirectResponse
    {
        abort_unless($business->isApproved(), 404);

        $existing = BusinessFollow::query()
            ->where('user_id', $request->user()->id)
            ->where('business_id', $business->id)
            ->first();

        if ($existing) {
            $existing->delete();

            return back()->with('success', "Berhenti mengikuti {$business->name}.");
        }

        BusinessFollow::query()->create([
            'user_id' => $request->user()->id,
            'business_id' => $business->id,
        ]);

        return back()->with('success', "Sekarang Anda mengikuti {$business->name}.");
    }
}
