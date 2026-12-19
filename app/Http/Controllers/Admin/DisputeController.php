<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OrderBusiness;
use App\Models\OrderDispute;
use App\Notifications\SystemNotification;
use App\Services\OrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $validated = $request->validate([
            'admin_note' => ['required', 'string', 'max:500'],
        ], [], ['admin_note' => 'catatan keputusan']);

        $result = DB::transaction(function () use ($dispute, $validated, $request, $orders): array {
            $lockedDispute = OrderDispute::query()
                ->with(['order', 'orderBusiness', 'customer', 'business.user'])
                ->lockForUpdate()
                ->findOrFail($dispute->id);

            abort_unless($lockedDispute->isOpen(), 422, 'Sengketa sudah diselesaikan.');

            $createdRealRefund = false;
            // FR-39: simulasi ditentukan per bagian (pesanan lama bisa
            // campuran bagian lunas nyata + bagian dibayar simulasi).
            $isSandbox = (bool) $lockedDispute->orderBusiness?->isSimulationPaid();
            $wasPaid = $lockedDispute->orderBusiness?->payment_status === OrderBusiness::PAYMENT_PAID;

            if ($lockedDispute->order && $lockedDispute->orderBusiness) {
                // FR-39: untuk pesanan simulasi gateway, refundDisputedPart
                // membatalkan bagian tanpa refund_due uang nyata (restock
                // hanya bila UMKM menandai barang kembali). Bagian yang
                // belum dibayar (termasuk COD) dibatalkan biasa.
                $createdRealRefund = $orders->refundDisputedPart(
                    $lockedDispute->order,
                    $lockedDispute->orderBusiness,
                    $lockedDispute->reason
                );
            }

            $lockedDispute->update([
                'status' => $createdRealRefund || ($isSandbox && $wasPaid)
                    ? OrderDispute::STATUS_RESOLVED_REFUND
                    : OrderDispute::STATUS_CLOSED,
                'open_lock_key' => null,
                'admin_note' => $validated['admin_note'],
                'resolved_by' => $request->user()->id,
                'resolved_at' => now(),
            ]);

            return [$lockedDispute, $createdRealRefund, $isSandbox, $wasPaid];
        });

        /** @var OrderDispute $lockedDispute */
        [$lockedDispute, $createdRealRefund, $isSandbox, $wasPaid] = $result;

        if ($createdRealRefund) {
            $lockedDispute->customer?->notify(new SystemNotification(
                'Komplain '.$lockedDispute->order?->code.' disetujui',
                'Admin menyetujui pengembalian dana. '.$validated['admin_note'],
                route('refunds.index'),
                'check-circle-2',
            ));

            $destText = $lockedDispute->hasRefundDestination()
                ? ' Silakan transfer ke '.$lockedDispute->refund_provider.' '.$lockedDispute->refund_account_number.' (a.n. '.$lockedDispute->refund_account_holder.').'
                : '';

            $lockedDispute->business?->user?->notify(new SystemNotification(
                'Keputusan sengketa '.$lockedDispute->order?->code,
                'Admin menyetujui refund customer. '.$validated['admin_note'].$destText,
                route('umkm.orders.show', $lockedDispute->order),
                'shield-alert',
            ));

            return back()->with('success', 'Sengketa diselesaikan dengan pengembalian dana (refund).');
        }

        if ($isSandbox && $wasPaid) {
            // FR-39: penyelesaian refund pesanan simulasi gateway adalah
            // refund simulasi — status selesai tanpa kewajiban transfer.
            $lockedDispute->customer?->notify(new SystemNotification(
                'Refund simulasi pesanan '.$lockedDispute->order?->code.' selesai',
                'Refund simulasi — tidak ada dana yang ditransfer. Pembayaran simulasi gateway pada bagian pesanan ini dinyatakan kembali dan bagian pesanan dibatalkan. '.$validated['admin_note'],
                route('refunds.index'),
                'check-circle-2',
            ));

            $lockedDispute->business?->user?->notify(new SystemNotification(
                'Keputusan sengketa '.$lockedDispute->order?->code,
                'Admin menyetujui refund simulasi. Refund simulasi — tidak ada dana yang ditransfer; Anda tidak perlu mentransfer apa pun. Bila barang kembali ke toko, tandai penerimaan retur agar stok dikembalikan. '.$validated['admin_note'],
                route('umkm.orders.show', $lockedDispute->order),
                'shield-alert',
            ));

            return back()->with('success', 'Sengketa diselesaikan dengan refund simulasi — tidak ada dana yang ditransfer.');
        }

        $title = 'Pesanan '.$lockedDispute->order?->code.' dibatalkan';
        $message = $isSandbox
            ? 'Bagian pesanan simulasi dibatalkan sebelum pembayaran simulasi diterima; tidak ada dana yang ditransfer. '.$validated['admin_note']
            : 'Bagian pesanan dibatalkan tanpa pengembalian dana karena pembayaran belum diterima. '.$validated['admin_note'];

        $lockedDispute->customer?->notify(new SystemNotification(
            $title,
            $message,
            route('orders.show', $lockedDispute->order),
            'info',
        ));

        $lockedDispute->business?->user?->notify(new SystemNotification(
            'Keputusan sengketa '.$lockedDispute->order?->code,
            $message,
            route('umkm.orders.show', $lockedDispute->order),
            'shield-alert',
        ));

        return back()->with('success', 'Bagian pesanan yang belum dibayar dibatalkan tanpa pengembalian dana.');
    }

    public function reject(Request $request, OrderDispute $dispute): RedirectResponse
    {
        $validated = $request->validate([
            'admin_note' => ['required', 'string', 'max:500'],
        ], [], ['admin_note' => 'catatan keputusan']);

        $lockedDispute = DB::transaction(function () use ($dispute, $validated, $request): OrderDispute {
            $lockedDispute = OrderDispute::query()
                ->with(['order', 'customer'])
                ->lockForUpdate()
                ->findOrFail($dispute->id);

            abort_unless($lockedDispute->isOpen(), 422, 'Sengketa sudah diselesaikan.');

            $lockedDispute->update([
                'status' => OrderDispute::STATUS_RESOLVED_REJECTED,
                'open_lock_key' => null,
                'admin_note' => $validated['admin_note'],
                'resolved_by' => $request->user()->id,
                'resolved_at' => now(),
            ]);

            return $lockedDispute;
        });

        $lockedDispute->customer?->notify(new SystemNotification(
            'Komplain '.$lockedDispute->order?->code.' ditutup',
            'Admin menolak pengajuan komplain: '.$validated['admin_note'],
            route('orders.show', $lockedDispute->order),
            'x-circle',
        ));

        return back()->with('success', 'Komplain ditolak dan ditutup.');
    }
}
