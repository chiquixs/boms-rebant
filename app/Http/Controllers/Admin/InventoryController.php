<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductGroup;
use App\Models\ProductStockMovement;
use App\Models\RawMaterial;
use App\Models\RawMaterialMovement;
use App\Support\BomsCache;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class InventoryController extends Controller
{
    public function index()
    {
        $payload = BomsCache::remember(
            [
                BomsCache::DOMAIN_INVENTORY,
                BomsCache::DOMAIN_CATALOG,
                BomsCache::DOMAIN_MATERIALS,
                BomsCache::DOMAIN_ORDERS,
                BomsCache::DOMAIN_PRODUCTION,
                BomsCache::DOMAIN_PROCUREMENT,
            ],
            'admin_inventory:'.now()->toDateString(),
            function (): array {
                $rawMaterials = RawMaterial::orderBy('name')->get();

                $lowStockMaterialsCount = $rawMaterials
                    ->filter(fn (RawMaterial $m): bool => $m->is_active && (float) $m->current_stock < (float) $m->safety_stock)
                    ->count();

                $products = Product::with('group')
                    ->where('is_active', true)
                    ->orderBy('group_id')
                    ->orderBy('variant_name')
                    ->get();

                $lowStockSkuCount = $products
                    ->filter(fn (Product $p): bool => $p->min_stock !== null && $p->current_stock < $p->min_stock)
                    ->count();

                $recentHistory = $this->buildCombinedHistory(limit: 50);

                $todayStart = now()->startOfDay()->toDateTimeString();
                $todayEnd = now()->endOfDay()->toDateTimeString();

                $todayAgg = DB::selectOne('
                    SELECT
                        p.in_count + m.in_count AS today_in_count,
                        p.out_count + m.out_count AS today_out_count
                    FROM (
                        SELECT
                            COALESCE(SUM(CASE WHEN qty_after > qty_before THEN 1 ELSE 0 END), 0) AS in_count,
                            COALESCE(SUM(CASE WHEN qty_after < qty_before THEN 1 ELSE 0 END), 0) AS out_count
                        FROM product_stock_movements
                        WHERE created_at BETWEEN ? AND ?
                    ) p
                    CROSS JOIN (
                        SELECT
                            COALESCE(SUM(CASE WHEN qty_after > qty_before THEN 1 ELSE 0 END), 0) AS in_count,
                            COALESCE(SUM(CASE WHEN qty_after < qty_before THEN 1 ELSE 0 END), 0) AS out_count
                        FROM raw_material_movements
                        WHERE created_at BETWEEN ? AND ?
                    ) m
                ', [$todayStart, $todayEnd, $todayStart, $todayEnd]);

                $todayInCount = (int) ($todayAgg->today_in_count ?? 0);
                $todayOutCount = (int) ($todayAgg->today_out_count ?? 0);

                return [
                    'rawMaterials' => $rawMaterials->map(fn (RawMaterial $m): array => $m->getAttributes())->all(),
                    'lowStockMaterialsCount' => $lowStockMaterialsCount,
                    'products' => $products->map(fn (Product $p): array => [
                        'attributes' => $p->getAttributes(),
                        'group' => $p->group?->getAttributes(),
                    ])->all(),
                    'lowStockSkuCount' => $lowStockSkuCount,
                    'recentHistory' => $recentHistory,
                    'todayInCount' => $todayInCount,
                    'todayOutCount' => $todayOutCount,
                ];
            }
        );

        $rawMaterials = BomsCache::hydrateCollection(RawMaterial::class, $payload['rawMaterials']);
        $products = new EloquentCollection(collect($payload['products'])->map(function (array $row): Product {
            /** @var Product $product */
            $product = BomsCache::hydrateModel(Product::class, $row['attributes']);
            $product->setRelation('group', BomsCache::hydrateModel(ProductGroup::class, $row['group']));

            return $product;
        })->all());

        $recentHistory = collect($payload['recentHistory'])->map(function (array $row): object {
            $row['created_at'] = Carbon::parse($row['created_at']);

            return (object) $row;
        });

        $lowStockMaterialsCount = $payload['lowStockMaterialsCount'];
        $lowStockSkuCount = $payload['lowStockSkuCount'];
        $todayInCount = $payload['todayInCount'];
        $todayOutCount = $payload['todayOutCount'];

        return view('admin.inventory.index', compact(
            'rawMaterials',
            'lowStockMaterialsCount',
            'products',
            'lowStockSkuCount',
            'recentHistory',
            'todayInCount',
            'todayOutCount'
        ));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildCombinedHistory(int $limit = 50): array
    {
        $productMovements = DB::table('product_stock_movements as pm')
            ->leftJoin('products as p', 'p.id', '=', 'pm.product_id')
            ->leftJoin('product_groups as g', 'g.id', '=', 'p.group_id')
            ->orderByDesc('pm.created_at')
            ->limit($limit)
            ->select([
                'pm.created_at',
                'pm.movement_type',
                'pm.qty_before',
                'pm.qty_after',
                'pm.order_item_id',
                'pm.production_log_id',
                'p.sku as product_sku',
                'p.variant_name as product_variant',
                'g.name as group_name',
            ])
            ->get()
            ->map(function (object $m): array {
                $createdAt = Carbon::parse($m->created_at);
                $delta = (int) $m->qty_after - (int) $m->qty_before;

                return [
                    'created_at' => $createdAt->toIso8601String(),
                    'created_ts' => $createdAt->timestamp,
                    'item_name' => $m->product_sku ?? '—',
                    'item_sub' => $m->group_name ?? ($m->product_variant ?? '—'),
                    'activity' => match (true) {
                        $m->movement_type === 'IN' && $m->production_log_id !== null => 'Produksi selesai',
                        $m->movement_type === 'OUT' && $m->order_item_id !== null => 'Pesanan siap dikemas',
                        default => ucfirst(strtolower((string) $m->movement_type)),
                    },
                    'delta' => $delta,
                    'unit' => 'pcs',
                    'source' => $m->order_item_id !== null ? 'Order' : ($m->production_log_id !== null ? 'Produksi' : 'Adjustment'),
                    'direction' => $delta >= 0 ? 'in' : 'out',
                    'period' => $createdAt->isToday() ? 'today' : 'other',
                ];
            });

        $materialMovements = DB::table('raw_material_movements as rmm')
            ->leftJoin('raw_materials as rm', 'rm.id', '=', 'rmm.raw_material_id')
            ->orderByDesc('rmm.created_at')
            ->limit($limit)
            ->select([
                'rmm.created_at',
                'rmm.movement_type',
                'rmm.qty_before',
                'rmm.qty_after',
                'rmm.purchase_order_item_id',
                'rmm.production_log_material_id',
                'rm.name as material_name',
                'rm.unit as material_unit',
            ])
            ->get()
            ->map(function (object $m): array {
                $createdAt = Carbon::parse($m->created_at);
                $delta = (float) $m->qty_after - (float) $m->qty_before;

                return [
                    'created_at' => $createdAt->toIso8601String(),
                    'created_ts' => $createdAt->timestamp,
                    'item_name' => $m->material_name ?? '—',
                    'item_sub' => 'Bahan Baku',
                    'activity' => match (true) {
                        $m->movement_type === 'IN' && $m->purchase_order_item_id !== null => 'Penerimaan bahan',
                        $m->movement_type === 'OUT' && $m->production_log_material_id !== null => 'Pemakaian produksi',
                        default => ucfirst(strtolower((string) $m->movement_type)),
                    },
                    'delta' => $delta,
                    'unit' => $m->material_unit ?? '',
                    'source' => $m->purchase_order_item_id !== null ? 'Procurement' : ($m->production_log_material_id !== null ? 'Produksi' : 'Adjustment'),
                    'direction' => $delta >= 0 ? 'in' : 'out',
                    'period' => $createdAt->isToday() ? 'today' : 'other',
                ];
            });

        return $productMovements
            ->concat($materialMovements)
            ->sortByDesc('created_ts')
            ->take($limit)
            ->values()
            ->all();
    }

    public function productHistory(Product $product)
    {
        $movements = ProductStockMovement::where('product_id', $product->id)
            ->with(['creator', 'orderItem.order'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $totalIn = $movements->sum(fn ($m) => max($m->delta, 0));
        $totalOut = $movements->sum(fn ($m) => max(-$m->delta, 0));

        return view('admin.inventory.history', compact(
            'product',
            'movements',
            'totalIn',
            'totalOut'
        ));
    }

    public function materialHistory(RawMaterial $material)
    {
        $movements = RawMaterialMovement::where('raw_material_id', $material->id)
            ->with('creator')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        $totalIn = $movements->sum(fn ($m) => max($m->delta, 0));
        $totalOut = $movements->sum(fn ($m) => max(-$m->delta, 0));

        return view('admin.inventory.material-history', compact(
            'material',
            'movements',
            'totalIn',
            'totalOut'
        ));
    }
}
