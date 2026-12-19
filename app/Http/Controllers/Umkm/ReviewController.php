<?php

namespace App\Http\Controllers\Umkm;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Notifications\SystemNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReviewController extends Controller
{
    public function index(Request $request): View
    {
        $business = $request->user()->businessProfile()->firstOrFail();

        // Penjual melihat ulasan yang sama dengan yang terhitung pada
        // rating tokonya (termasuk ulasan legacy atas produknya).
        $reviews = $business->storeReviewsQuery()
            ->with(['customer', 'order'])
            ->latest()
            ->paginate(12);

        return view('umkm.reviews.index', [
            'business' => $business,
            'reviews' => $reviews,
        ]);
    }

    public function reply(Request $request, Review $review): RedirectResponse
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        abort_unless($business->storeReviewsQuery()->whereKey($review->id)->exists(), 403);

        $validated = $request->validate([
            'seller_reply' => ['required', 'string', 'min:2', 'max:500'],
        ], [], ['seller_reply' => 'balasan ulasan']);

        $review->update([
            'seller_reply' => $validated['seller_reply'],
            'seller_replied_at' => now(),
        ]);

        $review->customer?->notify(new SystemNotification(
            'Balasan ulasan dari '.$business->name,
            str($validated['seller_reply'])->limit(90)->toString(),
            route('businesses.show', $business),
            'message-square',
        ));

        return back()->with('success', 'Balasan ulasan berhasil disimpan.');
    }
}
