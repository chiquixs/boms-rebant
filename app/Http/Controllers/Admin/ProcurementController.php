<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\MaterialShortage;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\RawMaterial;
use App\Models\RawMaterialMovement;
use App\Models\Supplier;
use App\Models\SupplierMaterial;
use App\Services\PurchaseOrderNotifier;
use App\Support\BomsCache;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProcurementController extends Controller
{
    public function index()
    {
        $payload = BomsCache::remember(
            [BomsCache::DOMAIN_MATERIALS, BomsCache::DOMAIN_PROCUREMENT],
            'admin_procurement:'.now()->format('Y-m'),
            function (): array {
                $purchaseOrders = PurchaseOrder::with(['supplier', 'items'])
                    ->orderByDesc('created_at')
                    ->get();

                $activePosByMaterial = [];

                foreach ($purchaseOrders as $po) {
                    if (! in_array($po->status, [
                        PurchaseOrder::STATUS_ORDERED,
                        PurchaseOrder::STATUS_PARTIALLY_RECEIVED,
                    ], true)) {
                        continue;
                    }

                    foreach ($po->items as $item) {
                        $qtyRemaining = max((float) $item->qty_ordered - (float) $item->qty_received, 0);
                        if ($qtyRemaining <= 0) {
                            continue;
                        }

                        $materialId = (int) $item->raw_material_id;
                        if (! isset($activePosByMaterial[$materialId])) {
                            $activePosByMaterial[$materialId] = [
                                'on_order_qty' => 0.0,
                                'pos' => [],
                            ];
                        }

                        $activePosByMaterial[$materialId]['on_order_qty'] += $qtyRemaining;

                        if (! isset($activePosByMaterial[$materialId]['pos'][$po->id])) {
                            $activePosByMaterial[$materialId]['pos'][$po->id] = [
                                'po_no' => $po->po_no,
                                'status' => $po->status,
                                'status_label' => $po->status_label,
                                'status_class' => $po->status_class,
                                'supplier_name' => $po->supplier?->name,
                                'qty_remaining' => 0.0,
                            ];
                        }

                        $activePosByMaterial[$materialId]['pos'][$po->id]['qty_remaining'] += $qtyRemaining;
                    }
                }

                $restockMaterials = RawMaterial::where('is_active', true)
                    ->whereColumn('current_stock', '<', 'safety_stock')
                    ->orderBy('name')
                    ->get()
                    ->map(function (RawMaterial $m) use ($activePosByMaterial): array {
                        $baseRecommendation = max((float) $m->target_stock - (float) $m->current_stock, 0);
                        $activeData = $activePosByMaterial[$m->id] ?? ['on_order_qty' => 0.0, 'pos' => []];
                        $onOrderQty = round((float) $activeData['on_order_qty'], 3);
                        $remainingRecommendation = round(max($baseRecommendation - $onOrderQty, 0), 3);

                        return [
                            'attributes' => $m->getAttributes(),
                            'base_recommendation' => round($baseRecommendation, 3),
                            'on_order_qty' => $onOrderQty,
                            'recommendation' => $remainingRecommendation,
                            'active_pos' => array_values($activeData['pos']),
                        ];
                    })
                    ->all();

                $activePoCount = $purchaseOrders->whereIn('status', [
                    PurchaseOrder::STATUS_ORDERED,
                    PurchaseOrder::STATUS_PARTIALLY_RECEIVED,
                ])->count();

                $waitingGoodsCount = $purchaseOrders->where('status', PurchaseOrder::STATUS_ORDERED)->count();

                $now = now();
                $receivedThisMonth = $purchaseOrders
                    ->filter(fn (PurchaseOrder $po): bool => $po->status === PurchaseOrder::STATUS_RECEIVED
                        && $po->updated_at !== null
                        && $po->updated_at->month === $now->month
                        && $po->updated_at->year === $now->year)
                    ->count();

                $purchaseOrderRows = $purchaseOrders->map(fn (PurchaseOrder $po): array => [
                    'attributes' => $po->getAttributes(),
                    'supplier' => $po->supplier?->getAttributes(),
                    'items' => $po->items->map(fn (PurchaseOrderItem $i): array => $i->getAttributes())->all(),
                ])->all();

                // Supplier + harga per bahan, untuk diisi otomatis di modal Review
                $suppliersByMaterial = Supplier::where('is_active', true)
                    ->with('materials')
                    ->get()
                    ->flatMap(function ($supplier) {
                        return $supplier->materials->map(fn ($sm) => [
                            'raw_material_id' => $sm->raw_material_id,
                            'supplier_id' => $supplier->id,
                            'supplier_name' => $supplier->name,
                            'supplier_email' => $supplier->email,
                            'unit_price' => (float) $sm->unit_price,
                            'lead_time_days' => $sm->lead_time_days,
                            'min_order_qty' => (float) $sm->min_order_qty,
                        ]);
                    })
                    ->groupBy('raw_material_id')
                    ->map(fn ($group): array => $group->all())
                    ->all();

                return compact(
                    'restockMaterials',
                    'purchaseOrderRows',
                    'activePoCount',
                    'waitingGoodsCount',
                    'receivedThisMonth',
                    'suppliersByMaterial'
                );
            }
        );

        $restockMaterials = new EloquentCollection(collect($payload['restockMaterials'])->map(function (array $row): RawMaterial {
            /** @var RawMaterial $material */
            $material = BomsCache::hydrateModel(RawMaterial::class, $row['attributes']);
            $material->base_recommendation = $row['base_recommendation'] ?? $row['recommendation'];
            $material->on_order_qty = $row['on_order_qty'] ?? 0.0;
            $material->recommendation = $row['recommendation'];
            $material->active_pos = collect($row['active_pos'] ?? [])->map(fn (array $po): array => [
                ...$po,
                'url' => route('admin.procurement.show', $po['po_no']),
            ])->all();

            return $material;
        })->all());

        $purchaseOrders = new EloquentCollection(collect($payload['purchaseOrderRows'])->map(function (array $row): PurchaseOrder {
            /** @var PurchaseOrder $po */
            $po = BomsCache::hydrateModel(PurchaseOrder::class, $row['attributes']);
            $po->setRelation('supplier', BomsCache::hydrateModel(Supplier::class, $row['supplier']));
            $po->setRelation('items', BomsCache::hydrateCollection(PurchaseOrderItem::class, $row['items']));

            return $po;
        })->all());

        $activePoCount = $payload['activePoCount'];
        $waitingGoodsCount = $payload['waitingGoodsCount'];
        $receivedThisMonth = $payload['receivedThisMonth'];
        $suppliersByMaterial = collect($payload['suppliersByMaterial'])->map(fn (array $rows) => collect($rows));

        return view('admin.procurement.index', compact(
            'restockMaterials',
            'purchaseOrders',
            'activePoCount',
            'waitingGoodsCount',
            'receivedThisMonth',
            'suppliersByMaterial'
        ));
    }

    /**
     * PO dari form restock (halaman Procurement).
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'raw_material_id' => ['required', 'exists:raw_materials,id'],
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'qty_ordered' => ['required', 'numeric', 'gt:0'],
            'unit_price' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
        ], [
            'required' => ':attribute wajib diisi.',
            'gt' => ':attribute harus lebih dari 0.',
            'exists' => ':attribute tidak valid.',
        ], [
            'raw_material_id' => 'Bahan baku',
            'supplier_id' => 'Supplier',
            'qty_ordered' => 'Jumlah pesan',
            'unit_price' => 'Harga satuan',
        ]);

        $material = RawMaterial::findOrFail($data['raw_material_id']);
        $recommendation = max($material->target_stock - $material->current_stock, 0);

        $po = DB::transaction(function () use ($data, $request, $recommendation) {

            $po = PurchaseOrder::create([
                'supplier_id' => $data['supplier_id'],
                'created_by' => $request->user()->id,
                'approved_by' => $request->user()->id, // tidak ada approval terpisah, lihat catatan bisnis
                'po_no' => $this->generatePoNo(),
                'trigger_type' => PurchaseOrder::TRIGGER_MANUAL,
                'status' => PurchaseOrder::STATUS_ORDERED,
                'approved_at' => now(),
                'email_sent_at' => null, // diisi PurchaseOrderNotifier setelah email terkirim
                'notes' => $data['notes'] ?? null,
            ]);

            $po->items()->create([
                'raw_material_id' => $data['raw_material_id'],
                'qty_suggested' => $recommendation,
                'qty_ordered' => $data['qty_ordered'],
                'qty_received' => 0,
                'unit_price' => $data['unit_price'],
            ]);

            return $po;
        });

        // Di luar transaksi: PO sudah tersimpan, email gagal tidak membatalkannya
        $sent = app(PurchaseOrderNotifier::class)->send($po);

        ActivityLog::record('create', 'procurement', $po->id, "Purchase Order {$po->po_no} dibuat.", [
            'title' => $po->po_no,
            'subtitle' => ($po->supplier?->name ?? 'Supplier').' · '.$material->name,
        ]);

        return redirect()
            ->route('admin.procurement.index')
            ->with(
                $sent ? 'success' : 'error',
                $sent
                    ? "PO {$po->po_no} dibuat dan email terkirim ke supplier."
                    : "PO {$po->po_no} dibuat, tetapi email gagal dikirim. Cek email supplier atau kirim ulang dari halaman detail PO."
            );
    }

    /**
     * PO dari halaman Material Shortage (bisa menghasilkan beberapa PO, satu per supplier).
     */
    public function storeFromShortages(Request $request)
    {
        $data = $request->validate([
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.raw_material_id' => ['required', 'exists:raw_materials,id'],
            'items.*.material_shortage_id' => ['nullable', 'exists:material_shortages,id'],
            'items.*.qty_suggested' => ['nullable', 'numeric', 'min:0'],
            'items.*.qty_ordered' => ['required', 'numeric', 'gt:0'],
            'items.*.supplier_id' => ['required', 'exists:suppliers,id'],
        ]);

        // Validasi pasangan supplier-bahan benar-benar valid (bukan cuma dari dropdown yang bisa diakali)
        foreach ($data['items'] as $item) {
            $isValidPair = SupplierMaterial::where('supplier_id', $item['supplier_id'])
                ->where('raw_material_id', $item['raw_material_id'])
                ->exists();

            if (! $isValidPair) {
                throw ValidationException::withMessages([
                    'items' => 'Ada bahan yang dipasangkan dengan supplier yang tidak men-supply bahan tersebut.',
                ]);
            }
        }

        $shortageIds = collect($data['items'])->pluck('material_shortage_id')->filter();

        if ($shortageIds->isNotEmpty()) {
            $alreadyOrdered = PurchaseOrderItem::whereIn('material_shortage_id', $shortageIds)
                ->whereHas('purchaseOrder', fn ($q) => $q->whereIn('status', [
                    PurchaseOrder::STATUS_ORDERED,
                    PurchaseOrder::STATUS_PARTIALLY_RECEIVED,
                ]))
                ->exists();

            if ($alreadyOrdered) {
                throw ValidationException::withMessages([
                    'items' => 'Ada shortage yang sudah punya PO berjalan. Muat ulang halaman.',
                ]);
            }
        }

        // Kelompokkan item per supplier -> 1 kelompok = 1 PO
        $groups = collect($data['items'])->groupBy('supplier_id');

        $createdPos = DB::transaction(function () use ($groups, $data, $request) {

            return $groups->map(function ($items, $supplierId) use ($data, $request) {

                $po = PurchaseOrder::create([
                    'supplier_id' => $supplierId,
                    'created_by' => $request->user()->id,
                    'approved_by' => $request->user()->id,
                    'po_no' => $this->generatePoNo(),
                    'trigger_type' => PurchaseOrder::TRIGGER_MANUAL,
                    'status' => PurchaseOrder::STATUS_ORDERED,
                    'approved_at' => now(),
                    'email_sent_at' => null, // diisi PurchaseOrderNotifier setelah email terkirim
                    'notes' => $data['notes'] ?? null,
                ]);

                foreach ($items as $item) {

                    $unitPrice = SupplierMaterial::where('supplier_id', $supplierId)
                        ->where('raw_material_id', $item['raw_material_id'])
                        ->value('unit_price');

                    $po->items()->create([
                        'raw_material_id' => $item['raw_material_id'],
                        'material_shortage_id' => $item['material_shortage_id'] ?? null,
                        'qty_suggested' => $item['qty_suggested'] ?? null,
                        'qty_ordered' => $item['qty_ordered'],
                        'qty_received' => 0,
                        'unit_price' => $unitPrice,
                    ]);
                }

                return $po;
            })->values();
        });

        // Di luar transaksi: kirim email per PO
        $notifier = app(PurchaseOrderNotifier::class);
        EloquentCollection::make($createdPos->all())->loadMissing('supplier');

        foreach ($createdPos as $po) {
            ActivityLog::record('create', 'procurement', $po->id, "Purchase Order {$po->po_no} dibuat dari shortage.", [
                'title' => $po->po_no,
                'subtitle' => $po->supplier?->name ?? 'Procurement dari Shortage',
            ]);
        }

        return response()->json([
            'success' => true,
            'purchase_orders' => $createdPos->map(function ($po) use ($notifier) {
                return [
                    'po_no' => $po->po_no,
                    'url' => route('admin.procurement.show', $po->po_no),
                    'email_sent' => $notifier->send($po),
                ];
            })->values(),
        ]);
    }

    /**
     * Kirim ulang email PO ke supplier.
     */
    public function sendEmail(PurchaseOrder $purchaseOrder)
    {
        $sent = app(PurchaseOrderNotifier::class)->send($purchaseOrder);

        return back()->with(
            $sent ? 'success' : 'error',
            $sent
                ? "Email PO {$purchaseOrder->po_no} berhasil dikirim ke supplier."
                : "Email PO {$purchaseOrder->po_no} gagal dikirim. Cek email supplier atau log aplikasi."
        );
    }

    private function generatePoNo(): string
    {
        $last = PurchaseOrder::where('po_no', 'like', 'PO-%')
            ->orderByDesc('po_no')
            ->value('po_no');

        $next = $last ? ((int) substr($last, 3)) + 1 : 1;

        return 'PO-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    public function show(PurchaseOrder $purchaseOrder)
    {
        $purchaseOrder->load(['supplier', 'creator', 'items.rawMaterial']);

        return view('admin.procurement.show', compact('purchaseOrder'));
    }

    public function receive(Request $request, PurchaseOrder $purchaseOrder)
    {
        if ($purchaseOrder->status === PurchaseOrder::STATUS_RECEIVED) {
            return redirect()
                ->route('admin.procurement.show', $purchaseOrder->po_no)
                ->with('error', 'Purchase order ini sudah selesai diterima.');
        }

        $data = $request->validate([
            'items' => ['required', 'array'],
            'items.*.item_id' => ['required', 'exists:purchase_order_items,id'],
            'items.*.qty_received' => ['required', 'numeric', 'min:0.001'],
        ]);

        DB::transaction(function () use ($data, $purchaseOrder, $request) {

            foreach ($data['items'] as $row) {

                $item = PurchaseOrderItem::where('id', $row['item_id'])
                    ->where('purchase_order_id', $purchaseOrder->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $remaining = $item->qty_ordered - $item->qty_received;
                $qtyIn = min((float) $row['qty_received'], $remaining);

                if ($qtyIn <= 0) {
                    continue;
                }

                $material = RawMaterial::where('id', $item->raw_material_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $qtyBefore = $material->current_stock;
                $qtyAfter = $qtyBefore + $qtyIn;

                $material->update(['current_stock' => $qtyAfter]);

                RawMaterialMovement::create([
                    'raw_material_id' => $material->id,
                    'created_by' => $request->user()->id,
                    'movement_type' => 'IN',
                    'qty' => $qtyIn,
                    'qty_before' => $qtyBefore,
                    'qty_after' => $qtyAfter,
                    'note' => 'Penerimaan PO '.$purchaseOrder->po_no,
                    'purchase_order_item_id' => $item->id,
                ]);

                $item->update(['qty_received' => $item->qty_received + $qtyIn]);

                // Resolve shortage terkait kalau stok sudah cukup lagi
                if ($item->material_shortage_id) {
                    $shortage = MaterialShortage::find($item->material_shortage_id);

                    if (
                        $shortage && $shortage->status === MaterialShortage::STATUS_OPEN
                        && $qtyAfter >= $shortage->qty_needed
                    ) {
                        $shortage->update([
                            'status' => MaterialShortage::STATUS_RESOLVED,
                            'resolved_at' => now(),
                        ]);
                    }
                }
            }

            $purchaseOrder->refresh()->load('items');

            $allReceived = $purchaseOrder->items->every(
                fn ($i) => $i->qty_received >= $i->qty_ordered
            );

            $anyReceived = $purchaseOrder->items->contains(fn ($i) => $i->qty_received > 0);

            $purchaseOrder->update([
                'status' => $allReceived
                    ? PurchaseOrder::STATUS_RECEIVED
                    : ($anyReceived ? PurchaseOrder::STATUS_PARTIALLY_RECEIVED : PurchaseOrder::STATUS_ORDERED),
            ]);
        });

        ActivityLog::record('update', 'procurement', $purchaseOrder->id, "Penerimaan barang PO {$purchaseOrder->po_no} dicatat.", [
            'title' => $purchaseOrder->po_no,
            'subtitle' => $purchaseOrder->fresh()->status_label,
        ]);

        return redirect()
            ->route('admin.procurement.show', $purchaseOrder->po_no)
            ->with('success', 'Penerimaan barang berhasil dicatat dan stok telah diperbarui.');
    }
}
