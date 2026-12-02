<?php

namespace App\Http\Controllers\Produksi;

use App\Http\Controllers\Controller;
use App\Support\BomsCache;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ProductionDashboardController extends Controller
{
    private const LIST_LIMIT = 5;

    public function page()
    {
        return view('produksi.dashboard.index', [
            'initialData' => $this->buildPayload('month'),
        ]);
    }

    public function data(Request $request)
    {
        $period = in_array($request->query('period'), ['month', '7d', '30d'], true)
            ? $request->query('period')
            : 'month';

        return response()->json($this->buildPayload($period));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPayload(string $period): array
    {
        return BomsCache::remember(
            [BomsCache::DOMAIN_PRODUCTION, BomsCache::DOMAIN_CATALOG, BomsCache::DOMAIN_USERS],
            "produksi_dashboard:{$period}:".now()->toDateString(),
            function () use ($period): array {
                [$start, $periodLabel] = match ($period) {
                    '7d' => [now()->subDays(6)->startOfDay(), '7 hari terakhir'],
                    '30d' => [now()->subDays(29)->startOfDay(), '30 hari terakhir'],
                    default => [now()->startOfMonth(), 'Bulan ini'],
                };

                $limit = self::LIST_LIMIT;

                // ---------- Ringkasan (1 query agregat) ----------
                $summaryAgg = DB::selectOne('
                    SELECT
                        COALESCE((SELECT COUNT(*) FROM production_requests WHERE status IN (?, ?)), 0) AS active_queue,
                        COALESCE((SELECT COUNT(*) FROM production_requests WHERE status = ?), 0) AS in_process,
                        COALESCE((SELECT SUM(qty_produced) FROM production_logs WHERE production_date >= ?), 0) AS produced
                ', ['WAITING', 'IN_PROCESS', 'IN_PROCESS', $start->toDateString()]);

                $activeQueue = (int) ($summaryAgg->active_queue ?? 0);
                $inProcess = (int) ($summaryAgg->in_process ?? 0);
                $produced = (int) ($summaryAgg->produced ?? 0);

                // ---------- Varian stok rendah (hanya MTS, per varian; 1 query JOIN) ----------
                $allLowVariants = DB::table('products as p')
                    ->join('product_groups as g', 'g.id', '=', 'p.group_id')
                    ->where('p.is_active', true)
                    ->whereNotNull('p.min_stock')
                    ->whereColumn('p.current_stock', '<', 'p.min_stock')
                    ->where('g.production_method', 'MTS')
                    ->where('g.is_active', true)
                    ->orderByRaw('(p.current_stock * 1.0) / p.min_stock')
                    ->orderBy('p.sku')
                    ->select([
                        'g.name as product_name',
                        'p.variant_name',
                        'p.sku',
                        'p.current_stock',
                        'p.min_stock',
                        'p.target_stock',
                    ])
                    ->get();

                $lowStockCount = $allLowVariants->count();

                $lowVariants = $allLowVariants
                    ->take($limit)
                    ->map(fn (object $p): array => [
                        'product_name' => $p->product_name ?? '-',
                        'variant_name' => $p->variant_name,
                        'sku' => $p->sku,
                        'current_stock' => (int) $p->current_stock,
                        'min_stock' => (int) $p->min_stock,
                        'target_stock' => $p->target_stock !== null ? (int) $p->target_stock : null,
                    ])
                    ->values()
                    ->all();

                // ---------- Antrian prioritas (1 query JOIN) ----------
                $priority = DB::table('production_requests as pr')
                    ->leftJoin('products as p', 'p.id', '=', 'pr.product_id')
                    ->leftJoin('product_groups as g', 'g.id', '=', 'p.group_id')
                    ->whereIn('pr.status', ['WAITING', 'IN_PROCESS'])
                    ->orderByRaw("CASE pr.status WHEN 'IN_PROCESS' THEN 0 ELSE 1 END")
                    ->orderByRaw("CASE pr.source WHEN 'ORDER' THEN 0 ELSE 1 END")
                    ->orderBy('pr.created_at')
                    ->orderBy('pr.id')
                    ->limit($limit)
                    ->select([
                        'g.name as product_name',
                        'p.variant_name',
                        'p.sku',
                        'pr.request_no',
                        'pr.source',
                        'pr.status',
                        'pr.qty_requested',
                        'pr.qty_produced',
                    ])
                    ->get()
                    ->map(fn (object $req): array => [
                        'product_name' => $req->product_name ?? '-',
                        'variant_name' => $req->variant_name,
                        'sku' => $req->sku,
                        'request_no' => $req->request_no,
                        'source' => $req->source,
                        'status' => $req->status,
                        'qty_requested' => (int) $req->qty_requested,
                        'qty_produced' => (int) $req->qty_produced,
                        'remaining' => max((int) $req->qty_requested - (int) $req->qty_produced, 0),
                    ])
                    ->values()
                    ->all();

                // ---------- Produksi terbaru (1 query JOIN) ----------
                $recentLogs = DB::table('production_logs as pl')
                    ->leftJoin('production_requests as pr', 'pr.id', '=', 'pl.production_request_id')
                    ->leftJoin('products as p', 'p.id', '=', 'pr.product_id')
                    ->leftJoin('product_groups as g', 'g.id', '=', 'p.group_id')
                    ->leftJoin('users as u', 'u.id', '=', 'pl.recorded_by')
                    ->orderByDesc('pl.created_at')
                    ->orderByDesc('pl.id')
                    ->limit($limit)
                    ->select([
                        'pl.id',
                        'pl.qty_produced',
                        'pl.created_at',
                        'pl.production_date',
                        'pr.request_no',
                        'g.name as product_name',
                        'p.variant_name',
                        'p.sku',
                        'u.name as recorded_by',
                    ])
                    ->get();

                $recent = $recentLogs
                    ->map(fn (object $log): array => [
                        'product_name' => $log->product_name ?? '-',
                        'variant_name' => $log->variant_name,
                        'sku' => $log->sku,
                        'id' => (int) $log->id,
                        'request_no' => $log->request_no,
                        'qty_produced' => (int) $log->qty_produced,
                        'produced_at' => $this->iso($log->created_at),
                        'production_date' => $log->production_date ? Carbon::parse($log->production_date)->format('Y-m-d') : null,
                        'recorded_by' => $log->recorded_by,
                    ])
                    ->values()
                    ->all();

                // ---------- Aktivitas produksi (1 query JOIN) ----------
                $activityReqs = DB::table('production_requests as pr')
                    ->leftJoin('products as p', 'p.id', '=', 'pr.product_id')
                    ->leftJoin('product_groups as g', 'g.id', '=', 'p.group_id')
                    ->leftJoin('users as u', 'u.id', '=', 'pr.requested_by')
                    ->where(function ($w) use ($limit): void {
                        $w->whereIn('pr.id', fn ($q) => $q->select('id')->from('production_requests')->orderByDesc('created_at')->orderByDesc('id')->limit($limit))
                            ->orWhereIn('pr.id', fn ($q) => $q->select('id')->from('production_requests')->whereNotNull('started_at')->orderByDesc('started_at')->limit($limit))
                            ->orWhereIn('pr.id', fn ($q) => $q->select('id')->from('production_requests')->whereNotNull('completed_at')->orderByDesc('completed_at')->limit($limit));
                    })
                    ->select([
                        'pr.id',
                        'pr.request_no',
                        'pr.created_at',
                        'pr.started_at',
                        'pr.completed_at',
                        'g.name as product_name',
                        'p.variant_name',
                        'p.sku',
                        'u.name as requester_name',
                    ])
                    ->get();

                $createdReqs = $activityReqs
                    ->sortByDesc(fn (object $r): array => [$r->created_at ? Carbon::parse($r->created_at)->timestamp : 0, (int) $r->id])
                    ->take($limit);

                $startedReqs = $activityReqs
                    ->whereNotNull('started_at')
                    ->sortByDesc(fn (object $r): int => Carbon::parse($r->started_at)->timestamp)
                    ->take($limit);

                $completedReqs = $activityReqs
                    ->whereNotNull('completed_at')
                    ->sortByDesc(fn (object $r): int => Carbon::parse($r->completed_at)->timestamp)
                    ->take($limit);

                $events = collect();

                foreach ($createdReqs as $req) {
                    $events->push($this->activityRow('created', $req, $req->created_at, $req->requester_name, null));
                }

                foreach ($startedReqs as $req) {
                    $events->push($this->activityRow('started', $req, $req->started_at, null, null));
                }

                foreach ($completedReqs as $req) {
                    $events->push($this->activityRow('completed', $req, $req->completed_at, null, null));
                }

                foreach ($recentLogs as $log) {
                    if ($log->request_no) {
                        $events->push($this->activityRow(
                            'logged',
                            $log,
                            $log->created_at,
                            $log->recorded_by,
                            (int) $log->qty_produced
                        ));
                    }
                }

                $activities = $events
                    ->filter(fn (array $e): bool => $e['ts'] !== null)
                    ->sortByDesc('ts')
                    ->take($limit)
                    ->map(fn (array $e): array => Arr::except($e, 'ts'))
                    ->values()
                    ->all();

                return [
                    'summary' => [
                        'active_queue' => $activeQueue,
                        'in_process' => $inProcess,
                        'produced' => $produced,
                        'period' => $period,
                        'period_label' => $periodLabel,
                        'low_stock_variants' => $lowStockCount,
                    ],
                    'priority_requests' => $priority,
                    'low_stock_variants' => $lowVariants,
                    'recent_productions' => $recent,
                    'recent_activities' => $activities,
                ];
            }
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function activityRow(string $type, object $row, mixed $at, ?string $by, ?int $qty): array
    {
        $time = $at ? Carbon::parse($at) : null;

        return [
            'product_name' => $row->product_name ?? '-',
            'variant_name' => $row->variant_name,
            'sku' => $row->sku,
            'type' => $type,
            'request_no' => $row->request_no,
            'qty' => $qty,
            'at' => $time?->toIso8601String(),
            'by' => $by,
            'ts' => $time?->timestamp,
        ];
    }

    private function iso(mixed $value): ?string
    {
        return $value ? Carbon::parse($value)->toIso8601String() : null;
    }
}
