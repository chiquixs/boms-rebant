<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use App\Support\BomsCache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DashboardController extends Controller
{
    private const ORDER_STATUS = [
        'NEW' => ['label' => 'New',                'class' => 'new'],
        'WAITING_PRODUCTION' => ['label' => 'Waiting Production', 'class' => 'waiting'],
        'READY_TO_PACK' => ['label' => 'Ready to Pack',      'class' => 'ready'],
        'COMPLETED' => ['label' => 'Completed',          'class' => 'completed'],
    ];

    public function index()
    {
        $hostKey = md5(request()->getSchemeAndHttpHost().'|'.now()->toDateString());

        $data = BomsCache::remember(
            [
                BomsCache::DOMAIN_ORDERS,
                BomsCache::DOMAIN_CATALOG,
                BomsCache::DOMAIN_MATERIALS,
                BomsCache::DOMAIN_PROCUREMENT,
                BomsCache::DOMAIN_LOGS,
                BomsCache::DOMAIN_USERS,
            ],
            "admin_dashboard:{$hostKey}",
            function (): array {
                $orderCounts = DB::table('orders')
                    ->whereIn('status', ['NEW', 'WAITING_PRODUCTION'])
                    ->selectRaw('status, count(*) as total')
                    ->groupBy('status')
                    ->pluck('total', 'status');

                $lowVariants = DB::table('products as p')
                    ->join('product_groups as g', 'g.id', '=', 'p.group_id')
                    ->where('p.is_active', true)
                    ->whereNotNull('p.min_stock')
                    ->whereColumn('p.current_stock', '<', 'p.min_stock')
                    ->where('g.production_method', 'MTS')
                    ->where('g.is_active', true)
                    ->orderByRaw('(p.current_stock * 1.0) / p.min_stock')
                    ->orderBy('p.sku')
                    ->select([
                        'p.sku',
                        'p.variant_name',
                        'p.current_stock',
                        'p.min_stock',
                        'g.name as group_name',
                    ])
                    ->get();

                $lowMaterials = DB::table('raw_materials')
                    ->where('is_active', true)
                    ->whereColumn('current_stock', '<', 'safety_stock')
                    ->orderByRaw('(current_stock * 1.0) / safety_stock')
                    ->select([
                        'name',
                        'material_type',
                        'unit',
                        'current_stock',
                        'safety_stock',
                        'target_stock',
                    ])
                    ->get();

                // ---------- Kartu ringkasan ----------
                $summary = [
                    'new_orders' => (int) ($orderCounts['NEW'] ?? 0),
                    'waiting_production' => (int) ($orderCounts['WAITING_PRODUCTION'] ?? 0),
                    'low_variants' => $lowVariants->count(),
                    'restock' => $lowMaterials->count(),
                ];

                // ---------- Pesanan terbaru (yang belum selesai, 1 query JOIN) ----------
                $recentOrders = DB::table('orders as o')
                    ->leftJoin('platforms as pl', 'pl.id', '=', 'o.platform_id')
                    ->where('o.status', '!=', 'COMPLETED')
                    ->orderByDesc('o.order_date')
                    ->orderByDesc('o.id')
                    ->limit(5)
                    ->select([
                        'o.id',
                        'o.platform_order_no',
                        'o.total_amount',
                        'o.status',
                        'pl.name as platform_name',
                    ])
                    ->get()
                    ->map(function (object $order): array {
                        $meta = self::ORDER_STATUS[$order->status] ?? ['label' => $order->status, 'class' => 'new'];
                        $platform = $order->platform_name ?? '-';
                        $slug = Str::slug($platform);

                        return [
                            'url' => route('admin.orders.show', $order->id),
                            'order_no' => $order->platform_order_no,
                            'platform' => $platform,
                            'platform_class' => str_contains($slug, 'tiktok') ? 'tiktok'
                                : (str_contains($slug, 'shopee') ? 'shopee' : 'other'),
                            'total' => $this->rupiah($order->total_amount),
                            'status_label' => $meta['label'],
                            'status_class' => $meta['class'],
                        ];
                    });

                // ---------- Peringatan stok: varian MTS + bahan mentah ----------
                $variantAlerts = $lowVariants->take(5)
                    ->map(fn (object $p): array => [
                        'kind' => 'product',
                        'name' => ($p->group_name ?? '-').($p->variant_name ? ' ('.$p->variant_name.')' : ''),
                        'sub' => $p->sku.' · Produk Jadi',
                        'current' => $this->num($p->current_stock).' pcs',
                        'threshold' => 'Min. '.$this->num($p->min_stock).' pcs',
                        'ratio' => $p->min_stock > 0 ? $p->current_stock / $p->min_stock : 0,
                    ]);

                $materialAlerts = $lowMaterials->take(5)
                    ->map(fn (object $m): array => [
                        'kind' => 'material',
                        'name' => $m->name,
                        'sub' => 'Bahan Mentah · '.($m->material_type === 'SHEET' ? 'SHEET' : 'NON-SHEET'),
                        'current' => $this->num($m->current_stock).' '.$m->unit,
                        'threshold' => 'Safety '.$this->num($m->safety_stock).' '.$m->unit,
                        'ratio' => (float) $m->safety_stock > 0 ? (float) $m->current_stock / (float) $m->safety_stock : 0,
                    ]);

                $stockAlerts = $variantAlerts->concat($materialAlerts)
                    ->sortBy('ratio')
                    ->take(5)
                    ->values();

                // ---------- Procurement: rekomendasi restock + PO terbaru ----------
                $restockItems = $lowMaterials->take(2)
                    ->map(fn (object $m): array => [
                        'name' => $m->name,
                        'detail' => 'Stok '.$this->num($m->current_stock).' '.$m->unit
                            .' · Safety '.$this->num($m->safety_stock).' '.$m->unit
                            .' · Target '.$this->num($m->target_stock).' '.$m->unit,
                        'recommend' => '+'.$this->num(max($m->target_stock - $m->current_stock, 0)).' '.$m->unit,
                    ]);

                $poItemTotals = DB::table('purchase_order_items')
                    ->selectRaw('purchase_order_id, COALESCE(SUM(qty_ordered * unit_price), 0) as total_amount')
                    ->groupBy('purchase_order_id');

                $recentPos = DB::table('purchase_orders as po')
                    ->leftJoin('suppliers as s', 's.id', '=', 'po.supplier_id')
                    ->leftJoinSub($poItemTotals, 'poi', 'poi.purchase_order_id', '=', 'po.id')
                    ->orderByDesc('po.created_at')
                    ->orderByDesc('po.id')
                    ->limit(3)
                    ->select([
                        'po.po_no',
                        'po.status',
                        's.name as supplier_name',
                        DB::raw('COALESCE(poi.total_amount, 0) as total_amount'),
                    ])
                    ->get()
                    ->map(fn (object $po): array => [
                        'url' => route('admin.procurement.show', $po->po_no),
                        'po_no' => $po->po_no,
                        'detail' => ($po->supplier_name ?? '-').' · '.$this->rupiah($po->total_amount),
                        'status_label' => match ($po->status) {
                            PurchaseOrder::STATUS_RECEIVED => 'Received',
                            PurchaseOrder::STATUS_PARTIALLY_RECEIVED => 'Sebagian Diterima',
                            default => 'Ordered',
                        },
                        'status_class' => match ($po->status) {
                            PurchaseOrder::STATUS_RECEIVED => 'received',
                            PurchaseOrder::STATUS_PARTIALLY_RECEIVED => 'partial',
                            default => 'ordered',
                        },
                    ]);

                // ---------- Aktivitas terbaru (1 query JOIN) ----------
                $activities = DB::table('activity_logs as al')
                    ->leftJoin('users as u', 'u.id', '=', 'al.user_id')
                    ->orderByDesc('al.created_at')
                    ->orderByDesc('al.id')
                    ->limit(5)
                    ->select([
                        'al.entity_type',
                        'al.action',
                        'al.description',
                        'al.created_at',
                        'u.name as user_name',
                    ])
                    ->get()
                    ->map(function (object $log): array {
                        $createdAt = Carbon::parse($log->created_at);

                        return [
                            'kind' => $this->activityKind((string) $log->entity_type),
                            'title' => Str::headline(strtolower((string) $log->action)),
                            'text' => $log->description
                                ?: (($log->user_name ?? 'Sistem').' · '.$log->entity_type),
                            'time' => $createdAt->isToday()
                                ? $createdAt->format('H:i')
                                : $createdAt->translatedFormat('d M, H:i'),
                        ];
                    })
                    ->all();

                return [
                    'summary' => $summary,
                    'recentOrders' => $recentOrders->all(),
                    'stockAlerts' => $stockAlerts->all(),
                    'restockItems' => $restockItems->all(),
                    'recentPos' => $recentPos->all(),
                    'activities' => $activities,
                ];
            }
        );

        $data['recentOrders'] = collect($data['recentOrders']);
        $data['stockAlerts'] = collect($data['stockAlerts']);
        $data['restockItems'] = collect($data['restockItems']);
        $data['recentPos'] = collect($data['recentPos']);
        $data['activities'] = collect($data['activities']);

        return view('admin.dashboard.index', $data);
    }

    private function activityKind(string $entity): string
    {
        $e = strtolower($entity);

        return match (true) {
            Str::contains($e, ['purchase', 'procurement', 'supplier']) => 'procurement',
            Str::contains($e, ['production']) => 'production',
            Str::contains($e, ['product']) => 'product',
            Str::contains($e, ['material', 'inventory', 'stock']) => 'inventory',
            default => 'default',
        };
    }

    private function num($value): string
    {
        return rtrim(rtrim(number_format((float) $value, 3, ',', '.'), '0'), ',');
    }

    private function rupiah($value): string
    {
        return 'Rp'.number_format((float) $value, 0, ',', '.');
    }
}
