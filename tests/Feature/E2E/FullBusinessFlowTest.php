<?php

namespace Tests\Feature\E2E;

use App\Models\ActivityLog;
use App\Models\MaterialShortage;
use App\Models\Order;
use App\Models\OrderItemAllocation;
use App\Models\Product;
use App\Models\ProductGroup;
use App\Models\ProductionLog;
use App\Models\ProductionRequest;
use App\Models\ProductStockMovement;
use App\Models\PurchaseOrder;
use App\Models\RawMaterial;
use App\Models\RawMaterialMovement;
use App\Models\RawMaterialRemnant;
use App\Models\User;
use Database\Seeders\BaseDataSeeder;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\E2eDatabase;
use Tests\TestCase;

class FullBusinessFlowTest extends TestCase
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

    public function test_j1_auth_rbac_redirects_logout_and_demo_seeder_roles(): void
    {
        /** @var User $admin */
        $admin = $this->seedData['admin'];
        /** @var User $produksi */
        $produksi = $this->seedData['produksi'];
        /** @var User $owner */
        $owner = $this->seedData['owner'];
        /** @var User $inactive */
        $inactive = $this->seedData['inactive'];

        // Guest guard
        $this->get('/')->assertRedirect('/login');
        $this->get('/admin/dashboard')->assertRedirect('/login');
        $this->get('/produksi/queue')->assertRedirect('/login');
        $this->get('/owner/dashboard')->assertRedirect('/login');

        // Login gagal: password salah & akun nonaktif
        $this->from('/login')
            ->post('/login', ['email' => $admin->email, 'password' => 'wrong-password'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->from('/login')
            ->post('/login', ['email' => $inactive->email, 'password' => 'password123'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        // Login valid + redirect per role + RBAC 403 + Logout
        $this->post('/login', ['email' => $admin->email, 'password' => 'password123'])
            ->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect(route('admin.orders.index'));
        $this->get('/produksi/queue')->assertStatus(403)->assertSee('Anda tidak punya akses ke halaman ini.');
        $this->get('/owner/dashboard')->assertStatus(403)->assertSee('Anda tidak punya akses ke halaman ini.');
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        $this->post('/login', ['email' => $produksi->email, 'password' => 'password123'])
            ->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect(route('produksi.queue.index'));
        $this->get('/admin/dashboard')->assertStatus(403)->assertSee('Anda tidak punya akses ke halaman ini.');
        $this->get('/owner/dashboard')->assertStatus(403)->assertSee('Anda tidak punya akses ke halaman ini.');
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        $this->post('/login', ['email' => $owner->email, 'password' => 'password123'])
            ->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect(route('owner.dashboard'));
        $this->get('/admin/dashboard')->assertStatus(403)->assertSee('Anda tidak punya akses ke halaman ini.');
        $this->get('/produksi/queue')->assertStatus(403)->assertSee('Anda tidak punya akses ke halaman ini.');
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();

        // DemoUserSeeder / BaseDataSeeder role alignment check
        DB::table('users')->delete();
        DB::table('roles')->delete();
        putenv('SEED_USER_PASSWORD=password123');
        $_ENV['SEED_USER_PASSWORD'] = 'password123';

        (new BaseDataSeeder)->run();
        (new DemoUserSeeder)->run();

        $seededRoles = DB::table('roles')->pluck('name')->all();
        $this->assertContains('bisnis owner', $seededRoles);
        $this->assertContains('produksi', $seededRoles);

        $this->post('/login', ['email' => 'owner@rebant.test', 'password' => 'password123'])
            ->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect(route('owner.dashboard'));
        $this->get(route('owner.dashboard'))->assertOk();
    }

    public function test_j2_admin_master_data_crud_bom_and_sqlite_search(): void
    {
        /** @var User $admin */
        $admin = $this->seedData['admin'];
        $cat = $this->seedData['catWall'];
        /** @var RawMaterial $mdf */
        $mdf = $this->seedData['mdf'];
        Storage::fake('public');

        $this->actingAs($admin);

        // Kategori create & update (CategoryController menormalkan nama menjadi UPPERCASE)
        $this->post(route('admin.categories.store'), ['name' => 'Dekorasi Baru'])
            ->assertRedirect(route('admin.categories.index'));
        $createdCatId = (int) DB::table('categories')->where('name', 'DEKORASI BARU')->value('id');
        $this->put(route('admin.categories.update', $createdCatId), ['name' => 'Dekorasi Terupdate'])
            ->assertRedirect(route('admin.categories.index'));
        $this->assertDatabaseHas('categories', ['id' => $createdCatId, 'name' => 'DEKORASI TERUPDATE']);

        // Material create
        $this->post(route('admin.materials.store'), [
            'name' => 'Multipleks 9mm',
            'unit' => 'lembar',
            'material_type' => 'SHEET',
            'is_active' => '1',
            'sheet_length_cm' => 120,
            'sheet_width_cm' => 240,
            'current_stock' => 4,
            'safety_stock' => 2,
            'target_stock' => 8,
        ])->assertRedirect(route('admin.materials.index'));
        $newMat = RawMaterial::where('name', 'Multipleks 9mm')->firstOrFail();

        // Product + photo + search
        $this->post(route('admin.products.store'), [
            'code' => 'E2E-NEW',
            'name' => 'Bingkai Foto E2E',
            'category_id' => $cat->id,
            'price' => 45000,
            'production_method' => 'mts',
            'variants' => [
                [
                    'sku' => 'E2E-NEW-V1',
                    'variant_name' => 'Natural',
                    'current_stock' => 5,
                    'min_stock' => 2,
                    'target_stock' => 10,
                    'image' => UploadedFile::fake()->image('bingkai.png', 100, 100),
                ],
            ],
        ])->assertRedirect(route('admin.products.index'));

        $this->get(route('admin.products.index', ['search' => 'Bingkai']))
            ->assertOk()
            ->assertSee('Bingkai Foto E2E');

        // BOM AREA add + delete
        $newGroup = ProductGroup::where('code', 'E2E-NEW')->firstOrFail();
        $this->post(route('admin.products.bom.store', $newGroup->code), [
            'raw_material_id' => $newMat->id,
            'piece_length_cm' => 60,
            'piece_width_cm' => 120,
            'piece_count' => 1,
            'waste_percent' => 0,
        ])->assertRedirect(route('admin.products.bom', $newGroup->code));

        $bomRowId = (int) DB::table('product_materials')->where('group_id', $newGroup->id)->value('id');
        $this->assertGreaterThan(0, $bomRowId);

        // Supplier CRUD
        $this->post(route('admin.procurement.suppliers.store'), [
            'name' => 'CV Sukses E2E',
            'email' => 'cs@sukses.test',
            'phone' => '0811111111',
            'address' => 'Surabaya',
            'is_active' => '1',
            'materials' => [
                [
                    'raw_material_id' => $mdf->id,
                    'unit_price' => 40000,
                    'lead_time_days' => 3,
                    'min_order_qty' => 2,
                ],
            ],
        ])->assertRedirect(route('admin.procurement.suppliers'));

        $this->assertDatabaseHas('suppliers', ['name' => 'CV Sukses E2E']);
    }

    public function test_j3_to_j7_full_business_lifecycle_end_to_end(): void
    {
        /** @var User $admin */
        $admin = $this->seedData['admin'];
        /** @var User $produksi */
        $produksi = $this->seedData['produksi'];
        /** @var User $owner */
        $owner = $this->seedData['owner'];
        $shopee = $this->seedData['shopee'];
        $tiktok = $this->seedData['tiktok'];
        /** @var Product $mtsReady */
        $mtsReady = $this->seedData['mtsReady'];
        /** @var Product $mtsLow */
        $mtsLow = $this->seedData['mtsLow'];
        /** @var Product $mtoVariant */
        $mtoVariant = $this->seedData['mtoVariant'];
        /** @var RawMaterial $mdf */
        $mdf = $this->seedData['mdf'];
        /** @var RawMaterial $acrylic */
        $acrylic = $this->seedData['acrylic'];
        /** @var RawMaterial $paku */
        $paku = $this->seedData['paku'];
        $supplier = $this->seedData['supplier'];

        // ============================================================
        // JOURNEY 3: Admin buat Order Ready + Order Campuran MTS/MTO
        // ============================================================
        $this->actingAs($admin);

        // Order 1 (langsung READY_TO_PACK karena MTS-READY-1 stok 10 >= 2)
        $this->post(route('admin.orders.store'), [
            'platform_order_no' => 'E2E-ORD-READY',
            'order_date' => now()->toDateString(),
            'platform_id' => $shopee->id,
            'customer_name' => 'Pelanggan Siap',
            'items' => [
                ['product_id' => $mtsReady->id, 'qty' => 2],
            ],
        ])->assertRedirect(route('admin.orders.index'));

        // Order 2 (campuran: MTS-LOW-1 stok 1 < qty 3 -> shortage 2; + MTO-SIGN-1 qty 2 -> request 2)
        $this->post(route('admin.orders.store'), [
            'platform_order_no' => 'E2E-ORD-MIX',
            'order_date' => now()->toDateString(),
            'platform_id' => $tiktok->id,
            'customer_name' => 'Pelanggan Campur',
            'items' => [
                ['product_id' => $mtsLow->id, 'qty' => 3],
                ['product_id' => $mtoVariant->id, 'qty' => 2],
            ],
        ])->assertRedirect(route('admin.orders.index'));

        $readyOrder = Order::where('platform_order_no', 'E2E-ORD-READY')->firstOrFail();
        $mixOrder = Order::where('platform_order_no', 'E2E-ORD-MIX')->firstOrFail();

        $this->assertSame(Order::STATUS_READY_TO_PACK, $readyOrder->status);
        $this->assertSame(Order::STATUS_WAITING_PRODUCTION, $mixOrder->status);

        // Pencarian order & log (SQLite driver check)
        $this->get(route('admin.orders.index', ['search' => 'MIX']))
            ->assertOk()
            ->assertSee('E2E-ORD-MIX');
        $this->get(route('admin.activity-logs.index', ['search' => 'Order']))
            ->assertOk()
            ->assertSee('Order baru ditambahkan');

        // Dashboard Admin: locale bulan Indonesia, kartu Order Baru menghitung order masuk hari ini / belum COMPLETED
        Carbon::setTestNow(Carbon::create(2026, 12, 9, 10, 0, 0));
        $dashRes = $this->withoutVite()->get(route('admin.dashboard'));
        $dashRes->assertOk()
            ->assertSee('Desember 2026')
            ->assertViewHas('summary', fn (array $s): bool => $s['new_orders'] === 2 && $s['waiting_production'] === 1);
        Carbon::setTestNow();

        // ============================================================
        // JOURNEY 4 & 5: Shortage -> PO -> Receive Parsial & Full -> Produksi
        // ============================================================
        $prMtsLow = ProductionRequest::where('product_id', $mtsLow->id)
            ->where('source', ProductionRequest::SOURCE_ORDER)
            ->firstOrFail();
        $prMtoSign = ProductionRequest::where('product_id', $mtoVariant->id)
            ->where('source', ProductionRequest::SOURCE_ORDER)
            ->firstOrFail();

        $this->assertSame(2, $prMtsLow->qty_requested);
        $this->assertSame(2, $prMtoSign->qty_requested);

        // Produksi laporkan shortage pada MTO (Akrilik stok 0, butuh 1.000 lembar)
        $this->actingAs($produksi);
        $this->postJson(route('produksi.queue.start', $prMtoSign->request_no))->assertOk();
        $this->postJson(route('produksi.queue.shortage', $prMtoSign->request_no), [
            'items' => [
                ['raw_material_id' => $acrylic->id, 'qty_needed' => 1, 'qty_available' => 0],
            ],
        ])->assertOk();

        $shortage = MaterialShortage::where('production_request_id', $prMtoSign->id)->firstOrFail();
        $this->assertSame(MaterialShortage::STATUS_OPEN, $shortage->status);

        // Admin buat PO dari shortage + cek ActivityLog & link PO di Dashboard Admin
        $this->actingAs($admin);
        $this->postJson(route('admin.procurement.store-from-shortage'), [
            'notes' => 'PO E2E Shortage',
            'items' => [
                [
                    'raw_material_id' => $acrylic->id,
                    'material_shortage_id' => $shortage->id,
                    'qty_suggested' => 5,
                    'qty_ordered' => 6,
                    'supplier_id' => $supplier->id,
                ],
            ],
        ])->assertOk();

        $po = PurchaseOrder::with('items')->latest('id')->firstOrFail();
        $this->assertDatabaseHas('activity_logs', [
            'entity_type' => 'procurement',
            'entity_id' => $po->id,
        ]);

        // Pastikan nomor PO di Dashboard Admin dapat diklik menuju detail PO
        $this->withoutVite()->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('href="'.route('admin.procurement.show', $po->po_no).'"', false);

        // Terima PO parsial (2 dari 6) lalu penuh (4 sisa)
        $poItem = $po->items->firstOrFail();
        $this->post(route('admin.procurement.receive', $po->po_no), [
            'items' => [['item_id' => $poItem->id, 'qty_received' => 2]],
        ])->assertRedirect(route('admin.procurement.show', $po->po_no));

        $this->assertSame(PurchaseOrder::STATUS_PARTIALLY_RECEIVED, $po->fresh()->status);
        $this->assertEquals(2.0, (float) $acrylic->fresh()->current_stock);

        $this->post(route('admin.procurement.receive', $po->po_no), [
            'items' => [['item_id' => $poItem->id, 'qty_received' => 4]],
        ])->assertRedirect(route('admin.procurement.show', $po->po_no));

        $this->assertSame(PurchaseOrder::STATUS_RECEIVED, $po->fresh()->status);
        $this->assertEquals(6.0, (float) $acrylic->fresh()->current_stock);
        $this->assertSame(MaterialShortage::STATUS_RESOLVED, $shortage->fresh()->status);
        $this->assertSame(2, RawMaterialMovement::where('raw_material_id', $acrylic->id)->where('movement_type', 'IN')->count());

        // Produksi eksekusi request MTS (SHEET remnant terpisah + extra_sheets + under-target reject)
        $this->actingAs($produksi);
        $this->postJson(route('produksi.queue.start', $prMtsLow->request_no))->assertOk();

        // Selesaikan di bawah target harus ditolak 422
        $this->postJson(route('produksi.queue.execute', $prMtsLow->request_no), [
            'qty_produced_this_session' => 1,
            'finish' => true,
            'usages' => [
                ['raw_material_id' => $mdf->id, 'qty_used' => 0.6],
                ['raw_material_id' => $paku->id, 'qty_used' => 2],
            ],
        ])->assertStatus(422);

        // Batch 1 parsial (qty 1): 0.600 MDF -> current_stock 3 -> 2, remnants [0.400]
        $this->postJson(route('produksi.queue.execute', $prMtsLow->request_no), [
            'qty_produced_this_session' => 1,
            'finish' => false,
            'usages' => [
                ['raw_material_id' => $mdf->id, 'qty_used' => 0.6],
                ['raw_material_id' => $paku->id, 'qty_used' => 2],
            ],
        ])->assertOk();

        $this->assertEquals(2.0, (float) $mdf->fresh()->current_stock);
        $this->assertEquals(0.4, (float) $mdf->fresh()->opened_stock);
        $this->assertSame(1, RawMaterialRemnant::where('raw_material_id', $mdf->id)->count());

        // Batch 2 finish (qty 1): 0.600 MDF + 1 papan rusak -> remnants terpisah [0.4, 0.4], current_stock 2 -> 0
        $this->postJson(route('produksi.queue.execute', $prMtsLow->request_no), [
            'qty_produced_this_session' => 1,
            'finish' => true,
            'usages' => [
                ['raw_material_id' => $mdf->id, 'qty_used' => 0.6, 'extra_sheets' => 1],
                ['raw_material_id' => $paku->id, 'qty_used' => 2],
            ],
        ])->assertOk();

        $this->assertEquals(0.0, (float) $mdf->fresh()->current_stock);
        $this->assertEquals(0.8, (float) $mdf->fresh()->opened_stock);
        $this->assertSame(2, RawMaterialRemnant::where('raw_material_id', $mdf->id)->count());

        // Selesaikan MTO request -> order campuran naik status menjadi READY_TO_PACK
        $this->postJson(route('produksi.queue.execute', $prMtoSign->request_no), [
            'qty_produced_this_session' => 2,
            'finish' => true,
            'usages' => [
                ['raw_material_id' => $acrylic->id, 'qty_used' => 1.0],
            ],
        ])->assertOk();

        $this->assertSame(Order::STATUS_READY_TO_PACK, $mixOrder->fresh()->status);

        // ============================================================
        // JOURNEY 6: Stock Planning RESTOCK + History + Admin Complete Order
        // ============================================================
        $this->postJson(route('produksi.planning.store'), [
            'product_id' => $mtsLow->id,
            'qty_requested' => 2,
            'source' => 'RESTOCK',
        ])->assertOk();

        $restockPr = ProductionRequest::where('source', ProductionRequest::SOURCE_RESTOCK)->latest('id')->firstOrFail();
        $this->postJson(route('produksi.queue.start', $restockPr->request_no))->assertOk();
        $this->postJson(route('produksi.queue.execute', $restockPr->request_no), [
            'qty_produced_this_session' => 2,
            'finish' => true,
            'usages' => [
                ['raw_material_id' => $mdf->id, 'qty_used' => 0.4], // Reuse salah satu keping sisa 0.400
                ['raw_material_id' => $paku->id, 'qty_used' => 4],
            ],
        ])->assertOk();

        // Sisa aktif MDF berkurang dari 0.800 -> 0.400 dan current_stock tetap 0
        $this->assertEquals(0.0, (float) $mdf->fresh()->current_stock);
        $this->assertEquals(0.4, (float) $mdf->fresh()->opened_stock);
        $this->assertSame(1, RawMaterialRemnant::where('raw_material_id', $mdf->id)->count());

        $latestLog = ProductionLog::latest('id')->firstOrFail();
        $this->getJson(route('produksi.history.materials', $latestLog->id))
            ->assertOk()
            ->assertJsonStructure([
                '*' => ['raw_material' => ['id', 'code', 'name', 'unit'], 'qty_used', 'usage_date'],
            ]);

        // Admin menyelesaikan kedua order
        $this->actingAs($admin);
        $this->post(route('admin.orders.complete', $readyOrder))->assertRedirect();
        $this->post(route('admin.orders.complete', $mixOrder))->assertRedirect();

        $this->assertSame(Order::STATUS_COMPLETED, $readyOrder->fresh()->status);
        $this->assertSame(Order::STATUS_COMPLETED, $mixOrder->fresh()->status);
        $this->assertSame(
            0,
            OrderItemAllocation::whereIn('order_item_id', $mixOrder->items()->pluck('id'))
                ->where('status', 'RESERVED')
                ->count()
        );
        $this->assertGreaterThan(0, ProductStockMovement::where('movement_type', 'OUT')->count());

        // Dashboard Admin pasca-complete: Order Baru & Menunggu Produksi kembali 0
        $this->withoutVite()->get(route('admin.dashboard'))
            ->assertOk()
            ->assertViewHas('summary', fn (array $s): bool => $s['new_orders'] === 0 && $s['waiting_production'] === 0);

        // ============================================================
        // JOURNEY 7: Business Owner Analytics, Log, Master Data & Users
        // ============================================================
        $this->actingAs($owner);

        // Dashboard Owner (cek metrik, chart sum == totalSales, dan tidak ada tautan mati href="#")
        $ownerDash = $this->withoutVite()->get(route('owner.dashboard'));
        $ownerDash->assertOk()
            ->assertViewHas('totalOrders', 2)
            ->assertViewHas('totalSales', 400000.0)
            ->assertViewHas('totalQty', 7)
            ->assertDontSee('href="#"', false);

        // Sales Report API mengembalikan 2 transaksi COMPLETED (400rb total)
        $reportJson = $this->getJson(route('owner.sales-report.data', [
            'start' => now()->toDateString(),
            'end' => now()->toDateString(),
        ]))->assertOk()->json();
        $this->assertCount(2, $reportJson);
        $this->assertSame(400000.0, (float) collect($reportJson)->sum('total'));

        // Master Data mencantumkan sisa aktif MDF (0.400)
        $masterJson = $this->getJson(route('owner.master-data.data'))->assertOk()->json();
        $mdfRow = collect($masterJson['datasets']['materials'])->firstWhere('code', 'MDF-E2E');
        $this->assertNotNull($mdfRow);

        // User Management: tambah user -> login -> nonaktifkan -> tolak login -> hapus
        $newUserRes = $this->postJson(route('owner.user-management.store'), [
            'name' => 'Staff E2E Baru',
            'email' => 'staff.e2e@rebant.test',
            'password' => 'password123',
            'role' => 'Production',
            'status' => 'Aktif',
        ])->assertStatus(201)->json();

        $createdUserId = $newUserRes['user']['id'];
        $this->post('/logout');
        $this->post('/login', ['email' => 'staff.e2e@rebant.test', 'password' => 'password123'])
            ->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect(route('produksi.queue.index'));

        $this->actingAs($owner);
        $this->putJson(route('owner.user-management.update', $createdUserId), [
            'name' => 'Staff E2E Baru',
            'email' => 'staff.e2e@rebant.test',
            'role' => 'Production',
            'status' => 'Nonaktif',
        ])->assertOk();

        $this->post('/logout');
        $this->from('/login')
            ->post('/login', ['email' => 'staff.e2e@rebant.test', 'password' => 'password123'])
            ->assertSessionHasErrors('email');

        $this->actingAs($owner);
        $this->deleteJson(route('owner.user-management.destroy', $createdUserId))->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $createdUserId]);
    }
}
