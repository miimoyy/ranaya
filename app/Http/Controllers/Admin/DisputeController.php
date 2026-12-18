<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OrderDispute;
use App\Notifications\SystemNotification;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DisputeController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();
        $search = trim($request->string('q')->toString());

        $disputes = OrderDispute::query()
            ->with(['order', 'orderBusiness', 'customer', 'business'])
            ->when($status === 'open', fn ($q) => $q->whereIn('status', [OrderDispute::STATUS_OPEN, OrderDispute::STATUS_SELLER_RESPONDED]))
            ->when($status !== '' && $status !== 'open', fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search): void {
                $term = '%'.$search.'%';
                $q->where(fn ($inner) => $inner
                    ->whereHas('order', fn ($o) => $o->where('code', 'like', $term))
                    ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $term))
                    ->orWhereHas('business', fn ($b) => $b->where('name', 'like', $term)));
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.disputes.index', [
            'disputes' => $disputes,
            'status' => $status,
            'search' => $search,
            'counts' => [
                'all' => OrderDispute::query()->count(),
                'open' => OrderDispute::query()->whereIn('status', [OrderDispute::STATUS_OPEN, OrderDispute::STATUS_SELLER_RESPONDED])->count(),
                'resolved_refund' => OrderDispute::query()->where('status', OrderDispute::STATUS_RESOLVED_REFUND)->count(),
                'resolved_rejected' => OrderDispute::query()->where('status', OrderDispute::STATUS_RESOLVED_REJECTED)->count(),
            ],
        ]);
    }

    public function resolveRefund(Request $request, OrderDispute $dispute, OrderService $orders): RedirectResponse
    {
        abort_unless($dispute->isOpen(), 422, 'Sengketa sudah diselesaikan.');

        $validated = $request->validate([
            'admin_note' => ['required', 'string', 'max:500'],
        ], [], ['admin_note' => 'catatan keputusan']);

        $dispute->load(['order', 'orderBusiness', 'customer', 'business.user']);

        if ($dispute->order && $dispute->orderBusiness) {
            $orders->refundDisputedPart($dispute->order, $dispute->orderBusiness, $dispute->reason);
        }

        $dispute->update([
            'status' => OrderDispute::STATUS_RESOLVED_REFUND,
            'admin_note' => $validated['admin_note'],
            'resolved_by' => $request->user()->id,
            'resolved_at' => now(),
        ]);

        $dispute->customer?->notify(new SystemNotification(
            'Komplain '.$dispute->order?->code.' disetujui',
            'Admin menyetujui pengembalian dana. '.$validated['admin_note'],
            route('refunds.index'),
            'check-circle-2',
        ));

        $destText = $dispute->hasRefundDestination()
            ? ' Silakan transfer ke '.$dispute->refund_provider.' '.$dispute->refund_account_number.' (a.n. '.$dispute->refund_account_holder.').'
            : '';

        $dispute->business?->user?->notify(new SystemNotification(
            'Keputusan sengketa '.$dispute->order?->code,
            'Admin menyetujui refund customer. '.$validated['admin_note'].$destText,
            route('umkm.orders.show', $dispute->order),
            'shield-alert',
        ));

        return back()->with('success', 'Sengketa diselesaikan dengan pengembalian dana (refund).');
    }

    public function reject(Request $request, OrderDispute $dispute): RedirectResponse
    {
        abort_unless($dispute->isOpen(), 422, 'Sengketa sudah diselesaikan.');

        $validated = $request->validate([
            'admin_note' => ['required', 'string', 'max:500'],
        ], [], ['admin_note' => 'catatan keputusan']);

        $dispute->update([
            'status' => OrderDispute::STATUS_RESOLVED_REJECTED,
            'admin_note' => $validated['admin_note'],
            'resolved_by' => $request->user()->id,
            'resolved_at' => now(),
        ]);

        $dispute->customer?->notify(new SystemNotification(
            'Komplain '.$dispute->order?->code.' ditutup',
            'Admin menolak pengajuan komplain: '.$validated['admin_note'],
            route('orders.show', $dispute->order),
            'x-circle',
        ));

        return back()->with('success', 'Komplain ditolak dan ditutup.');
    }
}
