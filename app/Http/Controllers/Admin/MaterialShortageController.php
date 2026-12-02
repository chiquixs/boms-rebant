<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MaterialShortage;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\RawMaterial;
use App\Models\Supplier;
use App\Models\SupplierMaterial;
use App\Support\BomsCache;

class MaterialShortageController extends Controller
{
    public function page()
    {
        return view('admin.procurement.shortage', [
            'initialData' => [
                'rows' => $this->shortageRows(),
                'materials' => $this->materialRows(),
                'supplierMaterials' => $this->supplierMaterialRows(),
            ],
        ]);
    }

    public function data()
    {
        return response()->json($this->shortageRows());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function shortageRows(): array
    {
        return BomsCache::remember(
            [BomsCache::DOMAIN_PRODUCTION, BomsCache::DOMAIN_MATERIALS, BomsCache::DOMAIN_PROCUREMENT, BomsCache::DOMAIN_CATALOG],
            'admin_shortages',
            function (): array {
                $shortages = MaterialShortage::with(['productionRequest', 'rawMaterial'])
                    ->orderByRaw("status = 'OPEN' DESC")
                    ->orderByDesc('reported_at')
                    ->get();

                $poByShortage = $this->activePoByShortageIds($shortages->pluck('id')->all());

                return $shortages->map(function ($s) use ($poByShortage) {
                    $existingPo = isset($poByShortage[$s->id]) ? $poByShortage[$s->id]->all() : [];

                    return $this->format($s, $existingPo);
                })->all();
            }
        );
    }

    public function show(MaterialShortage $materialShortage)
    {
        $materialShortage->load(['productionRequest', 'rawMaterial']);
        $poByShortage = $this->activePoByShortageIds([$materialShortage->id]);
        $existingPo = isset($poByShortage[$materialShortage->id]) ? $poByShortage[$materialShortage->id]->all() : [];

        return response()->json($this->format($materialShortage, $existingPo));
    }

    public function materials()
    {
        return response()->json($this->materialRows());
    }

    private function materialRows(): array
    {
        return BomsCache::remember(
            BomsCache::DOMAIN_MATERIALS,
            'shortage_materials',
            fn () => RawMaterial::where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'unit'])
                ->map(fn (RawMaterial $m): array => [
                    'id' => $m->id,
                    'code' => $m->code,
                    'name' => $m->name,
                    'unit' => $m->unit,
                ])
                ->all()
        );
    }

    public function suppliers()
    {
        return response()->json(
            BomsCache::remember(
                BomsCache::DOMAIN_MATERIALS,
                'shortage_suppliers',
                fn () => Supplier::where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->map(fn (Supplier $s): array => [
                        'id' => $s->id,
                        'name' => $s->name,
                    ])
                    ->all()
            )
        );
    }

    /**
     * @param  list<int>  $shortageIds
     */
    private function activePoByShortageIds(array $shortageIds)
    {
        if ($shortageIds === []) {
            return collect();
        }

        return PurchaseOrderItem::with('purchaseOrder')
            ->whereIn('material_shortage_id', $shortageIds)
            ->whereHas(
                'purchaseOrder',
                fn ($q) => $q->whereIn('status', [
                    PurchaseOrder::STATUS_ORDERED,
                    PurchaseOrder::STATUS_PARTIALLY_RECEIVED,
                ])
            )
            ->get()
            ->groupBy('material_shortage_id')
            ->map(fn ($items) => $items->map(fn ($item) => [
                'po_no' => $item->purchaseOrder->po_no,
                'status' => $item->purchaseOrder->status,
            ])->unique('po_no')->values());
    }

    private function format(MaterialShortage $s, $existingPo): array
    {

        return [
            'id' => $s->id,
            'production_request_id' => $s->production_request_id,
            'raw_material_id' => $s->raw_material_id,
            'qty_needed' => (float) $s->qty_needed,
            'qty_available' => (float) $s->qty_available,
            'status' => $s->status,
            'reported_at' => $s->reported_at?->toIso8601String(),
            'resolved_at' => $s->resolved_at?->toIso8601String(),
            'existing_po' => $existingPo,
            'production_request' => $s->productionRequest ? [
                'id' => $s->productionRequest->id,
                'request_no' => $s->productionRequest->request_no,
            ] : null,
            'raw_material' => $s->rawMaterial ? [
                'id' => $s->rawMaterial->id,
                'code' => $s->rawMaterial->code,
                'name' => $s->rawMaterial->name,
                'unit' => $s->rawMaterial->unit,
                'current_stock' => (float) $s->rawMaterial->current_stock,
                'safety_stock' => (float) $s->rawMaterial->safety_stock,
                'reorder_point' => (float) $s->rawMaterial->reorder_point,
                'is_active' => $s->rawMaterial->is_active,
            ] : null,
        ];
    }

    public function supplierMaterials()
    {
        return response()->json($this->supplierMaterialRows());
    }

    private function supplierMaterialRows(): array
    {
        return BomsCache::remember(
            BomsCache::DOMAIN_MATERIALS,
            'shortage_supplier_materials',
            fn () => SupplierMaterial::with('supplier')
                ->whereHas('supplier', fn ($q) => $q->where('is_active', true))
                ->get()
                ->map(fn ($sm) => [
                    'raw_material_id' => $sm->raw_material_id,
                    'supplier_id' => $sm->supplier_id,
                    'supplier_name' => $sm->supplier->name,
                ])
                ->all()
        );
    }
}
