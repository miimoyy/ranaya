<?php

namespace App\Services;

use App\Models\BusinessProfile;
use App\Models\DemandRequest;
use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\OrderBusiness;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class InsightService
{
    /**
     * @return array<string, mixed>
     */
    public function dashboardData(BusinessProfile $business): array
    {
        return [
            'revenue' => $this->revenueSummary($business),
            'revenueSeries' => $this->revenueSeries($business, 14),
            'topProducts' => $this->topProducts($business, 5),
            'lowStock' => $business->products()
                ->with('variants')
                ->where('status', Product::STATUS_ACTIVE)
                ->get()
                ->filter(fn (Product $product): bool => $product->totalStock() <= 5)
                ->sortBy(fn (Product $product): int => $product->totalStock())
                ->values(),
            'stockPredictions' => $this->stockPredictions($business),
            'productPerformance' => $this->productPerformance($business),
            'salesForecast' => $this->salesForecast($business),
            'warnings' => $this->earlyWarnings($business),
            'bundles' => $this->bundleSuggestions($business),
            'pendingOrders' => $business->orderParts()->whereIn('status', [Order::STATUS_PENDING, Order::STATUS_PROCESSING])->count(),
            'openDemands' => $this->matchingDemands($business)->count(),
            'offersSent' => $business->offers()->where('status', 'offered')->count(),
        ];
    }

    /**
     * Satu definisi pendapatan UMKM (dipakai dashboard, riwayat transaksi,
     * dan keuangan):
     * - Omzet per bagian = jumlah yang dibayar pembeli untuk bagian itu
     *   (produk + ongkir − diskon bagian), dari bagian yang LUNAS & TIDAK DIBATALKAN
     *   pada pesanan non-sandbox.
     * - Hak bersih per bagian = omzet bagian − biaya platform bagian itu
     *   (seller_net_amount tersimpan bila ada). Fee 0% → hak bersih = omzet.
     */
    public function partOmzet(OrderBusiness $part): float
    {
        if ($part->status === Order::STATUS_CANCELLED || $part->order === null) {
            return 0.0;
        }

        return $part->order->payableSubtotalForPart($part);
    }

    public function partNet(OrderBusiness $part): float
    {
        if ($part->status === Order::STATUS_CANCELLED) {
            return 0.0;
        }

        $storedNet = (float) $part->seller_net_amount;

        if ($storedNet > 0) {
            return $storedNet;
        }

        return max(0.0, round($this->partOmzet($part) - (float) $part->platform_fee, 2));
    }

    /**
     * Tarif komisi yang berlaku untuk bagian ini: snapshot persen pesanan
     * bila ada, jika tidak mengikuti fee platform aktif (saat ini 0%).
     */
    public function partFeePercent(OrderBusiness $part): float
    {
        return $part->platform_fee_percent !== null
            ? (float) $part->platform_fee_percent
            : \App\Models\PlatformSetting::platformFeePercent();
    }

    /**
     * Bagian pesanan yang menjadi basis omzet: lunas & tidak dibatalkan, non-sandbox.
     * Satu definisi untuk admin, dashboard UMKM, riwayat, dan keuangan (FR-38 butir 5);
     * basis yang sama dengan dashboard admin (paidParts) agar kartu tidak Rp0 pada
     * pesanan lunas yang masih diproses (FR-37 #26).
     *
     * @return Collection<int, OrderBusiness>
     */
    public function completedParts(BusinessProfile $business, ?Carbon $from = null, ?Carbon $to = null): Collection
    {
        return OrderBusiness::query()
            ->with(['order.items', 'order.voucher', 'order.orderBusinesses'])
            ->where('business_id', $business->id)
            ->where('status', '!=', Order::STATUS_CANCELLED)
            ->where('payment_status', OrderBusiness::PAYMENT_PAID)
            ->whereHas('order', function (Builder $query) use ($from, $to): void {
                $query->where('is_sandbox', false)
                    ->where('payment_method', '!=', 'sandbox')
                    ->when($from !== null && $to !== null, fn ($q) => $q->whereBetween('created_at', [$from, $to]));
            })
            ->get();
    }

    public function revenueBetween(BusinessProfile $business, Carbon $from, Carbon $to): float
    {
        return round((float) $this->completedParts($business, $from, $to)
            ->sum(fn (OrderBusiness $part): float => $this->partOmzet($part)), 2);
    }

    public function netRevenueBetween(BusinessProfile $business, Carbon $from, Carbon $to): float
    {
        return round((float) $this->completedParts($business, $from, $to)
            ->sum(fn (OrderBusiness $part): float => $this->partNet($part)), 2);
    }

    public function platformFeeBetween(BusinessProfile $business, Carbon $from, Carbon $to): float
    {
        return round((float) $this->completedParts($business, $from, $to)
            ->sum(fn (OrderBusiness $part): float => (float) $part->platform_fee), 2);
    }

    /**
     * @return array{today: float, week: float, month: float}
     */
    public function revenueSummary(BusinessProfile $business): array
    {
        $now = Carbon::now();

        return [
            'today' => $this->revenueBetween($business, $now->copy()->startOfDay(), $now->copy()->endOfDay()),
            'week' => $this->revenueBetween($business, $now->copy()->startOfWeek(), $now->copy()->endOfWeek()),
            'month' => $this->revenueBetween($business, $now->copy()->startOfMonth(), $now->copy()->endOfMonth()),
        ];
    }

    /**
     * @return array{labels: array<int, string>, values: array<int, float>}
     */
    public function revenueSeries(BusinessProfile $business, int $days = 14): array
    {
        $start = Carbon::now()->subDays($days - 1)->startOfDay();

        $totals = $this->completedParts($business, $start, Carbon::now()->endOfDay())
            ->groupBy(fn (OrderBusiness $part): string => $part->order->created_at->toDateString())
            ->map(fn (Collection $parts): float => (float) $parts->sum(fn (OrderBusiness $part): float => $this->partOmzet($part)));

        $labels = [];
        $values = [];

        for ($i = 0; $i < $days; $i++) {
            $date = $start->copy()->addDays($i);
            $labels[] = $date->translatedFormat('d M');
            $values[] = round((float) ($totals[$date->toDateString()] ?? 0), 2);
        }

        return ['labels' => $labels, 'values' => $values];
    }

    /**
     * @return Collection<int, array{name: string, quantity: int, revenue: float}>
     */
    public function topProducts(BusinessProfile $business, int $limit = 5): Collection
    {
        return $this->completedItems($business)
            ->whereNotNull('order_items.product_id')
            ->selectRaw('order_items.name as name, SUM(order_items.quantity) as quantity, SUM(order_items.subtotal) as revenue')
            ->groupBy('order_items.name')
            ->orderByDesc('quantity')
            ->limit($limit)
            ->get()
            ->map(fn ($row): array => [
                'name' => $row->name,
                'quantity' => (int) $row->quantity,
                'revenue' => (float) $row->revenue,
            ]);
    }

    /**
     * @return array<int, array{product: Product, avg_daily: float, days_left: ?int, restock: int}>
     */
    public function stockPredictions(BusinessProfile $business, int $days = 7): array
    {
        $products = $business->products()
            ->with('variants')
            ->where('status', Product::STATUS_ACTIVE)
            ->get()
            ->sortBy(fn (Product $product): int => $product->totalStock())
            ->values();

        if ($products->isEmpty()) {
            return [];
        }

        $sales = $this->soldByProduct($business, Carbon::now()->subDays($days - 1)->startOfDay(), Carbon::now()->endOfDay());
        $sales30 = $this->soldByProduct($business, Carbon::now()->subDays(29)->startOfDay(), Carbon::now()->endOfDay());

        return $products->map(function (Product $product) use ($sales, $sales30, $days): array {
            $sold7 = (int) ($sales[$product->id] ?? 0);
            $avgDaily = round($sold7 / $days, 2);

            if ($avgDaily <= 0) {
                $avgDaily = round(((int) ($sales30[$product->id] ?? 0)) / 30, 2);
            }

            $effectiveStock = $product->totalStock();
            $daysLeft = $avgDaily > 0 ? (int) floor($effectiveStock / $avgDaily) : null;
            $restock = max(0, (int) ceil($avgDaily * 14) - $effectiveStock);

            return [
                'product' => $product,
                'avg_daily' => $avgDaily,
                'days_left' => $daysLeft,
                'restock' => $restock,
            ];
        })->sortBy(fn (array $row): int => $row['days_left'] ?? PHP_INT_MAX)->values()->all();
    }

    /**
     * @return array<int, array{product: Product, sold_30: int, status: string, recommendation: string}>
     */
    public function productPerformance(BusinessProfile $business): array
    {
        $products = $business->products()->orderBy('name')->get();
        $sold30 = $this->soldByProduct($business, Carbon::now()->subDays(29)->startOfDay(), Carbon::now()->endOfDay());
        $totalSold = max(1, $sold30->sum());

        return $products->map(function (Product $product) use ($sold30, $totalSold): array {
            $quantity = (int) ($sold30[$product->id] ?? 0);
            $share = $quantity / $totalSold;

            [$status, $recommendation] = match (true) {
                $quantity === 0 => ['mati', 'Tidak ada penjualan 30 hari terakhir. Pertimbangkan diskon, bundling, atau hentikan produk ini.'],
                $share >= 0.25 || $quantity >= 20 => ['laris', 'Produk andalan. Jaga stok dan pertimbangkan menaikkan jumlah restock.'],
                default => ['normal', 'Penjualan stabil. Pertahankan stok saat ini dan pantau tren mingguan.'],
            };

            return [
                'product' => $product,
                'sold_30' => $quantity,
                'status' => $status,
                'recommendation' => $recommendation,
            ];
        })->sortByDesc('sold_30')->values()->all();
    }

    /**
     * @return array<int, array{product: Product, avg_daily: float, next_7: int, next_30: int}>
     */
    public function salesForecast(BusinessProfile $business): array
    {
        $products = $business->products()->where('status', Product::STATUS_ACTIVE)->orderBy('name')->get();
        $sales7 = $this->soldByProduct($business, Carbon::now()->subDays(6)->startOfDay(), Carbon::now()->endOfDay());
        $sales30 = $this->soldByProduct($business, Carbon::now()->subDays(29)->startOfDay(), Carbon::now()->endOfDay());

        return $products->map(function (Product $product) use ($sales7, $sales30): array {
            $avg7 = ((int) ($sales7[$product->id] ?? 0)) / 7;
            $avg30 = ((int) ($sales30[$product->id] ?? 0)) / 30;
            $avgDaily = $avg7 > 0 ? round(($avg7 * 0.6) + ($avg30 * 0.4), 2) : round($avg30, 2);

            return [
                'product' => $product,
                'avg_daily' => $avgDaily,
                'next_7' => (int) ceil($avgDaily * 7),
                'next_30' => (int) ceil($avgDaily * 30),
            ];
        })->filter(fn (array $row): bool => $row['next_30'] > 0)->sortByDesc('next_7')->take(6)->values()->all();
    }

    /**
     * @return array<int, array{level: string, title: string, message: string}>
     */
    public function earlyWarnings(BusinessProfile $business): array
    {
        $warnings = [];
        $now = Carbon::now();

        foreach ($this->stockPredictions($business) as $row) {
            if ($row['product']->totalStock() === 0) {
                $warnings[] = [
                    'level' => 'danger',
                    'title' => 'Stok habis',
                    'message' => "{$row['product']->name} sudah habis. Segera restock atau nonaktifkan sementara.",
                ];
            } elseif ($row['days_left'] !== null && $row['days_left'] < 7) {
                $warnings[] = [
                    'level' => 'warning',
                    'title' => 'Stok akan habis',
                    'message' => "{$row['product']->name} diperkirakan habis dalam {$row['days_left']} hari. Saran restock: {$row['restock']} unit.",
                ];
            }
        }

        $sales7 = $this->soldByProduct($business, $now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay());
        $salesPrev7 = $this->soldByProduct($business, $now->copy()->subDays(13)->startOfDay(), $now->copy()->subDays(7)->endOfDay());

        foreach ($business->products as $product) {
            $before = (int) ($salesPrev7[$product->id] ?? 0);
            $current = (int) ($sales7[$product->id] ?? 0);

            if ($before >= 3 && $current <= $before * 0.5) {
                $warnings[] = [
                    'level' => 'warning',
                    'title' => 'Penjualan turun drastis',
                    'message' => "{$product->name} turun dari {$before} menjadi {$current} unit dalam 7 hari terakhir.",
                ];
            }
        }

        $atRisk = OrderBusiness::query()
            ->with(['order.customer', 'business'])
            ->where('business_id', $business->id)
            ->whereNotIn('status', [Order::STATUS_COMPLETED, Order::STATUS_CANCELLED])
            ->whereHas('order', function (Builder $query) use ($now): void {
                $query->whereNotNull('deadline')
                    ->where('deadline', '<=', $now->copy()->addDays(3)->toDateString());
            })
            ->get();

        foreach ($atRisk as $part) {
            $warnings[] = [
                'level' => 'danger',
                'title' => 'Risiko telat',
                'message' => "Pesanan {$part->order->code} ({$part->order->customer->name}) mendekati deadline {$part->order->deadline->translatedFormat('d M Y')}.",
            ];
        }

        return array_slice($warnings, 0, 6);
    }

    /**
     * @return array<int, array{items: array<int, string>, orders: int}>
     */
    public function bundleSuggestions(BusinessProfile $business, int $limit = 3): array
    {
        $rows = $this->completedItems($business)
            ->whereNotNull('order_items.product_id')
            ->where('order_items.created_at', '>=', Carbon::now()->subDays(90))
            ->select('order_items.order_id', 'order_items.name')
            ->orderByDesc('order_items.order_id')
            ->limit(500)
            ->get()
            ->groupBy('order_id');

        $pairs = [];

        foreach ($rows as $items) {
            $names = $items->pluck('name')->unique()->sort()->values()->all();

            if (count($names) < 2) {
                continue;
            }

            for ($i = 0; $i < count($names); $i++) {
                for ($j = $i + 1; $j < count($names); $j++) {
                    $key = $names[$i].'|'.$names[$j];
                    $pairs[$key] = ($pairs[$key] ?? 0) + 1;
                }
            }
        }

        arsort($pairs);

        return collect($pairs)
            ->filter(fn (int $orders): bool => $orders >= 2)
            ->take($limit)
            ->map(fn (int $orders, string $key): array => [
                'items' => explode('|', $key),
                'orders' => $orders,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{revenue: float, other_income: float, expense: float, profit: float, series: array{labels: array<int, string>, revenue: array<int, float>, expense: array<int, float>}}
     */
    public function financeSummary(BusinessProfile $business): array
    {
        $now = Carbon::now();
        $monthStart = $now->copy()->startOfMonth();
        $monthEnd = $now->copy()->endOfMonth();

        $revenue = $this->revenueBetween($business, $monthStart, $monthEnd);
        $otherIncome = (float) $business->financialTransactions()
            ->where('type', FinancialTransaction::TYPE_INCOME)
            ->whereBetween('date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->sum('amount');
        $expense = (float) $business->financialTransactions()
            ->where('type', FinancialTransaction::TYPE_EXPENSE)
            ->whereBetween('date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->sum('amount');

        $labels = [];
        $revenueSeries = [];
        $expenseSeries = [];

        for ($i = 5; $i >= 0; $i--) {
            $start = $now->copy()->subMonths($i)->startOfMonth();
            $end = $start->copy()->endOfMonth();

            $labels[] = $start->translatedFormat('M Y');
            $revenueSeries[] = $this->revenueBetween($business, $start, $end);
            $expenseSeries[] = (float) $business->financialTransactions()
                ->where('type', FinancialTransaction::TYPE_EXPENSE)
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                ->sum('amount');
        }

        return [
            'revenue' => $revenue,
            'other_income' => $otherIncome,
            'expense' => $expense,
            'profit' => $revenue + $otherIncome - $expense,
            'series' => [
                'labels' => $labels,
                'revenue' => $revenueSeries,
                'expense' => $expenseSeries,
            ],
        ];
    }

    public function suggestedPrice(Product $product): ?float
    {
        $business = $product->business;

        if (! $business?->saran_harga_aktif || $product->cost_price === null) {
            return null;
        }

        $raw = (float) $product->cost_price * (1 + ($business->target_margin / 100));

        return (float) (round($raw / 500) * 500);
    }

    public function matchingDemands(BusinessProfile $business): Builder
    {
        $city = mb_strtolower(normalize_city($business->city));

        return DemandRequest::query()
            ->where('status', DemandRequest::STATUS_OPEN)
            ->whereDate('deadline', '>=', today()->toDateString())
            ->where('category_id', $business->category_id)
            ->where(function (Builder $query) use ($city): void {
                $query->whereRaw('LOWER(TRIM(city)) = ?', [$city])
                    ->orWhereRaw('LOWER(TRIM(city)) = ?', ['kota '.$city]);
            });
    }

    private function completedItems(BusinessProfile $business): Builder
    {
        return OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('order_businesses', function ($join): void {
                $join->on('order_businesses.order_id', '=', 'order_items.order_id')
                    ->on('order_businesses.business_id', '=', 'order_items.business_id');
            })
            ->where('orders.is_sandbox', false)
            ->where('orders.payment_method', '!=', 'sandbox')
            ->where('order_items.business_id', $business->id)
            ->where('order_businesses.status', Order::STATUS_COMPLETED)
            ->where('order_businesses.payment_status', OrderBusiness::PAYMENT_PAID);
    }

    /**
     * @return Collection<int, int>
     */
    private function soldByProduct(BusinessProfile $business, Carbon $from, Carbon $to): Collection
    {
        return $this->completedItems($business)
            ->whereNotNull('order_items.product_id')
            ->whereBetween('order_items.created_at', [$from, $to])
            ->selectRaw('order_items.product_id as product_id, SUM(order_items.quantity) as quantity')
            ->groupBy('order_items.product_id')
            ->pluck('quantity', 'product_id')
            ->map(fn ($quantity): int => (int) $quantity);
    }
}
