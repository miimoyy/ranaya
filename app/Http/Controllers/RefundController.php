<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderDispute;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RefundController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['all', 'open', 'pending_payout', 'refunded', 'rejected'])],
            'q' => ['nullable', 'string', 'max:80'],
            'order_business_id' => ['nullable', 'integer'],
        ]);

        $statusFilter = $filters['status'] ?? 'all';
        $search = trim((string) ($filters['q'] ?? ''));

        $allDisputes = OrderDispute::query()
            ->with(['order.items.product.primaryImage', 'orderBusiness', 'business', 'resolver'])
            ->where('user_id', $user->id)
            ->latest()
            ->get();

        $filteredDisputes = $allDisputes
            ->filter(function (OrderDispute $dispute) use ($statusFilter, $search): bool {
                $order = $dispute->order;
                // FR-39: refund pesanan simulasi gateway selesai sebagai
                // refund simulasi (tanpa pencairan dana), jadi tidak pernah
                // masuk antrean pencairan dan langsung terhitung selesai.
                $isSimulation = (bool) $dispute->orderBusiness?->isSimulationPaid()
                    || ((bool) $order?->isSandbox() && empty($dispute->orderBusiness?->payment_proof));
                $isSimulationRefundDone = $isSimulation && $dispute->status === OrderDispute::STATUS_RESOLVED_REFUND;

                if ($statusFilter === 'open' && ! $dispute->isOpen()) {
                    return false;
                }
                if ($statusFilter === 'pending_payout' && ! (! $isSimulation && $dispute->status === OrderDispute::STATUS_RESOLVED_REFUND && $order?->refund_status === Order::REFUND_PENDING)) {
                    return false;
                }
                if ($statusFilter === 'refunded' && ! (($dispute->status === OrderDispute::STATUS_RESOLVED_REFUND && $order?->refund_status === Order::REFUND_REFUNDED) || $isSimulationRefundDone)) {
                    return false;
                }
                if ($statusFilter === 'rejected' && $dispute->status !== OrderDispute::STATUS_RESOLVED_REJECTED) {
                    return false;
                }

                if ($search !== '') {
                    $needle = mb_strtolower($search);
                    $haystack = mb_strtolower(($order?->code ?? '').' '.($dispute->business?->name ?? '').' '.$dispute->reasonLabel());

                    return str_contains($haystack, $needle);
                }

                return true;
            })
            ->values();

        // Direct cancellation / partial-cancel refunds from orders that did not originate from an open dispute
        $disputeOrderIdsWithRefund = $allDisputes
            ->where('status', OrderDispute::STATUS_RESOLVED_REFUND)
            ->pluck('order_id')
            ->unique();

        $cancellationRefundOrders = Order::query()
            ->with(['orderBusinesses.business', 'items', 'refundedBy'])
            ->where('user_id', $user->id)
            ->where('refund_due', '>', 0)
            ->whereNotIn('id', $disputeOrderIdsWithRefund)
            ->when($search !== '', fn ($q) => $q->where('code', 'like', '%'.$search.'%'))
            ->latest()
            ->get()
            ->filter(function (Order $order) use ($statusFilter): bool {
                if ($statusFilter === 'pending_payout') {
                    return $order->refund_status === Order::REFUND_PENDING;
                }
                if ($statusFilter === 'refunded') {
                    return $order->refund_status === Order::REFUND_REFUNDED;
                }
                if (in_array($statusFilter, ['open', 'rejected'], true)) {
                    return false;
                }

                return true;
            })
            ->values();

        // FR-39: bagian pesanan simulasi gateway yang dibatalkan setelah
        // pembayaran simulasi diterima selesai sebagai refund simulasi —
        // tidak ada refund_due, jadi tidak tertangkap query di atas.
        // Kolom is_sandbox ditambahkan migration enterprise audit; pada
        // database yang migration-nya belum lengkap query langsung ke kolom
        // itu membuat /refund 500 dan pengajuan customer tidak pernah masuk.
        $hasSandboxColumn = Schema::hasColumn('orders', 'is_sandbox');

        $simulationRefundOrdersAll = Order::query()
            ->with(['orderBusinesses.business', 'items'])
            ->where('user_id', $user->id)
            ->where(fn ($q) => $hasSandboxColumn
                ? $q->where('is_sandbox', true)->orWhere('payment_method', 'sandbox')
                : $q->where('payment_method', 'sandbox'))
            ->whereHas('orderBusinesses', fn ($q) => $q
                ->where('status', Order::STATUS_CANCELLED)
                ->where('escrow_status', OrderBusiness::ESCROW_REFUNDED))
            ->whereNotIn('id', $disputeOrderIdsWithRefund)
            ->when($search !== '', fn ($q) => $q->where('code', 'like', '%'.$search.'%'))
            ->latest()
            ->get()
            ->map(function (Order $order): array {
                // FR-39 per bagian: hanya bagian yang dibayar via simulasi
                // yang dihitung refund simulasi (pesanan lama bisa campuran).
                $cancelledParts = $order->orderBusinesses
                    ->where('status', Order::STATUS_CANCELLED)
                    ->where('escrow_status', OrderBusiness::ESCROW_REFUNDED)
                    ->filter(fn (OrderBusiness $part): bool => (bool) $part->paid_via_simulation || empty($part->payment_proof));

                $simulationAmount = (float) $cancelledParts->sum(function (OrderBusiness $part) use ($order): float {
                    return (float) $order->items->where('business_id', $part->business_id)->sum('subtotal')
                        + (float) $part->shipping_fee;
                });

                return [
                    'order' => $order,
                    'business_names' => $cancelledParts->map(fn (OrderBusiness $part): string => $part->business?->name ?? 'UMKM')->implode(', '),
                    'simulation_amount' => $simulationAmount,
                ];
            })
            ->values();

        $simulationRefundOrders = in_array($statusFilter, ['all', 'refunded'], true)
            ? $simulationRefundOrdersAll
            : collect();

        // Paid active order parts that customer can request refund for right now.
        // FR-39: prabayar hanya via simulasi gateway, jadi bagian simulasi
        // yang lunas ikut layak diajukan (penyelesaiannya refund simulasi).
        $activeDisputePartIds = $allDisputes
            ->filter(fn (OrderDispute $d) => $d->isOpen() || $d->status === OrderDispute::STATUS_RESOLVED_REFUND)
            ->pluck('order_business_id')
            ->all();

        $eligibleParts = OrderBusiness::query()
            ->with(['order.items.product.primaryImage', 'order.voucher', 'business'])
            ->whereHas('order', fn ($q) => $q
                ->where('user_id', $user->id)
                ->where('status', '!=', Order::STATUS_CANCELLED))
            ->whereIn('status', [Order::STATUS_PROCESSING, Order::STATUS_SHIPPED, Order::STATUS_COMPLETED])
            ->where('payment_status', OrderBusiness::PAYMENT_PAID)
            ->whereNotIn('id', $activeDisputePartIds)
            ->latest('id')
            ->get()
            ->map(function (OrderBusiness $part): array {
                $order = $part->order;
                $items = $order->items->where('business_id', $part->business_id)->values();

                return [
                    'id' => $part->id,
                    'order_id' => $order->id,
                    'order_code' => $order->code,
                    'order_status_label' => $part->statusLabel(),
                    'business_name' => $part->business?->name ?? 'UMKM',
                    'is_simulation' => $part->isSimulationPaid() || ($order->isSandbox() && empty($part->payment_proof)),
                    'payment_label' => $order->paymentLabel(),
                    'amount' => (float) $order->payableSubtotalForPart($part),
                    'first_item_name' => $items->first()?->name ?? 'Pesanan Kustom',
                    'items_count' => (int) $items->sum('quantity'),
                    'part' => $part,
                    'first_product' => $items->first()?->product,
                ];
            })
            ->values();

        $customerRefundParts = OrderBusiness::query()
            ->whereHas('order', fn ($q) => $q->where('user_id', $user->id))
            // FR-39: statistik uang nyata per bagian — bagian lunas nyata pada
            // pesanan lama campuran tetap terhitung, bagian simulasi tidak.
            // paid_via_simulation berasal dari migration yang sama; lewati
            // filter bila kolomnya belum ada agar halaman tidak 500.
            ->when(Schema::hasColumn('order_businesses', 'paid_via_simulation'), fn ($q) => $q->where('paid_via_simulation', false))
            ->where(fn ($q) => $q->where('refund_due', '>', 0)->orWhere('refunded_amount', '>', 0))
            ->get(['refund_due', 'refund_status', 'refunded_amount']);

        $stats = [
            'total_refunded_rp' => (float) $customerRefundParts->sum('refunded_amount'),
            'pending_payout_rp' => (float) $customerRefundParts->where('refund_status', Order::REFUND_PENDING)->sum('refund_due'),
            'open_cases_count' => $allDisputes->filter(fn (OrderDispute $d) => $d->isOpen())->count(),
            'eligible_count' => $eligibleParts->count(),
            // FR-39: refund simulasi yang sudah selesai (sengketa disetujui
            // atas pesanan simulasi + pembatalan bagian simulasi lunas).
            'simulation_refunded_count' => $allDisputes
                ->filter(fn (OrderDispute $d): bool => $d->status === OrderDispute::STATUS_RESOLVED_REFUND && (bool) $d->orderBusiness?->isSimulationPaid())
                ->count() + $simulationRefundOrdersAll->count(),
            'all_count' => $allDisputes->count() + $cancellationRefundOrders->count() + $simulationRefundOrdersAll->count(),
        ];

        return view('refunds.index', [
            'disputes' => $filteredDisputes,
            'cancellationRefundOrders' => $cancellationRefundOrders,
            'simulationRefundOrders' => $simulationRefundOrders,
            'eligibleParts' => $eligibleParts,
            'stats' => $stats,
            'statusFilter' => $statusFilter,
            'search' => $search,
            'preselectedPartId' => $filters['order_business_id'] ?? null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'order_business_id' => ['required', 'integer', 'exists:order_businesses,id'],
            'reason' => ['required', Rule::in(array_keys(OrderDispute::reasonLabels()))],
            'description' => ['required', 'string', 'min:10', 'max:1500'],
            // Tujuan pengembalian dana hanya wajib untuk pesanan non-simulasi
            // (dana nyata); divalidasi ulang setelah pesanan diketahui.
            'refund_method' => ['nullable', Rule::in([OrderDispute::REFUND_METHOD_BANK, OrderDispute::REFUND_METHOD_EWALLET])],
            'refund_provider' => ['nullable', 'string', 'max:80'],
            'refund_account_number' => ['nullable', 'string', 'max:60'],
            'refund_account_holder' => ['nullable', 'string', 'max:120'],
            'evidence' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ], [
            'description.min' => 'Jelaskan alasan refund minimal 10 karakter agar dapat ditinjau cepat.',
        ], [
            'order_business_id' => 'pesanan yang di-refund',
            'reason' => 'alasan pengajuan refund',
            'description' => 'penjelasan kendala',
            'refund_method' => 'metode pengembalian dana',
            'refund_provider' => 'bank / e-wallet tujuan',
            'refund_account_number' => 'nomor rekening / HP e-wallet',
            'refund_account_holder' => 'nama pemilik rekening',
            'evidence' => 'foto bukti',
        ]);

        $part = OrderBusiness::query()
            ->with(['order.items', 'order.voucher', 'business.user'])
            ->findOrFail($validated['order_business_id']);

        $order = $part->order;
        abort_unless($order && $order->user_id === $request->user()->id, 403);

        // FR-39: bagian yang dibayar via simulasi gateway diselesaikan
        // sebagai refund simulasi — tidak ada dana yang ditransfer, jadi
        // rekening/e-wallet tujuan tidak diminta dan tidak disimpan.
        // Ditentukan per bagian: bagian lunas nyata pada pesanan lama
        // campuran tetap refund uang nyata.
        $isSimulation = $part->isSimulationPaid();

        if (! $isSimulation) {
            $destination = $request->validate([
                'refund_method' => ['required', Rule::in([OrderDispute::REFUND_METHOD_BANK, OrderDispute::REFUND_METHOD_EWALLET])],
                'refund_provider' => ['required', 'string', 'max:80'],
                'refund_account_number' => ['required', 'string', 'max:60'],
                'refund_account_holder' => ['required', 'string', 'max:120'],
            ], [], [
                'refund_method' => 'metode pengembalian dana',
                'refund_provider' => 'bank / e-wallet tujuan',
                'refund_account_number' => 'nomor rekening / HP e-wallet',
                'refund_account_holder' => 'nama pemilik rekening',
            ]);
            $validated = array_merge($validated, $destination);
        }

        abort_unless($part->payment_status === OrderBusiness::PAYMENT_PAID, 422, 'Pengajuan refund hanya tersedia untuk bagian pesanan yang sudah dibayar.');
        abort_unless(
            in_array($part->status, [Order::STATUS_PROCESSING, Order::STATUS_SHIPPED, Order::STATUS_COMPLETED], true),
            422,
            'Pesanan belum diproses atau sudah dibatalkan.'
        );

        $evidencePath = $request->hasFile('evidence')
            ? $request->file('evidence')->store('dispute-evidence', 'local')
            : null;

        $refundAmount = $order->payableSubtotalForPart($part);

        try {
            $dispute = DB::transaction(function () use ($order, $part, $request, $validated, $evidencePath, $refundAmount, $isSimulation): OrderDispute {
                $lockedPart = OrderBusiness::query()->lockForUpdate()->findOrFail($part->id);

                $alreadyActive = OrderDispute::query()
                    ->where('order_business_id', $lockedPart->id)
                    ->whereIn('status', [
                        OrderDispute::STATUS_OPEN,
                        OrderDispute::STATUS_SELLER_RESPONDED,
                        OrderDispute::STATUS_RESOLVED_REFUND,
                    ])
                    ->exists();

                if ($alreadyActive) {
                    throw new \RuntimeException('DISPUTE_ALREADY_ACTIVE');
                }

                return OrderDispute::create([
                    'order_id' => $order->id,
                    'order_business_id' => $lockedPart->id,
                    'user_id' => $request->user()->id,
                    'business_id' => $lockedPart->business_id,
                    'reason' => $validated['reason'],
                    'description' => $validated['description'],
                    'evidence_path' => $evidencePath,
                    'resolution_type' => 'refund',
                    // Untuk pesanan simulasi, refund_amount adalah nilai
                    // simulasi (tampilan saja) — tidak melahirkan refund_due.
                    'refund_amount' => $refundAmount,
                    'refund_method' => $isSimulation ? null : $validated['refund_method'],
                    'refund_provider' => $isSimulation ? null : trim($validated['refund_provider']),
                    'refund_account_number' => $isSimulation ? null : trim($validated['refund_account_number']),
                    'refund_account_holder' => $isSimulation ? null : trim($validated['refund_account_holder']),
                    'status' => OrderDispute::STATUS_OPEN,
                    'open_lock_key' => (string) $lockedPart->id,
                ]);
            });
        } catch (\RuntimeException|QueryException $e) {
            if (($e instanceof \RuntimeException && $e->getMessage() === 'DISPUTE_ALREADY_ACTIVE') || $e instanceof QueryException) {
                return back()->with('error', 'Pengajuan refund untuk bagian pesanan ini sudah pernah dibuat.');
            }

            throw $e;
        }

        $part->business?->user?->notify(new SystemNotification(
            $isSimulation ? 'Pengajuan refund simulasi pesanan '.$order->code : 'Pengajuan refund pesanan '.$order->code,
            $isSimulation
                ? $request->user()->name.' mengajukan refund simulasi gateway senilai '.rupiah($refundAmount).' ('.$dispute->reasonLabel().'). Bila disetujui, penyelesaian berupa refund simulasi — tidak ada dana yang ditransfer.'
                : $request->user()->name.' mengajukan pengembalian dana '.rupiah($refundAmount).' ('.$dispute->reasonLabel().').',
            route('umkm.orders.show', $order),
            'rotate-ccw',
        ));

        User::query()->where('role', User::ROLE_ADMIN)->each(function (User $admin) use ($order, $dispute, $refundAmount, $isSimulation): void {
            $admin->notify(new SystemNotification(
                $isSimulation ? 'Pengajuan refund simulasi baru '.$order->code : 'Pengajuan refund baru '.$order->code,
                $isSimulation
                    ? 'Refund simulasi gateway senilai '.rupiah($refundAmount).' · '.$dispute->reasonLabel().'. Bila disetujui, tidak ada dana asli yang ditransfer.'
                    : 'Nominal '.rupiah($refundAmount).' · '.$dispute->reasonLabel().' ('.$dispute->refund_provider.' '.$dispute->refund_account_number.').',
                route('admin.disputes.index'),
                'shield-alert',
            ));
        });

        return redirect()
            ->route('refunds.index')
            ->with('success', $isSimulation
                ? 'Pengajuan refund simulasi untuk '.$order->code.' berhasil dikirim. Bila disetujui, refund simulasi selesai tanpa transfer dana.'
                : 'Pengajuan refund untuk '.$order->code.' ('.rupiah($refundAmount).') berhasil dikirim dan sedang ditinjau.');
    }
}
