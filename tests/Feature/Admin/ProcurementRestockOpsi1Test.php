<?php

namespace Tests\Feature\Admin;

use App\Models\PurchaseOrder;
use App\Models\RawMaterial;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Mail;
use Tests\Support\E2eDatabase;
use Tests\TestCase;

class ProcurementRestockOpsi1Test extends TestCase
{
    /** @var array<string, mixed> */
    private array $seedData = [];

    protected function setUp(): void
    {
        parent::setUp();

        E2eDatabase::buildSchema();
        $this->seedData = E2eDatabase::seedBaseline();
        Mail::fake();
    }

    public function test_restock_list_tracks_active_po_and_reduces_remaining_recommendation(): void
    {
        /** @var User $admin */
        $admin = $this->seedData['admin'];
        /** @var RawMaterial $mdf */
        $mdf = $this->seedData['mdf']; // stock 3, safety 5, target 10 -> base rec 7
        /** @var RawMaterial $acrylic */
        $acrylic = $this->seedData['acrylic']; // stock 0, safety 5, target 10 -> base rec 10
        /** @var Supplier $supplier */
        $supplier = $this->seedData['supplier'];

        $this->actingAs($admin);

        // 1. Sebelum ada PO aktif: MDF rec 7, Akrilik rec 10, Lem (50 == 50) tidak masuk daftar
        $resBefore = $this->withoutVite()->get(route('admin.procurement.index'))->assertOk();
        $resBefore->assertViewHas('restockMaterials', function (EloquentCollection $materials) use ($mdf, $acrylic): bool {
            $mdfItem = $materials->firstWhere('id', $mdf->id);
            $acrItem = $materials->firstWhere('id', $acrylic->id);

            return $materials->count() === 2
                && $mdfItem !== null
                && (float) $mdfItem->recommendation === 7.0
                && (float) $mdfItem->on_order_qty === 0.0
                && empty($mdfItem->active_pos)
                && $acrItem !== null
                && (float) $acrItem->recommendation === 10.0;
        });

        // 2. Buat PO parsial untuk MDF sebanyak 4 dari 7
        $this->post(route('admin.procurement.store'), [
            'raw_material_id' => $mdf->id,
            'supplier_id' => $supplier->id,
            'qty_ordered' => 4,
            'unit_price' => 35000,
        ])->assertRedirect();

        $partialMdfPo = PurchaseOrder::latest('id')->firstOrFail();

        $resPartial = $this->withoutVite()->get(route('admin.procurement.index'))->assertOk();
        $resPartial->assertViewHas('restockMaterials', function (EloquentCollection $materials) use ($mdf, $partialMdfPo): bool {
            $mdfItem = $materials->firstWhere('id', $mdf->id);

            return $mdfItem !== null
                && (float) $mdfItem->recommendation === 3.0
                && (float) $mdfItem->on_order_qty === 4.0
                && count($mdfItem->active_pos) === 1
                && $mdfItem->active_pos[0]['po_no'] === $partialMdfPo->po_no;
        });
        $resPartial->assertSee('Dalam PO: 4 lembar')
            ->assertSee($partialMdfPo->po_no);

        // Dashboard Admin juga menampilkan sisa +3 dan status Rekomendasi
        $this->withoutVite()->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Dalam PO 4 lembar')
            ->assertSee('+3 lembar');

        // 3. Buat PO kedua untuk menutup sisa rekomendasi MDF (3 lembar) -> total on_order_qty = 7
        $this->post(route('admin.procurement.store'), [
            'raw_material_id' => $mdf->id,
            'supplier_id' => $supplier->id,
            'qty_ordered' => 3,
            'unit_price' => 35000,
        ])->assertRedirect();

        $resCovered = $this->withoutVite()->get(route('admin.procurement.index'))->assertOk();
        $resCovered->assertViewHas('restockMaterials', function (EloquentCollection $materials) use ($mdf): bool {
            $mdfItem = $materials->firstWhere('id', $mdf->id);

            return $mdfItem !== null
                && (float) $mdfItem->recommendation === 0.0
                && (float) $mdfItem->on_order_qty === 7.0
                && count($mdfItem->active_pos) === 2;
        });
        $resCovered->assertSee('Sudah dipesan: 7 lembar')
            ->assertSee('PO Berjalan');

        // Dashboard Admin menandai item MDF sudah tertutupi PO berjalan (+0 lembar & PO Berjalan)
        $this->withoutVite()->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Dalam PO 7 lembar')
            ->assertSee('PO Berjalan');

        // 4. Uji Akrilik (stock 0, safety 5, target 10): PO 6 -> terima parsial 2 -> stok 2 (< 5) masih muncul dgn sisa PO 4 & rec 4
        $this->post(route('admin.procurement.store'), [
            'raw_material_id' => $acrylic->id,
            'supplier_id' => $supplier->id,
            'qty_ordered' => 6,
            'unit_price' => 50000,
        ])->assertRedirect();

        $acrPo = PurchaseOrder::with('items')->latest('id')->firstOrFail();
        $acrPoItem = $acrPo->items->firstOrFail();

        $this->post(route('admin.procurement.receive', $acrPo->po_no), [
            'items' => [['item_id' => $acrPoItem->id, 'qty_received' => 2]],
        ])->assertRedirect(route('admin.procurement.show', $acrPo->po_no));

        $resPartialReceive = $this->withoutVite()->get(route('admin.procurement.index'))->assertOk();
        $resPartialReceive->assertViewHas('restockMaterials', function (EloquentCollection $materials) use ($acrylic, $acrPo): bool {
            $acrItem = $materials->firstWhere('id', $acrylic->id);

            return $acrItem !== null
                && (float) $acrItem->current_stock === 2.0
                && (float) $acrItem->on_order_qty === 4.0
                && (float) $acrItem->recommendation === 4.0
                && count($acrItem->active_pos) === 1
                && $acrItem->active_pos[0]['po_no'] === $acrPo->po_no
                && $acrItem->active_pos[0]['status_label'] === 'Sebagian Diterima'
                && (float) $acrItem->active_pos[0]['qty_remaining'] === 4.0;
        });

        // 5. Terima sisa 4 lembar Akrilik -> stok jadi 6 (>= safety 5) -> keluar dari Perlu Restock
        $this->post(route('admin.procurement.receive', $acrPo->po_no), [
            'items' => [['item_id' => $acrPoItem->id, 'qty_received' => 4]],
        ])->assertRedirect(route('admin.procurement.show', $acrPo->po_no));

        $this->withoutVite()->get(route('admin.procurement.index'))
            ->assertOk()
            ->assertSee('id="poFooter"', false)
            ->assertSee('id="poPagination"', false)
            ->assertViewHas('restockMaterials', fn (EloquentCollection $materials): bool => $materials->firstWhere('id', $acrylic->id) === null);
    }
}
