<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Platform;
use App\Models\ProductionRequest;
use App\Support\BomsCache;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OwnerDashboardController extends Controller
{
    public function index(Request $request)
    {
        $filterStart = $request->query('start');
        $filterEnd = $request->query('end');
        $dateError = null;

        if ($filterStart && $filterEnd) {
            if ($filterStart > $filterEnd) {
                $dateError = 'Tanggal akhir harus setelah tanggal awal.';
                $start = now()->subDays(29)->toDateString();
                $end = now()->toDateString();
            } else {
                $start = $filterStart;
                $end = $filterEnd;
            }
        } else {
            $start = now()->subDays(29)->toDateString();
            $end = now()->toDateString();
        }

        // Nilai yang ditampilkan kembali di input, supaya user tidak perlu
        // mengetik ulang walau inputnya invalid (start > end).
        $inputStart = $filterStart ?: $start;
        $inputEnd = $filterEnd ?: $end;

        $cacheSuffix = 'owner_dashboard:'.md5(json_encode([$start, $end, $inputStart, $inputEnd, $dateError, now()->toDateString()]));

        $viewData = BomsCache::remember(
            [BomsCache::DOMAIN_ORDERS, BomsCache::DOMAIN_CATALOG, BomsCache::DOMAIN_MATERIALS, BomsCache::DOMAIN_PRODUCTION],
            $cacheSuffix,
            function () use ($start, $end, $inputStart, $inputEnd, $dateError): array {
                $days = (int) (Carbon::parse($start)->diffInDays(Carbon::parse($end)) + 1);

                $prevEnd = Carbon::parse($start)->subDay()->toDateString();
                $prevStart = Carbon::parse($prevEnd)->subDays($days - 1)->toDateString();
                $endExcl = Carbon::parse($end)->addDay()->toDateString();
                $prevEndExcl = Carbon::parse($prevEnd)->addDay()->toDateString();

                $todayStart = now()->startOfDay()->toDateTimeString();
                $todayEnd = now()->endOfDay()->toDateTimeString();

                // 5 agregat ringkasan digabung dalam 1 round-trip database
                $agg = DB::selectOne('
                    SELECT
                        o.total_orders,
                        o.prev_orders,
                        o.total_sales,
                        o.prev_sales,
                        oi.prev_qty,
                        p.low_stock_count,
                        p.finished_stock_total,
                        m.raw_material_count,
                        m.low_material_count,
                        pr.waiting_count,
                        pr.in_process_count,
                        pr.completed_today_count,
                        pr.active_requested,
                        pr.active_produced,
                        pr.urgent_count
                    FROM (
                        SELECT
                            COALESCE(SUM(CASE WHEN order_date >= ? AND order_date < ? THEN 1 ELSE 0 END), 0) AS total_orders,
                            COALESCE(SUM(CASE WHEN order_date >= ? AND order_date < ? THEN 1 ELSE 0 END), 0) AS prev_orders,
                            COALESCE(SUM(CASE WHEN order_date >= ? AND order_date < ? THEN total_amount ELSE 0 END), 0) AS total_sales,
                            COALESCE(SUM(CASE WHEN order_date >= ? AND order_date < ? THEN total_amount ELSE 0 END), 0) AS prev_sales
                        FROM orders
                        WHERE order_date >= ? AND order_date < ?
                    ) o
                    CROSS JOIN (
                        SELECT COALESCE(SUM(oi.qty), 0) AS prev_qty
                        FROM order_items oi
                        INNER JOIN orders ord ON ord.id = oi.order_id
                        WHERE ord.order_date >= ? AND ord.order_date < ?
                    ) oi
                    CROSS JOIN (
                        SELECT
                            COALESCE(SUM(CASE WHEN min_stock IS NOT NULL AND current_stock < min_stock THEN 1 ELSE 0 END), 0) AS low_stock_count,
                            COALESCE(SUM(current_stock), 0) AS finished_stock_total
                        FROM products
                        WHERE is_active = ?
                    ) p
                    CROSS JOIN (
                        SELECT
                            COUNT(*) AS raw_material_count,
                            COALESCE(SUM(CASE WHEN current_stock <= safety_stock THEN 1 ELSE 0 END), 0) AS low_material_count
                        FROM raw_materials
                        WHERE is_active = ?
                    ) m
                    CROSS JOIN (
                        SELECT
                            COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS waiting_count,
                            COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS in_process_count,
                            COALESCE(SUM(CASE WHEN status = ? AND completed_at BETWEEN ? AND ? THEN 1 ELSE 0 END), 0) AS completed_today_count,
                            COALESCE(SUM(CASE WHEN status IN (?, ?) THEN qty_requested ELSE 0 END), 0) AS active_requested,
                            COALESCE(SUM(CASE WHEN status IN (?, ?) THEN qty_produced ELSE 0 END), 0) AS active_produced,
                            COALESCE(SUM(CASE WHEN source = ? AND status = ? THEN 1 ELSE 0 END), 0) AS urgent_count
                        FROM production_requests
                    ) pr
                ', [
                    $start,
                    $endExcl,
                    $prevStart,
                    $prevEndExcl,
                    $start,
                    $endExcl,
                    $prevStart,
                    $prevEndExcl,
                    $prevStart,
                    $endExcl,
                    $prevStart,
                    $prevEndExcl,
                    true,
                    true,
                    ProductionRequest::STATUS_WAITING,
                    ProductionRequest::STATUS_IN_PROCESS,
                    ProductionRequest::STATUS_COMPLETED,
                    $todayStart,
                    $todayEnd,
                    ProductionRequest::STATUS_WAITING,
                    ProductionRequest::STATUS_IN_PROCESS,
                    ProductionRequest::STATUS_WAITING,
                    ProductionRequest::STATUS_IN_PROCESS,
                    ProductionRequest::SOURCE_ORDER,
                    ProductionRequest::STATUS_WAITING,
                ]);

                $totalOrders = (int) ($agg->total_orders ?? 0);
                $prevOrders = (int) ($agg->prev_orders ?? 0);
                $totalSales = (float) ($agg->total_sales ?? 0);
                $prevSales = (float) ($agg->prev_sales ?? 0);
                $prevQty = (int) ($agg->prev_qty ?? 0);
                $lowStockCount = (int) ($agg->low_stock_count ?? 0);
                $finishedStockTotal = (int) ($agg->finished_stock_total ?? 0);
                $rawMaterialCount = (int) ($agg->raw_material_count ?? 0);
                $lowMaterialCount = (int) ($agg->low_material_count ?? 0);

                $waiting = (int) ($agg->waiting_count ?? 0);
                $inProcess = (int) ($agg->in_process_count ?? 0);
                $completedToday = (int) ($agg->completed_today_count ?? 0);
                $activeRequested = (int) ($agg->active_requested ?? 0);
                $activeProduced = (int) ($agg->active_produced ?? 0);
                $productionProgress = $activeRequested > 0 ? round($activeProduced / $activeRequested * 100) : 0;
                $urgentCount = (int) ($agg->urgent_count ?? 0);

                // Semua item order pada periode dalam 1 JOIN query
                $soldItems = DB::table('order_items as oi')
                    ->join('orders as o', 'o.id', '=', 'oi.order_id')
                    ->leftJoin('products as p', 'p.id', '=', 'oi.product_id')
                    ->leftJoin('product_groups as g', 'g.id', '=', 'p.group_id')
                    ->where('o.order_date', '>=', $start)
                    ->where('o.order_date', '<', $endExcl)
                    ->select([
                        'oi.product_id',
                        'oi.qty',
                        'oi.subtotal',
                        'p.sku',
                        'p.variant_name',
                        'p.group_id',
                        'g.name as group_name',
                        'g.code as group_code',
                    ])
                    ->get();

                $totalQty = (int) $soldItems->sum('qty');
                $topQtyTotal = $totalQty ?: 1;

                // Per varian (SKU)
                $topVariants = $soldItems
                    ->groupBy('product_id')
                    ->map(function ($rows) use ($topQtyTotal): array {
                        $first = $rows->first();
                        $qty = (int) $rows->sum('qty');

                        return [
                            'name' => $first->group_name ?? 'Produk dihapus',
                            'variant' => $first->variant_name,
                            'sku' => $first->sku ?? '-',
                            'qty' => $qty,
                            'revenue' => (float) $rows->sum('subtotal'),
                            'percentage' => round($qty / $topQtyTotal * 100, 1),
                        ];
                    })
                    ->sortByDesc('qty')
                    ->values()
                    ->all();

                // Per produk induk, dengan rincian varian
                $topProducts = $soldItems
                    ->groupBy(fn (object $item): int => (int) ($item->group_id ?? 0))
                    ->map(function ($rows) use ($topQtyTotal): array {
                        $first = $rows->first();
                        $qty = (int) $rows->sum('qty');

                        return [
                            'name' => $first->group_name ?? 'Produk dihapus',
                            'code' => $first->group_code ?? '-',
                            'qty' => $qty,
                            'revenue' => (float) $rows->sum('subtotal'),
                            'percentage' => round($qty / $topQtyTotal * 100, 1),
                            'variants' => $rows->groupBy('product_id')->map(function ($v): array {
                                $row = $v->first();

                                return [
                                    'sku' => $row->sku ?? '-',
                                    'variant' => $row->variant_name,
                                    'qty' => (int) $v->sum('qty'),
                                ];
                            })->sortByDesc('qty')->values()->all(),
                        ];
                    })
                    ->sortByDesc('qty')
                    ->values()
                    ->all();

                return [
                    'filterStart' => $start,
                    'filterEnd' => $end,
                    'inputStart' => $inputStart,
                    'inputEnd' => $inputEnd,
                    'dateError' => $dateError,

                    'totalOrders' => $totalOrders,
                    'orderGrowth' => $this->growth($totalOrders, $prevOrders),
                    'totalSales' => $totalSales,
                    'salesGrowth' => $this->growth($totalSales, $prevSales),
                    'totalQty' => $totalQty,
                    'qtyGrowth' => $this->growth($totalQty, $prevQty),
                    'lowStockCount' => $lowStockCount,

                    'finishedStockTotal' => $finishedStockTotal,
                    'rawMaterialCount' => $rawMaterialCount,
                    'lowMaterialCount' => $lowMaterialCount,

                    'waiting' => $waiting,
                    'inProcess' => $inProcess,
                    'completedToday' => $completedToday,
                    'productionProgress' => $productionProgress,
                    'urgentCount' => $urgentCount,

                    'topProducts' => $topProducts,
                    'topVariants' => $topVariants,
                    'initialChartData' => $this->chartSeries($start, $end),
                ];
            }
        );

        $viewData['topProducts'] = collect($viewData['topProducts']);
        $viewData['topVariants'] = collect($viewData['topVariants']);

        return view('owner.dashboard.index', $viewData);
    }

    public function data(Request $request)
    {
        $start = $request->query('start') ?: now()->subDays(29)->toDateString();
        $end = $request->query('end') ?: now()->toDateString();

        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }

        return response()->json($this->chartSeries($start, $end));
    }

    /**
     * @return array<string, mixed>
     */
    private function chartSeries(string $start, string $end): array
    {
        return BomsCache::remember(
            [BomsCache::DOMAIN_ORDERS, BomsCache::DOMAIN_CATALOG],
            "owner_dashboard_chart:{$start}:{$end}",
            function () use ($start, $end): array {
                $platforms = Platform::orderBy('name')->get(['id', 'name']);

                $chartEndExcl = Carbon::parse($end)->addDay()->toDateString();

                $rows = Order::selectRaw('platform_id, order_date, SUM(total_amount) as total')
                    ->where('order_date', '>=', $start)
                    ->where('order_date', '<', $chartEndExcl)
                    ->groupBy('platform_id', 'order_date')
                    ->get();

                $series = [];

                foreach ($platforms as $platform) {
                    $byDate = [];
                    for ($d = Carbon::parse($start); $d->lte(Carbon::parse($end)); $d->addDay()) {
                        $byDate[$d->toDateString()] = 0;
                    }

                    foreach ($rows->where('platform_id', $platform->id) as $row) {
                        $byDate[$row->order_date->toDateString()] += (float) $row->total;
                    }

                    $series[] = [
                        'platform' => $platform->name,
                        'dates' => array_keys($byDate),
                        'values' => array_values($byDate),
                    ];
                }

                return ['series' => $series];
            }
        );
    }

    private function growth($current, $previous): float
    {
        if ($previous == 0) {
            return $current > 0 ? 100.0 : 0.0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }
}
