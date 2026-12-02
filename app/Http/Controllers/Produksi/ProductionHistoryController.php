<?php

namespace App\Http\Controllers\Produksi;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductGroup;
use App\Models\ProductionLog;
use App\Models\ProductionLogMaterial;
use App\Support\BomsCache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ProductionHistoryController extends Controller
{
    public function page()
    {
        return view('produksi.history.index', [
            'initialLogs' => $this->historyRows(),
        ]);
    }

    /**
     * Gabungan dua jenis baris:
     * - IN_PROCESS : satu baris per production request yang sedang dikerjakan
     * - LOG        : satu baris per sesi produksi (production_logs)
     */
    public function data()
    {
        return response()->json($this->historyRows());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function historyRows(): array
    {
        return BomsCache::remember(
            [BomsCache::DOMAIN_PRODUCTION, BomsCache::DOMAIN_CATALOG, BomsCache::DOMAIN_USERS],
            'produksi_history',
            function (): array {
                $inProcess = DB::table('production_requests as pr')
                    ->leftJoin('products as p', 'p.id', '=', 'pr.product_id')
                    ->leftJoin('product_groups as g', 'g.id', '=', 'p.group_id')
                    ->where('pr.status', 'IN_PROCESS')
                    ->orderByDesc('pr.started_at')
                    ->orderByDesc('pr.id')
                    ->select([
                        'pr.id',
                        'pr.request_no',
                        'pr.qty_requested',
                        'pr.qty_produced',
                        'pr.status',
                        'pr.started_at',
                        'pr.created_at',
                        'pr.product_id',
                        'p.sku as product_sku',
                        'p.variant_name as product_variant_name',
                        'p.image_path as product_image_path',
                        'g.id as group_id',
                        'g.name as group_name',
                        'g.image_path as group_image_path',
                    ])
                    ->get()
                    ->map(fn (object $req): array => [
                        'id' => 'pr-'.$req->id,
                        'entry_type' => 'IN_PROCESS',
                        'request_status' => $req->status,
                        'production_request_id' => (int) $req->id,
                        'recorded_by' => null,
                        'production_date' => Carbon::parse($req->started_at ?? $req->created_at)->format('Y-m-d'),
                        'qty_produced' => (int) $req->qty_produced,
                        'notes' => null,
                        'recorder' => null,
                        'production_request' => $this->formatJoinedRequest($req),
                    ]);

                $logs = DB::table('production_logs as pl')
                    ->leftJoin('production_requests as pr', 'pr.id', '=', 'pl.production_request_id')
                    ->leftJoin('products as p', 'p.id', '=', 'pr.product_id')
                    ->leftJoin('product_groups as g', 'g.id', '=', 'p.group_id')
                    ->leftJoin('users as u', 'u.id', '=', 'pl.recorded_by')
                    ->orderByDesc('pl.production_date')
                    ->orderByDesc('pl.id')
                    ->select([
                        'pl.id',
                        'pl.production_request_id',
                        'pl.recorded_by',
                        'pl.production_date',
                        'pl.qty_produced',
                        'pl.notes',
                        'u.name as recorder_name',
                        'pr.id as pr_id',
                        'pr.request_no',
                        'pr.qty_requested',
                        'pr.qty_produced as pr_qty_produced',
                        'pr.status',
                        'pr.product_id',
                        'p.sku as product_sku',
                        'p.variant_name as product_variant_name',
                        'p.image_path as product_image_path',
                        'g.id as group_id',
                        'g.name as group_name',
                        'g.image_path as group_image_path',
                    ])
                    ->get()
                    ->map(function (object $log): array {
                        return [
                            'id' => (int) $log->id,
                            'entry_type' => 'LOG',
                            'request_status' => $log->status,
                            'production_request_id' => (int) $log->production_request_id,
                            'recorded_by' => (int) $log->recorded_by,
                            'production_date' => Carbon::parse($log->production_date)->format('Y-m-d'),
                            'qty_produced' => (int) $log->qty_produced,
                            'notes' => $log->notes,
                            'recorder' => $log->recorded_by
                                ? ['id' => (int) $log->recorded_by, 'name' => $log->recorder_name]
                                : null,
                            'production_request' => $log->pr_id !== null
                                ? $this->formatJoinedRequest($log, usePrefixPrQty: true)
                                : null,
                        ];
                    });

                return $inProcess->concat($logs)->values()->all();
            }
        );
    }

    public function materials(ProductionLog $log)
    {
        $items = ProductionLogMaterial::with('rawMaterial')
            ->where('production_log_id', $log->id)
            ->get()
            ->map(fn ($m) => [
                'raw_material' => $m->rawMaterial ? [
                    'id' => $m->rawMaterial->id,
                    'code' => $m->rawMaterial->code,
                    'name' => $m->rawMaterial->name,
                    'unit' => $m->rawMaterial->unit,
                ] : null,
                'qty_used' => (float) $m->qty_used,
                'usage_date' => $m->usage_date
                    ? Carbon::parse($m->usage_date)->format('Y-m-d')
                    : $log->production_date->format('Y-m-d'),
            ]);

        return response()->json($items);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatJoinedRequest(object $row, bool $usePrefixPrQty = false): array
    {
        $requestId = (int) ($usePrefixPrQty ? $row->pr_id : $row->id);
        $requestProduced = (int) ($usePrefixPrQty ? $row->pr_qty_produced : $row->qty_produced);

        $productImage = $row->product_image_path
            ? (new Product(['image_path' => $row->product_image_path]))->image_url
            : null;

        $groupImage = $row->group_image_path
            ? (new ProductGroup(['image_path' => $row->group_image_path]))->image_url
            : null;

        return [
            'id' => $requestId,
            'request_no' => $row->request_no,
            'qty_requested' => (int) $row->qty_requested,
            'qty_produced' => $requestProduced,
            'status' => $row->status,
            'product' => $row->product_id !== null ? [
                'id' => (int) $row->product_id,
                'sku' => $row->product_sku,
                'variant_name' => $row->product_variant_name,
                'image_path' => $productImage,
                'group' => [
                    'id' => $row->group_id !== null ? (int) $row->group_id : null,
                    'name' => $row->group_name ?? '-',
                    'image_path' => $groupImage,
                ],
            ] : null,
        ];
    }
}
