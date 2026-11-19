<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentProvider;
use App\Enums\PaymentStatus;
use App\Enums\StoreStatus;
use App\Models\CartItem;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Support\MediaUrl;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class DashboardAnalyticsService
{
    /**
     * Status values counted as realized store/platform revenue.
     *
     * @var list<string>
     */
    private const PAID_STATUSES = [
        OrderStatus::PAID->value,
        OrderStatus::PACKED->value,
        OrderStatus::SHIPPED->value,
        OrderStatus::COMPLETED->value,
    ];

    /**
     * Allowed lookback day windows (0 = all time).
     *
     * @var list<int>
     */
    private const ALLOWED_DAYS = [7, 30, 90, 0];

    /**
     * Build dashboard analytics for either a single store or the full platform.
     *
     * @return array<string, mixed>
     */
    public function build(?int $storeId = null, int $days = 30, string $granularity = 'daily', bool $includePaymentAlerts = true): array
    {
        $normalizedDays = in_array($days, self::ALLOWED_DAYS, true) ? $days : 30;
        $normalizedGranularity = in_array($granularity, ['daily', 'weekly'], true) ? $granularity : 'daily';

        $now = now();
        $from = $normalizedDays > 0 ? $now->copy()->subDays($normalizedDays - 1)->startOfDay() : null;
        $prevFrom = $normalizedDays > 0 ? $from->copy()->subDays($normalizedDays) : null;
        $prevTo = $normalizedDays > 0 ? $from->copy()->subSecond() : null;

        $currentSummary = $this->queryOrderSummary($storeId, $from, $now);
        $previousSummary = $prevFrom !== null && $prevTo !== null
            ? $this->queryOrderSummary($storeId, $prevFrom, $prevTo)
            : null;

        $dailyRows = $this->queryDailySeries($storeId, $from, $now);
        $series = $this->formatChartSeries($dailyRows, $normalizedDays, $normalizedGranularity, $now);

        $sparklineBuckets = array_slice($series, -8);
        $revenueSparkline = array_map(static fn (array $row): int => (int) $row['revenue'], $sparklineBuckets);
        $ordersSparkline = array_map(static fn (array $row): int => (int) $row['orders'], $sparklineBuckets);
        $aovSparkline = array_map(static fn (array $row): int => $row['orders'] > 0 ? intdiv((int) $row['revenue'], (int) $row['orders']) : 0, $sparklineBuckets);
        $customersSparkline = array_map(static fn (array $row): int => (int) $row['customers'], $sparklineBuckets);

        $currentAov = $currentSummary['paid_orders'] > 0
            ? intdiv($currentSummary['revenue'], $currentSummary['paid_orders'])
            : 0;
        $previousAov = $previousSummary !== null && $previousSummary['paid_orders'] > 0
            ? intdiv($previousSummary['revenue'], $previousSummary['paid_orders'])
            : 0;

        $totalOrders = $currentSummary['total_orders'];
        $completedCount = $currentSummary['completed_orders'];
        $completionRate = $totalOrders > 0 ? round(($completedCount / $totalOrders) * 100, 1) : 0.0;

        $alerts = $this->queryOperationalAlerts($storeId, $includePaymentAlerts);
        $pipeline = $this->buildPipeline($storeId, $currentSummary);

        $result = [
            'scope' => $storeId !== null ? 'store' : 'platform',
            'period' => [
                'days' => $normalizedDays,
                'granularity' => $normalizedGranularity,
                'label' => match ($normalizedDays) {
                    7 => '7 Hari Terakhir',
                    30 => '30 Hari Terakhir',
                    90 => '90 Hari Terakhir',
                    default => 'Semua Waktu',
                },
                'from' => $from?->toIso8601String(),
                'to' => $now->toIso8601String(),
            ],
            'kpis' => [
                'revenue' => [
                    'value' => $currentSummary['revenue'],
                    'delta_percent' => $previousSummary !== null ? $this->computeDeltaPercent($currentSummary['revenue'], $previousSummary['revenue']) : null,
                    'sparkline' => $revenueSparkline,
                ],
                'orders' => [
                    'value' => $currentSummary['total_orders'],
                    'delta_percent' => $previousSummary !== null ? $this->computeDeltaPercent($currentSummary['total_orders'], $previousSummary['total_orders']) : null,
                    'sparkline' => $ordersSparkline,
                ],
                'customers' => [
                    'value' => $currentSummary['unique_customers'],
                    'delta_percent' => $previousSummary !== null ? $this->computeDeltaPercent($currentSummary['unique_customers'], $previousSummary['unique_customers']) : null,
                    'sparkline' => $customersSparkline,
                ],
                'avg_order_value' => [
                    'value' => $currentAov,
                    'delta_percent' => $previousSummary !== null ? $this->computeDeltaPercent($currentAov, $previousAov) : null,
                    'sparkline' => $aovSparkline,
                ],
            ],
            'revenue_series' => $series,
            'chart_summary' => [
                'total_revenue' => $currentSummary['revenue'],
                'paid_orders' => $currentSummary['paid_orders'],
                'unique_customers' => $currentSummary['unique_customers'],
                'completion_rate_percent' => $completionRate,
            ],
            'orders_overview' => [
                'total' => $totalOrders,
                'breakdown' => $this->buildOrderBreakdown($currentSummary),
            ],
            'pipeline' => $pipeline,
            'category_mix' => $this->queryCategoryMix($storeId, $from, $now),
            'top_products' => $this->queryTopProducts($storeId, $from, $now),
            'recent_orders' => $this->queryRecentOrders($storeId),
            'alerts' => $alerts,
        ];

        if ($storeId === null) {
            $result['platform_counts'] = [
                'active_stores' => Store::query()->where('status', StoreStatus::ACTIVE->value)->count(),
                'active_users' => User::query()->where('is_active', true)->count(),
                'active_products' => Product::query()->where('is_active', true)->count(),
                'needs_review_payments' => $alerts['needs_review_payments'],
            ];
        }

        return $result;
    }

    /**
     * @return array{
     *     total_orders: int,
     *     revenue: int,
     *     paid_orders: int,
     *     completed_orders: int,
     *     processing_orders: int,
     *     awaiting_orders: int,
     *     closed_orders: int,
     *     fulfilled_orders: int,
     *     unique_customers: int,
     * }
     */
    private function queryOrderSummary(?int $storeId, ?CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = Order::query()
            ->when($storeId !== null, static fn (Builder $q): Builder => $q->where('store_id', $storeId))
            ->when($from !== null, static fn (Builder $q): Builder => $q->whereBetween('created_at', [$from, $to]))
            ->selectRaw('status, COUNT(*) as order_count, COALESCE(SUM(total), 0) as total_sum')
            ->groupBy('status')
            ->get();

        $byStatus = [];
        foreach ($rows as $row) {
            $statusValue = $row->status instanceof OrderStatus ? $row->status->value : (string) $row->status;
            $byStatus[$statusValue] = [
                'count' => (int) $row->order_count,
                'sum' => (int) $row->total_sum,
            ];
        }

        $sumCount = static fn (array $statuses): int => array_sum(
            array_map(static fn (string $s): int => $byStatus[$s]['count'] ?? 0, $statuses),
        );
        $sumTotal = static fn (array $statuses): int => array_sum(
            array_map(static fn (string $s): int => $byStatus[$s]['sum'] ?? 0, $statuses),
        );

        $uniqueCustomers = (int) Order::query()
            ->join('checkouts', 'checkouts.id', '=', 'orders.checkout_id')
            ->when($storeId !== null, static fn ($q) => $q->where('orders.store_id', $storeId))
            ->when($from !== null, static fn ($q) => $q->whereBetween('orders.created_at', [$from, $to]))
            ->selectRaw('COUNT(DISTINCT checkouts.actor_scope) as unique_actors')
            ->value('unique_actors');

        return [
            'total_orders' => array_sum(array_column($byStatus, 'count')),
            'revenue' => $sumTotal(self::PAID_STATUSES),
            'paid_orders' => $sumCount(self::PAID_STATUSES),
            'completed_orders' => $sumCount([OrderStatus::COMPLETED->value]),
            'processing_orders' => $sumCount([OrderStatus::PAID->value, OrderStatus::PACKED->value, OrderStatus::SHIPPED->value]),
            'awaiting_orders' => $sumCount([OrderStatus::PENDING->value, OrderStatus::AWAITING_VERIFICATION->value]),
            'closed_orders' => $sumCount([OrderStatus::CANCELLED->value, OrderStatus::EXPIRED->value, OrderStatus::REFUNDED->value]),
            'fulfilled_orders' => $sumCount([OrderStatus::SHIPPED->value, OrderStatus::COMPLETED->value]),
            'unique_customers' => $uniqueCustomers,
        ];
    }

    /**
     * @return array<string, array{revenue: int, orders: int, customers: int}>
     */
    private function queryDailySeries(?int $storeId, ?CarbonInterface $from, CarbonInterface $to): array
    {
        $paidList = self::PAID_STATUSES;
        $placeholders = implode(', ', array_fill(0, count($paidList), '?'));

        $rows = DB::table('orders')
            ->join('checkouts', 'checkouts.id', '=', 'orders.checkout_id')
            ->when($storeId !== null, static fn ($q) => $q->where('orders.store_id', $storeId))
            ->when($from !== null, static fn ($q) => $q->whereBetween('orders.created_at', [$from, $to]))
            ->selectRaw(
                "DATE(orders.created_at) as bucket_date, COUNT(*) as orders_count, COUNT(DISTINCT checkouts.actor_scope) as customers_count, COALESCE(SUM(CASE WHEN orders.status IN ({$placeholders}) THEN orders.total ELSE 0 END), 0) as revenue_sum",
                $paidList,
            )
            ->groupByRaw('DATE(orders.created_at)')
            ->orderBy('bucket_date')
            ->get();

        $mapped = [];
        foreach ($rows as $row) {
            $mapped[(string) $row->bucket_date] = [
                'revenue' => (int) $row->revenue_sum,
                'orders' => (int) $row->orders_count,
                'customers' => (int) $row->customers_count,
            ];
        }

        return $mapped;
    }

    /**
     * @param  array<string, array{revenue: int, orders: int, customers: int}>  $dailyRows
     * @return list<array{date: string, label: string, revenue: int, orders: int, customers: int}>
     */
    private function formatChartSeries(array $dailyRows, int $days, string $granularity, CarbonInterface $now): array
    {
        $spanDays = $days > 0 ? $days : 30;
        if ($days === 0 && $dailyRows !== []) {
            $firstDate = array_key_first($dailyRows);
            if ($firstDate !== null) {
                $diff = (int) $now->copy()->startOfDay()->diffInDays($firstDate, true);
                $spanDays = max(7, min(90, $diff + 1));
            }
        }

        $dailyPadded = [];
        for ($i = $spanDays - 1; $i >= 0; $i--) {
            $day = $now->copy()->subDays($i);
            $key = $day->format('Y-m-d');
            $entry = $dailyRows[$key] ?? ['revenue' => 0, 'orders' => 0, 'customers' => 0];
            $dailyPadded[] = [
                'date' => $key,
                'label' => $day->translatedFormat('d M'),
                'revenue' => $entry['revenue'],
                'orders' => $entry['orders'],
                'customers' => $entry['customers'],
            ];
        }

        if ($granularity === 'daily' && count($dailyPadded) <= 31) {
            return $dailyPadded;
        }

        $buckets = [];
        foreach (array_chunk($dailyPadded, 7) as $chunk) {
            $first = $chunk[0];
            $buckets[] = [
                'date' => $first['date'],
                'label' => $first['label'],
                'revenue' => array_sum(array_column($chunk, 'revenue')),
                'orders' => array_sum(array_column($chunk, 'orders')),
                'customers' => array_sum(array_column($chunk, 'customers')),
            ];
        }

        return $buckets;
    }

    /**
     * @param  array<string, int>  $summary
     * @return list<array{key: string, label: string, count: int, percent: float, color: string}>
     */
    private function buildOrderBreakdown(array $summary): array
    {
        $total = max(0, (int) $summary['total_orders']);
        $pct = static fn (int $n): float => $total > 0 ? round(($n / $total) * 100, 1) : 0.0;

        return [
            [
                'key' => 'completed',
                'label' => 'Selesai',
                'count' => (int) $summary['completed_orders'],
                'percent' => $pct((int) $summary['completed_orders']),
                'color' => '#165b33',
            ],
            [
                'key' => 'processing',
                'label' => 'Diproses / Dikirim',
                'count' => (int) $summary['processing_orders'],
                'percent' => $pct((int) $summary['processing_orders']),
                'color' => '#0d9488',
            ],
            [
                'key' => 'awaiting',
                'label' => 'Menunggu Bayar / Verifikasi',
                'count' => (int) $summary['awaiting_orders'],
                'percent' => $pct((int) $summary['awaiting_orders']),
                'color' => '#f59e0b',
            ],
            [
                'key' => 'closed',
                'label' => 'Batal / Kedaluwarsa / Refund',
                'count' => (int) $summary['closed_orders'],
                'percent' => $pct((int) $summary['closed_orders']),
                'color' => '#d93829',
            ],
        ];
    }

    /**
     * @param  array<string, int>  $summary
     * @return list<array{key: string, label: string, count: int, rate_percent: float}>
     */
    private function buildPipeline(?int $storeId, array $summary): array
    {
        $activeCartQty = (int) CartItem::query()
            ->when($storeId !== null, static function (Builder $q) use ($storeId): void {
                $q->whereHas('variant', static fn (Builder $vq): Builder => $vq->where('store_id', $storeId));
            })
            ->sum('qty');

        $entered = (int) $summary['total_orders'];
        $paid = (int) $summary['paid_orders'];
        $fulfilled = (int) $summary['fulfilled_orders'];

        $rateFromEntered = static fn (int $n): float => $entered > 0 ? round(($n / $entered) * 100, 1) : 0.0;

        return [
            [
                'key' => 'cart',
                'label' => 'Item di Keranjang Aktif',
                'count' => $activeCartQty,
                'rate_percent' => 100.0,
            ],
            [
                'key' => 'orders',
                'label' => 'Order Masuk',
                'count' => $entered,
                'rate_percent' => $entered > 0 ? 100.0 : 0.0,
            ],
            [
                'key' => 'paid',
                'label' => 'Terbayar',
                'count' => $paid,
                'rate_percent' => $rateFromEntered($paid),
            ],
            [
                'key' => 'fulfilled',
                'label' => 'Dikirim & Selesai',
                'count' => $fulfilled,
                'rate_percent' => $rateFromEntered($fulfilled),
            ],
        ];
    }

    /**
     * @return list<array{category_id: int, name: string, revenue: int, units_sold: int, percent: float, color: string}>
     */
    private function queryCategoryMix(?int $storeId, ?CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('product_variants', 'product_variants.id', '=', 'order_items.variant_id')
            ->join('products', 'products.id', '=', 'product_variants.product_id')
            ->join('categories', 'categories.id', '=', 'products.category_id')
            ->whereIn('orders.status', self::PAID_STATUSES)
            ->when($storeId !== null, static fn ($q) => $q->where('orders.store_id', $storeId))
            ->when($from !== null, static fn ($q) => $q->whereBetween('orders.created_at', [$from, $to]))
            ->selectRaw('categories.id as category_id, categories.name as category_name, COALESCE(SUM(order_items.subtotal), 0) as revenue_sum, COALESCE(SUM(order_items.qty), 0) as units_sum')
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('revenue_sum')
            ->limit(5)
            ->get();

        $totalRevenue = max(0, (int) $rows->sum('revenue_sum'));
        $palette = ['#165b33', '#1b7a43', '#0d9488', '#f59e0b', '#64748b'];

        return $rows->values()->map(static function (object $row, int $idx) use ($totalRevenue, $palette): array {
            $rev = (int) $row->revenue_sum;

            return [
                'category_id' => (int) $row->category_id,
                'name' => (string) $row->category_name,
                'revenue' => $rev,
                'units_sold' => (int) $row->units_sum,
                'percent' => $totalRevenue > 0 ? round(($rev / $totalRevenue) * 100, 1) : 0.0,
                'color' => $palette[$idx % count($palette)],
            ];
        })->all();
    }

    /**
     * @return list<array{
     *     product_id: int,
     *     name: string,
     *     slug: ?string,
     *     sku: string,
     *     thumbnail_url: ?string,
     *     units_sold: int,
     *     revenue: int,
     *     available_stock: int,
     * }>
     */
    private function queryTopProducts(?int $storeId, ?CarbonInterface $from, CarbonInterface $to): array
    {
        $rows = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('product_variants', 'product_variants.id', '=', 'order_items.variant_id')
            ->whereIn('orders.status', self::PAID_STATUSES)
            ->when($storeId !== null, static fn ($q) => $q->where('orders.store_id', $storeId))
            ->when($from !== null, static fn ($q) => $q->whereBetween('orders.created_at', [$from, $to]))
            ->selectRaw('product_variants.product_id as product_id, COALESCE(SUM(order_items.qty), 0) as units_sold, COALESCE(SUM(order_items.subtotal), 0) as revenue_sum, MAX(order_items.product_name_snapshot) as sample_name, MAX(order_items.sku_snapshot) as sample_sku')
            ->groupBy('product_variants.product_id')
            ->orderByDesc('units_sold')
            ->orderByDesc('revenue_sum')
            ->limit(5)
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $productIds = $rows->pluck('product_id')->map(static fn (mixed $id): int => (int) $id)->all();
        $products = Product::query()
            ->whereIn('id', $productIds)
            ->with([
                'images' => static function ($img): void {
                    $img->orderByDesc('is_primary')->orderBy('sort_order')->orderBy('id');
                },
                'variants.inventory',
            ])
            ->get()
            ->keyBy('id');

        return $rows->map(static function (object $row) use ($products): array {
            $productId = (int) $row->product_id;
            /** @var ?Product $product */
            $product = $products->get($productId);

            $thumbUrl = null;
            $availableStock = 0;
            if ($product !== null) {
                $primary = $product->images->firstWhere('is_primary', true) ?? $product->images->first();
                $path = $primary?->path_thumb ?? $primary?->path_medium ?? $primary?->path_original;
                $thumbUrl = MediaUrl::publicDisk(is_string($path) ? $path : null);
                $availableStock = (int) $product->variants->sum(
                    static fn ($variant): int => $variant->inventory?->availableQty() ?? 0,
                );
            }

            return [
                'product_id' => $productId,
                'name' => $product?->name ?? (string) $row->sample_name,
                'slug' => $product?->slug,
                'sku' => (string) $row->sample_sku,
                'thumbnail_url' => $thumbUrl,
                'units_sold' => (int) $row->units_sold,
                'revenue' => (int) $row->revenue_sum,
                'available_stock' => $availableStock,
            ];
        })->values()->all();
    }

    /**
     * @return list<array{
     *     id: int,
     *     code: string,
     *     customer_name: string,
     *     store_name: string,
     *     total: int,
     *     status: string,
     *     status_label: string,
     *     created_at: ?string,
     * }>
     */
    private function queryRecentOrders(?int $storeId): array
    {
        return Order::query()
            ->when($storeId !== null, static fn (Builder $q): Builder => $q->where('store_id', $storeId))
            ->with([
                'store:id,name,slug',
                'checkout:id,code,customer_snapshot',
            ])
            ->latest('id')
            ->limit(7)
            ->get()
            ->map(static function (Order $order): array {
                $customerSnapshot = is_array($order->checkout?->customer_snapshot)
                    ? $order->checkout->customer_snapshot
                    : [];
                $customerName = trim((string) ($customerSnapshot['name'] ?? ''));

                return [
                    'id' => $order->id,
                    'code' => $order->code,
                    'customer_name' => $customerName !== '' ? $customerName : 'Pembeli',
                    'store_name' => $order->store?->name ?? '-',
                    'total' => (int) $order->total,
                    'status' => $order->status->value,
                    'status_label' => $order->status->label(),
                    'created_at' => $order->created_at?->utc()->toIso8601ZuluString(),
                ];
            })
            ->all();
    }

    /**
     * @return array{
     *     pending_manual_verifications: int,
     *     needs_review_payments: int,
     *     pending_fulfillment: int,
     *     low_stock_variants: int,
     * }
     */
    private function queryOperationalAlerts(?int $storeId, bool $includePaymentAlerts = true): array
    {
        $manualVerifications = $includePaymentAlerts
            ? Payment::query()
                ->where('provider', PaymentProvider::MANUAL_TRANSFER->value)
                ->where('status', PaymentStatus::PENDING->value)
                ->whereNotNull('proof_path')
                ->when($storeId !== null, static function (Builder $q) use ($storeId): void {
                    $q->whereHas('checkout.orders', static fn (Builder $oq): Builder => $oq->where('store_id', $storeId));
                })
                ->count()
            : 0;

        $needsReview = $includePaymentAlerts
            ? Payment::query()
                ->where('needs_review', true)
                ->when($storeId !== null, static function (Builder $q) use ($storeId): void {
                    $q->whereHas('checkout.orders', static fn (Builder $oq): Builder => $oq->where('store_id', $storeId));
                })
                ->count()
            : 0;

        $pendingFulfillment = Order::query()
            ->when($storeId !== null, static fn (Builder $q): Builder => $q->where('store_id', $storeId))
            ->whereIn('status', [OrderStatus::PAID->value, OrderStatus::PACKED->value])
            ->count();

        $lowStockVariants = Inventory::query()
            ->whereRaw('(qty_on_hand - qty_reserved) <= ?', [5])
            ->whereHas('variant', static function (Builder $q) use ($storeId): void {
                $q->where('is_active', true)
                    ->when($storeId !== null, static fn (Builder $vq): Builder => $vq->where('store_id', $storeId));
            })
            ->count();

        return [
            'pending_manual_verifications' => $manualVerifications,
            'needs_review_payments' => $needsReview,
            'pending_fulfillment' => $pendingFulfillment,
            'low_stock_variants' => $lowStockVariants,
        ];
    }

    private function computeDeltaPercent(int $current, int $previous): float
    {
        if ($previous <= 0) {
            return $current > 0 ? 100.0 : 0.0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }
}
