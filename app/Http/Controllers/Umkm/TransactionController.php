<?php

namespace App\Http\Controllers\Umkm;

use App\Http\Controllers\Controller;
use App\Models\BusinessProfile;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Services\InsightService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TransactionController extends Controller
{
    public function index(Request $request): View
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        $filters = $this->filters($request);

        $filteredIds = (clone $this->query($business, $filters))->pluck('id');

        $orders = $this->query($business, $filters)
            ->with(['customer', 'items', 'orderBusinesses'])
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('umkm.transactions.index', [
            'business' => $business,
            'orders' => $orders,
            'status' => $filters['status'] ?? '',
            'from' => $filters['dari'] ?? '',
            'to' => $filters['sampai'] ?? '',
            'summary' => $this->summary($business, $filteredIds->all()),
        ]);
    }

    public function pdf(Request $request)
    {
        $business = $request->user()->businessProfile()->firstOrFail();
        $filters = $this->filters($request);

        $filteredIds = (clone $this->query($business, $filters))->pluck('id');

        $orders = $this->query($business, $filters)
            ->with(['customer', 'items', 'orderBusinesses'])
            ->latest()
            ->get();

        return Pdf::loadView('pdf.umkm-transactions', [
            'business' => $business,
            'orders' => $orders,
            'status' => $filters['status'] ?? '',
            'from' => $filters['dari'] ?? '',
            'to' => $filters['sampai'] ?? '',
            'summary' => $this->summary($business, $filteredIds->all()),
        ])->setPaper('a4', 'landscape')->download('rekap-transaksi-'.$business->slug.'.pdf');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function query(BusinessProfile $business, array $filters): Builder
    {
        return Order::query()
            ->whereHas('orderBusinesses', fn ($part) => $part->where('business_id', $business->id))
            ->when($filters['status'] ?? null, function ($query, string $status) use ($business): void {
                $query->whereHas('orderBusinesses', fn ($part) => $part
                    ->where('business_id', $business->id)
                    ->where('status', $status));
            })
            ->when($filters['dari'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '>=', $date))
            ->when($filters['sampai'] ?? null, fn ($query, $date) => $query->whereDate('created_at', '<=', $date));
    }

    /**
     * Ringkasan riwayat memakai definisi pendapatan yang sama dengan
     * dashboard & keuangan (InsightService):
     * - gross  = nilai transaksi bagian aktif (yang dibayar pembeli per bagian)
     * - omzet  = gross dari bagian lunas
     * - net    = hak bersih dari bagian lunas (omzet − biaya platform)
     *
     * @param  array<int, int>  $orderIds
     * @return array{count: int, gross: float, omzet: float, platform_fee: float, net: float, paid: int}
     */
    private function summary(BusinessProfile $business, array $orderIds): array
    {
        $insights = app(InsightService::class);

        $realOrderIds = $orderIds === []
            ? []
            : Order::query()
                ->whereIn('id', $orderIds)
                ->where('is_sandbox', false)
                ->where('payment_method', '!=', 'sandbox')
                ->pluck('id')
                ->all();

        $activeParts = $realOrderIds === []
            ? collect()
            : OrderBusiness::query()
                ->with(['order.items', 'order.voucher', 'order.orderBusinesses'])
                ->where('business_id', $business->id)
                ->whereIn('order_id', $realOrderIds)
                ->where('status', '!=', Order::STATUS_CANCELLED)
                ->get();

        // Basis omzet/net sama dengan InsightService::completedParts dan dashboard
        // admin: lunas & tidak dibatalkan (satu definisi, FR-38 butir 5).
        $completedPaidParts = $activeParts->filter(
            fn (OrderBusiness $part): bool => $part->payment_status === OrderBusiness::PAYMENT_PAID,
        );

        return [
            'count' => count($orderIds),
            'gross' => round((float) $activeParts->sum(fn (OrderBusiness $part): float => $insights->partOmzet($part)), 2),
            'omzet' => round((float) $completedPaidParts->sum(fn (OrderBusiness $part): float => $insights->partOmzet($part)), 2),
            'platform_fee' => round((float) $completedPaidParts->sum(fn (OrderBusiness $part): float => (float) $part->platform_fee), 2),
            'net' => round((float) $completedPaidParts->sum(fn (OrderBusiness $part): float => $insights->partNet($part)), 2),
            'paid' => $completedPaidParts->count(),
        ];
    }

    /**
     * @return array{status?: ?string, dari?: ?string, sampai?: ?string}
     */
    private function filters(Request $request): array
    {
        return $request->validate([
            'status' => ['nullable', Rule::in([
                Order::STATUS_PENDING,
                Order::STATUS_PROCESSING,
                Order::STATUS_SHIPPED,
                Order::STATUS_COMPLETED,
                Order::STATUS_CANCELLED,
            ])],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
        ]);
    }
}
