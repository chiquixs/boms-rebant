<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Category;
use App\Models\MaterialShortage;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Platform;
use App\Models\Product;
use App\Models\ProductGroup;
use App\Models\ProductionLog;
use App\Models\ProductionRequest;
use App\Models\ProductMaterial;
use App\Models\ProductStockMovement;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\RawMaterial;
use App\Models\RawMaterialMovement;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierMaterial;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class QueryOptimizationTest extends TestCase
{
    private Role $adminRole;

    private Role $productionRole;

    private Role $ownerRole;

    private User $adminUser;

    private User $productionUser;

    private User $ownerUser;

    protected function setUp(): void
    {
        parent::setUp();

        DB::statement('PRAGMA foreign_keys = ON');

        Schema::dropAllTables();

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 30)->unique();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('role_id')->constrained('roles')->restrictOnDelete();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });

        Schema::create('platforms', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100)->unique();
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('email', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->text('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('product_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 150);
            $table->foreignId('category_id')->nullable()->constrained('categories')->restrictOnDelete();
            $table->string('production_method', 3);
            $table->decimal('price', 15, 2)->default(0);
            $table->decimal('length_cm', 8, 2)->nullable();
            $table->decimal('width_cm', 8, 2)->nullable();
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('group_id')->constrained('product_groups')->restrictOnDelete();
            $table->string('sku', 50)->unique();
            $table->string('variant_name', 100)->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedInteger('current_stock')->default(0);
            $table->unsignedInteger('min_stock')->nullable();
            $table->unsignedInteger('target_stock')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('raw_materials', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 150);
            $table->string('unit', 20);
            $table->string('material_type', 10)->default('NON_SHEET');
            $table->decimal('sheet_length_cm', 8, 2)->nullable();
            $table->decimal('sheet_width_cm', 8, 2)->nullable();
            $table->decimal('current_stock', 12, 3)->default(0);
            $table->decimal('opened_stock', 12, 3)->default(0);
            $table->decimal('safety_stock', 12, 3)->default(0);
            $table->decimal('target_stock', 12, 3)->default(0);
            $table->decimal('avg_daily_usage', 12, 3)->default(0);
            $table->decimal('reorder_point', 12, 3)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('product_materials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('group_id')->constrained('product_groups')->cascadeOnDelete();
            $table->foreignId('raw_material_id')->constrained('raw_materials')->restrictOnDelete();
            $table->string('usage_method', 10)->default('UNIT');
            $table->decimal('piece_length_cm', 8, 2)->nullable();
            $table->decimal('piece_width_cm', 8, 2)->nullable();
            $table->unsignedSmallInteger('piece_count')->default(1);
            $table->decimal('waste_percent', 5, 2)->default(0);
            $table->decimal('qty_per_unit', 12, 6);
            $table->timestamps();
        });

        Schema::create('supplier_materials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_id')->constrained()->cascadeOnDelete();
            $table->foreignId('raw_material_id')->constrained()->restrictOnDelete();
            $table->decimal('unit_price', 15, 2)->default(0);
            $table->unsignedSmallInteger('lead_time_days')->default(0);
            $table->decimal('min_order_qty', 12, 3)->default(0);
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('platform_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('platform_order_no', 100);
            $table->string('customer_name', 150);
            $table->date('order_date');
            $table->string('status', 30)->default('NEW');
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('sku_snapshot', 50)->nullable();
            $table->string('product_name_snapshot', 255)->nullable();
            $table->unsignedInteger('qty');
            $table->decimal('unit_price', 15, 2);
            $table->decimal('subtotal', 15, 2);
            $table->string('production_method', 3)->default('MTS');
            $table->timestamps();
        });

        Schema::create('order_item_allocations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_item_id')->unique();
            $table->unsignedBigInteger('product_id');
            $table->unsignedInteger('qty_allocated');
            $table->string('status', 20)->default('RESERVED');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('production_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained('order_items')->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('request_no', 30)->unique();
            $table->string('source', 20);
            $table->unsignedInteger('qty_requested');
            $table->unsignedInteger('qty_produced')->default(0);
            $table->string('status', 20)->default('WAITING');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('production_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('production_request_id')->constrained('production_requests');
            $table->foreignId('recorded_by')->constrained('users');
            $table->date('production_date');
            $table->unsignedInteger('qty_produced');
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('production_log_materials', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('production_log_id');
            $table->unsignedBigInteger('production_request_id');
            $table->foreignId('raw_material_id')->constrained('raw_materials');
            $table->date('usage_date');
            $table->decimal('qty_used', 15, 3);
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('material_shortages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('production_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('raw_material_id')->constrained()->restrictOnDelete();
            $table->decimal('qty_needed', 12, 3);
            $table->decimal('qty_available', 12, 3);
            $table->string('status', 20)->default('OPEN');
            $table->timestamp('reported_at')->useCurrent();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('po_no', 30)->unique();
            $table->string('trigger_type', 20);
            $table->string('status', 20)->default('ORDERED');
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('email_sent_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('raw_material_id')->constrained()->restrictOnDelete();
            $table->foreignId('material_shortage_id')->nullable()->constrained('material_shortages')->nullOnDelete();
            $table->decimal('qty_suggested', 12, 3)->nullable();
            $table->decimal('qty_ordered', 12, 3);
            $table->decimal('qty_received', 12, 3)->default(0);
            $table->decimal('unit_price', 15, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 50);
            $table->string('entity_type', 50);
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->text('description')->nullable();
            $table->text('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('product_stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained('order_items');
            $table->foreignId('production_log_id')->nullable()->constrained('production_logs');
            $table->string('movement_type', 15);
            $table->integer('qty');
            $table->integer('qty_before');
            $table->integer('qty_after');
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('raw_material_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('raw_material_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('production_log_material_id')->nullable()->constrained('production_log_materials');
            $table->unsignedBigInteger('purchase_order_item_id')->nullable();
            $table->string('movement_type', 15);
            $table->decimal('qty', 12, 3);
            $table->decimal('qty_before', 12, 3);
            $table->decimal('qty_after', 12, 3);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('raw_material_remnants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('raw_material_id')->constrained('raw_materials')->cascadeOnDelete();
            $table->decimal('remaining_qty', 12, 3);
            $table->foreignId('production_log_material_id')->nullable()->constrained('production_log_materials')->nullOnDelete();
            $table->timestamps();
        });

        Cache::flush();

        $this->adminRole = Role::create(['name' => 'admin']);
        $this->productionRole = Role::create(['name' => 'produksi']);
        $this->ownerRole = Role::create(['name' => 'bisnis owner']);

        $this->adminUser = User::factory()->create([
            'role_id' => $this->adminRole->id,
            'is_active' => true,
        ]);
        $this->productionUser = User::factory()->create([
            'role_id' => $this->productionRole->id,
            'is_active' => true,
        ]);
        $this->ownerUser = User::factory()->create([
            'role_id' => $this->ownerRole->id,
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $queries
     */
    private function countQueriesMatching(array $queries, string $needle): int
    {
        return collect($queries)
            ->filter(fn (array $q): bool => str_contains(strtolower($q['query']), strtolower($needle)))
            ->count();
    }

    public function test_role_lookup_cache_avoids_repeated_role_queries_and_invalidates_on_change(): void
    {
        Cache::flush();

        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->assertTrue($this->adminUser->hasRole('admin'));
        $this->assertSame(1, $this->countQueriesMatching(DB::getQueryLog(), 'from "roles"'));

        DB::flushQueryLog();

        $this->assertTrue($this->adminUser->hasRole('admin', 'bisnis owner'));
        $this->assertTrue($this->productionUser->hasRole('produksi'));
        $this->assertTrue($this->ownerUser->hasRole('bisnis owner'));
        $this->assertSame(0, $this->countQueriesMatching(DB::getQueryLog(), '"roles"'));

        $warehouseRole = Role::create(['name' => 'gudang']);
        $this->assertArrayHasKey($warehouseRole->id, Role::cachedNamesById());
        $this->assertSame('gudang', Role::cachedNamesById()[$warehouseRole->id]);

        $warehouseUser = User::factory()->create([
            'role_id' => $warehouseRole->id,
            'is_active' => true,
        ]);

        $warehouseRole->update(['name' => 'warehouse']);

        $this->assertTrue($warehouseUser->hasRole('warehouse'));
        $this->assertFalse($warehouseUser->hasRole('gudang'));
    }

    public function test_admin_products_ssr_renders_bom_materials_without_n_plus_one_queries(): void
    {
        $category = Category::create(['name' => 'Kursi']);
        $materials = collect(range(1, 3))->map(fn (int $i): RawMaterial => RawMaterial::create([
            'code' => "RM-0{$i}",
            'name' => "Bahan Baku {$i}",
            'unit' => 'pcs',
            'material_type' => 'NON_SHEET',
            'current_stock' => 100,
            'safety_stock' => 10,
            'target_stock' => 50,
            'reorder_point' => 20,
            'is_active' => $i !== 1,
        ]));

        foreach (range(1, 5) as $g) {
            $group = ProductGroup::create([
                'code' => "GRP-0{$g}",
                'name' => "Produk Grup {$g}",
                'category_id' => $category->id,
                'production_method' => 'MTS',
                'price' => 125000,
                'is_active' => true,
            ]);

            foreach (range(1, 2) as $v) {
                Product::create([
                    'group_id' => $group->id,
                    'sku' => "SKU-{$g}-{$v}",
                    'variant_name' => "Varian {$v}",
                    'current_stock' => 20,
                    'min_stock' => 5,
                    'target_stock' => 30,
                    'is_active' => true,
                ]);
            }

            foreach ($materials->take(2) as $material) {
                ProductMaterial::create([
                    'group_id' => $group->id,
                    'raw_material_id' => $material->id,
                    'usage_method' => 'UNIT',
                    'piece_count' => 1,
                    'waste_percent' => 0,
                    'qty_per_unit' => 2,
                ]);
            }
        }

        Role::cachedNamesById();

        DB::enableQueryLog();
        DB::flushQueryLog();

        $response = $this->withoutVite()
            ->actingAs($this->adminUser)
            ->get(route('admin.products.index'));

        $queries = DB::getQueryLog();

        $response->assertOk();
        $response->assertSee('Produk Grup 5');
        $response->assertSee('Bahan Baku 1');
        $this->assertLessThanOrEqual(7, count($queries));
        $this->assertSame(1, $this->countQueriesMatching($queries, '"product_materials"."group_id" in'));
        $this->assertLessThanOrEqual(1, $this->countQueriesMatching($queries, 'from "raw_materials"'));
    }

    public function test_produksi_queue_data_and_page_avoid_n_plus_one_queries_and_aggregate_qty_produced(): void
    {
        $category = Category::create(['name' => 'Meja']);
        $group = ProductGroup::create([
            'code' => 'GRP-MJ',
            'name' => 'Meja Kerja',
            'category_id' => $category->id,
            'production_method' => 'MTS',
            'price' => 250000,
            'is_active' => true,
        ]);
        $product = Product::create([
            'group_id' => $group->id,
            'sku' => 'SKU-MJ-1',
            'variant_name' => 'Walnut',
            'current_stock' => 5,
            'min_stock' => 10,
            'target_stock' => 25,
            'is_active' => true,
        ]);

        $reqWithLogs = ProductionRequest::create([
            'product_id' => $product->id,
            'requested_by' => $this->productionUser->id,
            'request_no' => 'PR-2026-001',
            'source' => 'LOW_STOCK',
            'qty_requested' => 10,
            'qty_produced' => 0,
            'status' => ProductionRequest::STATUS_IN_PROCESS,
        ]);
        ProductionLog::create([
            'production_request_id' => $reqWithLogs->id,
            'recorded_by' => $this->productionUser->id,
            'production_date' => now()->toDateString(),
            'qty_produced' => 3,
        ]);
        ProductionLog::create([
            'production_request_id' => $reqWithLogs->id,
            'recorded_by' => $this->productionUser->id,
            'production_date' => now()->toDateString(),
            'qty_produced' => 4,
        ]);

        foreach (range(2, 4) as $i) {
            $req = ProductionRequest::create([
                'product_id' => $product->id,
                'requested_by' => $this->productionUser->id,
                'request_no' => "PR-2026-00{$i}",
                'source' => 'LOW_STOCK',
                'qty_requested' => 12,
                'qty_produced' => 0,
                'status' => ProductionRequest::STATUS_WAITING,
            ]);
            if ($i === 2) {
                ProductionLog::create([
                    'production_request_id' => $req->id,
                    'recorded_by' => $this->productionUser->id,
                    'production_date' => now()->toDateString(),
                    'qty_produced' => 5,
                ]);
            }
        }

        Role::cachedNamesById();

        DB::enableQueryLog();
        DB::flushQueryLog();

        $jsonResponse = $this->actingAs($this->productionUser)
            ->getJson(route('produksi.queue.data'));

        $queries = DB::getQueryLog();

        $jsonResponse->assertOk();
        $rows = collect($jsonResponse->json())->keyBy('request_no');
        $this->assertSame(7, $rows['PR-2026-001']['qty_produced']);
        $this->assertSame(5, $rows['PR-2026-002']['qty_produced']);
        $this->assertSame(0, $rows['PR-2026-003']['qty_produced']);
        $this->assertLessThanOrEqual(5, count($queries));
        $this->assertLessThanOrEqual(1, $this->countQueriesMatching($queries, 'from "production_logs"'));

        $pageResponse = $this->withoutVite()
            ->actingAs($this->productionUser)
            ->get(route('produksi.queue.index'));

        $pageResponse->assertOk();
        $pageResponse->assertViewHas('initialRequests');
    }

    public function test_admin_material_shortage_data_and_page_batch_load_active_purchase_orders(): void
    {
        $category = Category::create(['name' => 'Rak']);
        $group = ProductGroup::create([
            'code' => 'GRP-RK',
            'name' => 'Rak Buku',
            'category_id' => $category->id,
            'production_method' => 'MTO',
            'price' => 180000,
            'is_active' => true,
        ]);
        $product = Product::create([
            'group_id' => $group->id,
            'sku' => 'SKU-RK-1',
            'variant_name' => 'Hitam',
            'current_stock' => 0,
            'is_active' => true,
        ]);

        $materialA = RawMaterial::create([
            'code' => 'RM-A',
            'name' => 'Papan MDF',
            'unit' => 'lembar',
            'material_type' => 'SHEET',
            'sheet_length_cm' => 244,
            'sheet_width_cm' => 122,
            'current_stock' => 1,
            'safety_stock' => 2,
            'target_stock' => 10,
            'reorder_point' => 5,
            'is_active' => true,
        ]);
        $materialB = RawMaterial::create([
            'code' => 'RM-B',
            'name' => 'Sekrup M4',
            'unit' => 'pcs',
            'material_type' => 'NON_SHEET',
            'current_stock' => 10,
            'safety_stock' => 20,
            'target_stock' => 100,
            'reorder_point' => 40,
            'is_active' => true,
        ]);

        $supplier = Supplier::create([
            'name' => 'PT Bahan Jaya',
            'email' => 'po@bahanjaya.test',
            'is_active' => true,
        ]);
        SupplierMaterial::create([
            'supplier_id' => $supplier->id,
            'raw_material_id' => $materialA->id,
            'unit_price' => 120000,
            'lead_time_days' => 3,
            'min_order_qty' => 2,
        ]);

        $requestModel = ProductionRequest::create([
            'product_id' => $product->id,
            'requested_by' => $this->productionUser->id,
            'request_no' => 'PR-2026-101',
            'source' => 'ORDER',
            'qty_requested' => 5,
            'status' => ProductionRequest::STATUS_WAITING,
        ]);

        $shortages = [];
        foreach (range(1, 4) as $i) {
            $shortages[$i] = MaterialShortage::create([
                'production_request_id' => $requestModel->id,
                'raw_material_id' => $i <= 2 ? $materialA->id : $materialB->id,
                'qty_needed' => 10,
                'qty_available' => 2,
                'status' => MaterialShortage::STATUS_OPEN,
                'reported_at' => now(),
            ]);
        }

        $po = PurchaseOrder::create([
            'supplier_id' => $supplier->id,
            'created_by' => $this->adminUser->id,
            'po_no' => 'PO-2026-001',
            'trigger_type' => 'SHORTAGE',
            'status' => PurchaseOrder::STATUS_ORDERED,
        ]);

        PurchaseOrderItem::create([
            'purchase_order_id' => $po->id,
            'raw_material_id' => $materialA->id,
            'material_shortage_id' => $shortages[1]->id,
            'qty_suggested' => 8,
            'qty_ordered' => 10,
            'unit_price' => 120000,
        ]);
        PurchaseOrderItem::create([
            'purchase_order_id' => $po->id,
            'raw_material_id' => $materialA->id,
            'material_shortage_id' => $shortages[2]->id,
            'qty_suggested' => 8,
            'qty_ordered' => 10,
            'unit_price' => 120000,
        ]);

        Role::cachedNamesById();

        DB::enableQueryLog();
        DB::flushQueryLog();

        $jsonResponse = $this->actingAs($this->adminUser)
            ->getJson(route('admin.procurement.shortage.data'));

        $queries = DB::getQueryLog();

        $jsonResponse->assertOk();
        $rows = collect($jsonResponse->json())->keyBy('id');
        $this->assertCount(1, $rows[$shortages[1]->id]['existing_po']);
        $this->assertSame('PO-2026-001', $rows[$shortages[1]->id]['existing_po'][0]['po_no']);
        $this->assertCount(1, $rows[$shortages[2]->id]['existing_po']);
        $this->assertSame([], $rows[$shortages[3]->id]['existing_po']);
        $this->assertSame([], $rows[$shortages[4]->id]['existing_po']);
        $this->assertLessThanOrEqual(6, count($queries));
        $this->assertLessThanOrEqual(1, $this->countQueriesMatching($queries, 'from "purchase_order_items"'));

        $pageResponse = $this->withoutVite()
            ->actingAs($this->adminUser)
            ->get(route('admin.procurement.shortage'));

        $pageResponse->assertOk();
        $pageResponse->assertViewHas('initialData');
    }

    public function test_owner_dashboard_aggregates_metrics_accurately_and_passes_initial_chart_data(): void
    {
        $category = Category::create(['name' => 'Kursi']);
        $platform = Platform::create(['name' => 'Shopee']);

        $mtsGroup = ProductGroup::create([
            'code' => 'GRP-MTS',
            'name' => 'Kursi MTS',
            'category_id' => $category->id,
            'production_method' => 'MTS',
            'price' => 100000,
            'is_active' => true,
        ]);
        $mtoGroup = ProductGroup::create([
            'code' => 'GRP-MTO',
            'name' => 'Kursi MTO',
            'category_id' => $category->id,
            'production_method' => 'MTO',
            'price' => 150000,
            'is_active' => true,
        ]);

        $lowStockMts = Product::create([
            'group_id' => $mtsGroup->id,
            'sku' => 'SKU-MTS-1',
            'variant_name' => 'Cream',
            'current_stock' => 2,
            'min_stock' => 5,
            'target_stock' => 20,
            'is_active' => true,
        ]);
        $mtoProduct = Product::create([
            'group_id' => $mtoGroup->id,
            'sku' => 'SKU-MTO-1',
            'variant_name' => 'Custom',
            'current_stock' => 0,
            'is_active' => true,
        ]);

        $lowMaterial = RawMaterial::create([
            'code' => 'RM-LOW',
            'name' => 'Busa',
            'unit' => 'lembar',
            'material_type' => 'SHEET',
            'current_stock' => 2,
            'safety_stock' => 2,
            'target_stock' => 15,
            'reorder_point' => 5,
            'is_active' => true,
        ]);

        $order = Order::create([
            'platform_id' => $platform->id,
            'created_by' => $this->adminUser->id,
            'platform_order_no' => 'SHP-001',
            'customer_name' => 'Budi',
            'order_date' => now()->subDay()->toDateString(),
            'status' => Order::STATUS_COMPLETED,
            'total_amount' => 300000,
            'completed_at' => now(),
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $lowStockMts->id,
            'sku_snapshot' => 'SKU-MTS-1',
            'product_name_snapshot' => 'Kursi MTS - Cream',
            'qty' => 3,
            'unit_price' => 100000,
            'subtotal' => 300000,
            'production_method' => 'MTS',
        ]);

        $req = ProductionRequest::create([
            'product_id' => $mtoProduct->id,
            'requested_by' => $this->productionUser->id,
            'request_no' => 'PR-OWN-001',
            'source' => 'ORDER',
            'qty_requested' => 4,
            'status' => ProductionRequest::STATUS_WAITING,
        ]);
        MaterialShortage::create([
            'production_request_id' => $req->id,
            'raw_material_id' => $lowMaterial->id,
            'qty_needed' => 10,
            'qty_available' => 3,
            'status' => MaterialShortage::STATUS_OPEN,
            'reported_at' => now(),
        ]);

        Role::cachedNamesById();

        DB::enableQueryLog();
        DB::flushQueryLog();

        $response = $this->withoutVite()
            ->actingAs($this->ownerUser)
            ->get(route('owner.dashboard'));

        $queries = DB::getQueryLog();

        $response->assertOk();
        $response->assertViewHas('initialChartData');
        $response->assertViewHas('totalOrders', 1);
        $response->assertViewHas('totalSales', 300000.0);
        $response->assertViewHas('lowStockCount', 1);
        $response->assertViewHas('lowMaterialCount', 1);
        $response->assertViewHas('totalQty', 3);
        $this->assertLessThanOrEqual(5, count($queries));

        // Kunjungan kedua harus 0 query (warm cache)
        DB::flushQueryLog();
        $this->withoutVite()
            ->actingAs($this->ownerUser)
            ->get(route('owner.dashboard'))
            ->assertOk();
        $this->assertCount(0, DB::getQueryLog());
    }

    public function test_initial_hydration_pages_render_successfully_with_without_vite(): void
    {
        $category = Category::create(['name' => 'Sofa']);
        $platform = Platform::create(['name' => 'Tokopedia']);
        $group = ProductGroup::create([
            'code' => 'GRP-SF',
            'name' => 'Sofa Minimalis',
            'category_id' => $category->id,
            'production_method' => 'MTS',
            'price' => 500000,
            'is_active' => true,
        ]);
        Product::create([
            'group_id' => $group->id,
            'sku' => 'SKU-SF-1',
            'variant_name' => 'Abu',
            'current_stock' => 4,
            'min_stock' => 6,
            'target_stock' => 15,
            'is_active' => true,
        ]);
        ActivityLog::create([
            'user_id' => $this->ownerUser->id,
            'action' => 'LOGIN',
            'entity_type' => 'User',
            'entity_id' => $this->ownerUser->id,
            'description' => 'Owner logged in',
        ]);
        Order::create([
            'platform_id' => $platform->id,
            'created_by' => $this->adminUser->id,
            'platform_order_no' => 'TKP-001',
            'customer_name' => 'Sari',
            'order_date' => now()->toDateString(),
            'status' => Order::STATUS_NEW,
            'total_amount' => 500000,
        ]);

        $this->withoutVite()
            ->actingAs($this->ownerUser)
            ->get(route('owner.master-data'))
            ->assertOk()
            ->assertViewHas('initialData');

        $this->withoutVite()
            ->actingAs($this->ownerUser)
            ->get(route('owner.activity-log'))
            ->assertOk()
            ->assertViewHas('initialData');

        $this->withoutVite()
            ->actingAs($this->ownerUser)
            ->get(route('owner.user-management'))
            ->assertOk()
            ->assertViewHas('initialData');

        $this->withoutVite()
            ->actingAs($this->ownerUser)
            ->get(route('owner.sales-report'))
            ->assertOk()
            ->assertViewHas('initialTransactions');

        $this->withoutVite()
            ->actingAs($this->productionUser)
            ->get(route('produksi.planning.index'))
            ->assertOk()
            ->assertViewHasAll(['initialProducts', 'initialRequests']);

        $this->withoutVite()
            ->actingAs($this->productionUser)
            ->get(route('produksi.history.index'))
            ->assertOk()
            ->assertViewHas('initialLogs');
    }

    public function test_cached_auth_provider_and_auto_invalidation_eliminate_repeat_queries_and_refresh_on_write(): void
    {
        $passwordUser = User::factory()->create([
            'role_id' => $this->adminRole->id,
            'email' => 'admin-cache@example.test',
            'password' => Hash::make('secret123'),
            'is_active' => true,
        ]);
        Category::create(['name' => 'Meja Awal']);

        $this->post(route('login.process'), [
            'email' => 'admin-cache@example.test',
            'password' => 'secret123',
        ])->assertRedirect(route('dashboard'));

        // Warm user + categories cache
        $this->withoutVite()->get(route('admin.categories.index'))->assertOk()->assertSee('Meja Awal');

        DB::enableQueryLog();
        DB::flushQueryLog();

        // Kunjungan berulang lewat session auth harus 0 SQL query (tanpa query users, roles, maupun categories)
        $this->withoutVite()->get(route('admin.categories.index'))->assertOk()->assertSee('Meja Awal');
        $this->assertCount(0, DB::getQueryLog());

        // Mutasi lewat POST harus langsung menginvalidasi cache secara otomatis
        $this->post(route('admin.categories.store'), [
            'name' => 'Lemari Baru',
        ])->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('success');

        $this->withoutVite()->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee('Meja Awal')
            ->assertSee('LEMARI BARU');

        // Menonaktifkan user langsung menginvalidasi auth cache
        $passwordUser->update(['is_active' => false]);
        $this->post(route('logout'))->assertRedirect(route('login'));
        $this->post(route('login.process'), [
            'email' => 'admin-cache@example.test',
            'password' => 'secret123',
        ])->assertSessionHasErrors('email');
    }

    public function test_cold_and_warm_queries_for_admin_dashboard_inventory_orders_and_master_data(): void
    {
        $category = Category::create(['name' => 'Bangku']);
        $platform = Platform::create(['name' => 'TikTok']);
        $group = ProductGroup::create([
            'code' => 'GRP-BK',
            'name' => 'Bangku Kayu',
            'category_id' => $category->id,
            'production_method' => 'MTS',
            'price' => 110000,
            'is_active' => true,
        ]);
        $product = Product::create([
            'group_id' => $group->id,
            'sku' => 'SKU-BK-1',
            'variant_name' => 'Natural',
            'current_stock' => 2,
            'min_stock' => 10,
            'target_stock' => 20,
            'is_active' => true,
        ]);
        $material = RawMaterial::create([
            'code' => 'RM-KY',
            'name' => 'Kayu Jati',
            'unit' => 'pcs',
            'material_type' => 'NON_SHEET',
            'current_stock' => 1,
            'safety_stock' => 5,
            'target_stock' => 20,
            'reorder_point' => 8,
            'is_active' => true,
        ]);
        ProductMaterial::create([
            'group_id' => $group->id,
            'raw_material_id' => $material->id,
            'usage_method' => 'UNIT',
            'piece_count' => 1,
            'waste_percent' => 0,
            'qty_per_unit' => 1,
        ]);
        $supplier = Supplier::create(['name' => 'CV Jati', 'is_active' => true]);
        SupplierMaterial::create([
            'supplier_id' => $supplier->id,
            'raw_material_id' => $material->id,
            'unit_price' => 50000,
            'lead_time_days' => 2,
            'min_order_qty' => 1,
        ]);
        $po = PurchaseOrder::create([
            'supplier_id' => $supplier->id,
            'created_by' => $this->adminUser->id,
            'po_no' => 'PO-2026-888',
            'trigger_type' => 'MANUAL',
            'status' => PurchaseOrder::STATUS_ORDERED,
        ]);
        PurchaseOrderItem::create([
            'purchase_order_id' => $po->id,
            'raw_material_id' => $material->id,
            'qty_ordered' => 5,
            'unit_price' => 50000,
        ]);
        $order = Order::create([
            'platform_id' => $platform->id,
            'created_by' => $this->adminUser->id,
            'platform_order_no' => 'TT-001',
            'customer_name' => 'Andi',
            'order_date' => now()->subDay()->toDateString(),
            'status' => Order::STATUS_NEW,
            'total_amount' => 220000,
        ]);
        ProductStockMovement::create([
            'product_id' => $product->id,
            'created_by' => $this->adminUser->id,
            'movement_type' => 'IN',
            'qty' => 2,
            'qty_before' => 0,
            'qty_after' => 2,
        ]);
        RawMaterialMovement::create([
            'raw_material_id' => $material->id,
            'created_by' => $this->adminUser->id,
            'movement_type' => 'IN',
            'qty' => 1,
            'qty_before' => 0,
            'qty_after' => 1,
        ]);
        ActivityLog::create([
            'user_id' => $this->adminUser->id,
            'action' => 'create',
            'entity_type' => 'order',
            'entity_id' => $order->id,
            'description' => 'Order baru dibuat',
        ]);

        Cache::flush();
        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->withoutVite()->actingAs($this->adminUser)->get(route('admin.dashboard'))->assertOk()->assertSee('TT-001');
        $this->assertLessThanOrEqual(7, count(DB::getQueryLog()));

        DB::flushQueryLog();
        $this->withoutVite()->actingAs($this->adminUser)->get(route('admin.dashboard'))->assertOk();
        $this->assertCount(0, DB::getQueryLog());

        Cache::flush();
        DB::flushQueryLog();
        $this->withoutVite()->actingAs($this->adminUser)->get(route('admin.inventory.index'))->assertOk()->assertSee('SKU-BK-1');
        $this->assertLessThanOrEqual(7, count(DB::getQueryLog()));

        DB::flushQueryLog();
        $this->withoutVite()->actingAs($this->adminUser)->get(route('admin.inventory.index'))->assertOk();
        $this->assertCount(0, DB::getQueryLog());

        Cache::flush();
        DB::flushQueryLog();
        $this->withoutVite()->actingAs($this->adminUser)->get(route('admin.orders.index'))->assertOk()->assertSee('TT-001');
        $this->assertLessThanOrEqual(8, count(DB::getQueryLog()));

        DB::flushQueryLog();
        $this->withoutVite()->actingAs($this->adminUser)->get(route('admin.orders.index'))->assertOk();
        $this->assertCount(0, DB::getQueryLog());

        Cache::flush();
        DB::flushQueryLog();
        $masterRes = $this->actingAs($this->ownerUser)->getJson(route('owner.master-data.data'))->assertOk();
        $this->assertLessThanOrEqual(8, count(DB::getQueryLog()));
        $this->assertSame(1, $masterRes->json('summary.products'));
        $this->assertSame(1, $masterRes->json('summary.suppliers'));

        DB::flushQueryLog();
        $this->actingAs($this->ownerUser)->getJson(route('owner.master-data.data'))->assertOk();
        $this->assertCount(0, DB::getQueryLog());
    }

    public function test_cold_and_warm_queries_for_produksi_dashboard_and_history(): void
    {
        $category = Category::create(['name' => 'Lemari']);
        $group = ProductGroup::create([
            'code' => 'GRP-LM',
            'name' => 'Lemari Pakaian',
            'category_id' => $category->id,
            'production_method' => 'MTS',
            'price' => 450000,
            'is_active' => true,
        ]);
        $product = Product::create([
            'group_id' => $group->id,
            'sku' => 'SKU-LM-1',
            'variant_name' => 'Putih',
            'current_stock' => 1,
            'min_stock' => 5,
            'target_stock' => 15,
            'is_active' => true,
        ]);
        $req = ProductionRequest::create([
            'product_id' => $product->id,
            'requested_by' => $this->productionUser->id,
            'request_no' => 'PR-2026-777',
            'source' => 'RESTOCK',
            'qty_requested' => 10,
            'qty_produced' => 4,
            'status' => ProductionRequest::STATUS_IN_PROCESS,
            'started_at' => now(),
        ]);
        ProductionLog::create([
            'production_request_id' => $req->id,
            'recorded_by' => $this->productionUser->id,
            'production_date' => now()->toDateString(),
            'qty_produced' => 4,
        ]);

        Cache::flush();
        DB::enableQueryLog();
        DB::flushQueryLog();

        $dashRes = $this->actingAs($this->productionUser)->getJson(route('produksi.dashboard.data'))->assertOk();
        $this->assertLessThanOrEqual(6, count(DB::getQueryLog()));
        $this->assertSame(1, $dashRes->json('summary.active_queue'));
        $this->assertSame(4, $dashRes->json('summary.produced'));

        DB::flushQueryLog();
        $this->actingAs($this->productionUser)->getJson(route('produksi.dashboard.data'))->assertOk();
        $this->assertCount(0, DB::getQueryLog());

        Cache::flush();
        DB::flushQueryLog();
        $histRes = $this->actingAs($this->productionUser)->getJson(route('produksi.history.data'))->assertOk();
        $this->assertLessThanOrEqual(3, count(DB::getQueryLog()));
        $this->assertCount(2, $histRes->json());

        DB::flushQueryLog();
        $this->actingAs($this->productionUser)->getJson(route('produksi.history.data'))->assertOk();
        $this->assertCount(0, DB::getQueryLog());
    }

    public function test_file_cache_store_hydrates_all_cached_pages_and_auth_without_incomplete_classes(): void
    {
        $tempCacheDir = storage_path('framework/testing/file_cache_'.uniqid());
        if (! is_dir($tempCacheDir)) {
            mkdir($tempCacheDir, 0777, true);
        }

        config([
            'cache.default' => 'file',
            'cache.stores.file.path' => $tempCacheDir,
            'cache.stores.file.lock_path' => $tempCacheDir,
            'cache.serializable_classes' => false,
        ]);
        Cache::purge('file');

        try {
            $category = Category::create(['name' => 'Kursi File']);
            $platform = Platform::create(['name' => 'Shopee']);
            $group = ProductGroup::create([
                'code' => 'GRP-FC',
                'name' => 'Kursi File Test',
                'category_id' => $category->id,
                'production_method' => 'MTS',
                'price' => 150000,
                'is_active' => true,
            ]);
            $product = Product::create([
                'group_id' => $group->id,
                'sku' => 'SKU-FC-1',
                'variant_name' => 'Hitam',
                'current_stock' => 2,
                'min_stock' => 5,
                'target_stock' => 20,
                'is_active' => true,
            ]);
            $material = RawMaterial::create([
                'code' => 'RM-FC',
                'name' => 'Kain',
                'unit' => 'pcs',
                'material_type' => 'NON_SHEET',
                'current_stock' => 1,
                'safety_stock' => 4,
                'target_stock' => 12,
                'reorder_point' => 6,
                'is_active' => true,
            ]);
            ProductMaterial::create([
                'group_id' => $group->id,
                'raw_material_id' => $material->id,
                'usage_method' => 'UNIT',
                'piece_count' => 1,
                'waste_percent' => 0,
                'qty_per_unit' => 1,
            ]);
            $supplier = Supplier::create(['name' => 'Supplier File', 'is_active' => true]);
            SupplierMaterial::create([
                'supplier_id' => $supplier->id,
                'raw_material_id' => $material->id,
                'unit_price' => 45000,
                'lead_time_days' => 2,
                'min_order_qty' => 1,
            ]);
            $po = PurchaseOrder::create([
                'supplier_id' => $supplier->id,
                'created_by' => $this->adminUser->id,
                'po_no' => 'PO-FC-001',
                'trigger_type' => 'MANUAL',
                'status' => PurchaseOrder::STATUS_ORDERED,
            ]);
            PurchaseOrderItem::create([
                'purchase_order_id' => $po->id,
                'raw_material_id' => $material->id,
                'qty_ordered' => 4,
                'unit_price' => 45000,
            ]);
            $order = Order::create([
                'platform_id' => $platform->id,
                'created_by' => $this->adminUser->id,
                'platform_order_no' => 'SHP-FC-1',
                'customer_name' => 'Rina',
                'order_date' => now()->subDay()->toDateString(),
                'status' => Order::STATUS_NEW,
                'total_amount' => 150000,
            ]);
            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $product->id,
                'sku_snapshot' => 'SKU-FC-1',
                'product_name_snapshot' => 'Kursi File Test - Hitam',
                'qty' => 1,
                'unit_price' => 150000,
                'subtotal' => 150000,
                'production_method' => 'MTS',
            ]);
            ProductStockMovement::create([
                'product_id' => $product->id,
                'created_by' => $this->adminUser->id,
                'movement_type' => 'IN',
                'qty' => 2,
                'qty_before' => 0,
                'qty_after' => 2,
            ]);
            RawMaterialMovement::create([
                'raw_material_id' => $material->id,
                'created_by' => $this->adminUser->id,
                'movement_type' => 'IN',
                'qty' => 1,
                'qty_before' => 0,
                'qty_after' => 1,
            ]);
            ActivityLog::create([
                'user_id' => $this->adminUser->id,
                'action' => 'create',
                'entity_type' => 'order',
                'entity_id' => $order->id,
                'description' => 'File cache log',
            ]);

            $provider = auth()->guard('web')->getProvider();
            $this->assertNotNull($provider->retrieveById($this->adminUser->id));
            $warmUser = $provider->retrieveById($this->adminUser->id);
            $this->assertSame('admin', $warmUser?->role?->name);

            $routes = [
                [$this->adminUser, 'admin.dashboard'],
                [$this->adminUser, 'admin.products.index'],
                [$this->adminUser, 'admin.categories.index'],
                [$this->adminUser, 'admin.materials.index'],
                [$this->adminUser, 'admin.inventory.index'],
                [$this->adminUser, 'admin.orders.index'],
                [$this->adminUser, 'admin.procurement.index'],
                [$this->adminUser, 'admin.procurement.suppliers'],
                [$this->adminUser, 'admin.procurement.shortage'],
                [$this->adminUser, 'admin.activity-logs.index'],
                [$this->ownerUser, 'owner.dashboard'],
                [$this->ownerUser, 'owner.master-data'],
                [$this->ownerUser, 'owner.activity-log'],
                [$this->ownerUser, 'owner.user-management'],
                [$this->ownerUser, 'owner.sales-report'],
                [$this->productionUser, 'produksi.dashboard'],
                [$this->productionUser, 'produksi.queue.index'],
                [$this->productionUser, 'produksi.planning.index'],
                [$this->productionUser, 'produksi.history.index'],
            ];

            // Warm run + second hit (unserializing from FileStore with serializable_classes=false)
            foreach ($routes as [$actor, $routeName]) {
                $this->withoutVite()->actingAs($actor)->get(route($routeName))->assertOk();
            }

            DB::enableQueryLog();
            DB::flushQueryLog();
            foreach ($routes as [$actor, $routeName]) {
                $this->withoutVite()->actingAs($actor)->get(route($routeName))->assertOk();
            }
            $this->assertCount(0, DB::getQueryLog());
        } finally {
            Cache::flush();
            Cache::purge('file');
            foreach (glob($tempCacheDir.'/*/*/*') ?: [] as $file) {
                @unlink($file);
            }
            foreach (glob($tempCacheDir.'/*/*') ?: [] as $dir) {
                @is_dir($dir) ? @rmdir($dir) : @unlink($dir);
            }
            foreach (glob($tempCacheDir.'/*') ?: [] as $dir) {
                @is_dir($dir) ? @rmdir($dir) : @unlink($dir);
            }
            @rmdir($tempCacheDir);
        }
    }

    public function test_layouts_and_pages_include_rebant_popup_and_buffering_ui_without_native_dialogs(): void
    {
        $category = Category::create(['name' => 'Box']);
        $platform = Platform::create(['name' => 'Shopee']);
        $group = ProductGroup::create([
            'code' => 'PG-UI',
            'name' => 'Box UI',
            'category_id' => $category->id,
            'production_method' => 'MTO',
            'price' => 30000,
            'is_active' => true,
        ]);
        $product = Product::create([
            'group_id' => $group->id,
            'sku' => 'PG-UI-01',
            'variant_name' => 'Default',
            'current_stock' => 5,
            'is_active' => true,
        ]);
        $order = Order::create([
            'platform_id' => $platform->id,
            'created_by' => $this->adminUser->id,
            'platform_order_no' => 'ORD-UI-01',
            'order_date' => '2026-12-01',
            'customer_name' => 'Customer UI',
            'status' => Order::STATUS_READY_TO_PACK,
            'total_amount' => 30000,
        ]);

        // Login page includes REBANT buffering overlay
        $this->withoutVite()
            ->get(route('login'))
            ->assertOk()
            ->assertSee('id="loginTopProgress"', false)
            ->assertSee('id="loginLoaderOverlay"', false)
            ->assertSee('Memverifikasi akun...')
            ->assertSee('rebant-logo.png');

        // Shared layouts & views include global REBANT buffering & custom dialog without native confirm/alert
        $viewRoutes = [
            [$this->adminUser, route('admin.categories.index')],
            [$this->adminUser, route('admin.materials.index')],
            [$this->adminUser, route('admin.orders.index')],
            [$this->adminUser, route('admin.orders.show', $order)],
            [$this->adminUser, route('admin.procurement.suppliers')],
            [$this->adminUser, route('admin.products.index')],
            [$this->adminUser, route('admin.products.bom', $group->code)],
            [$this->ownerUser, route('owner.dashboard')],
            [$this->productionUser, route('produksi.queue.index')],
        ];

        foreach ($viewRoutes as [$actor, $url]) {
            $this->withoutVite()
                ->actingAs($actor)
                ->get($url)
                ->assertOk()
                ->assertSee('id="uiLoaderOverlay"', false)
                ->assertSee('class="ui-loader-orbit"', false)
                ->assertSee('id="uiDialogOverlay"', false)
                ->assertSee('rebant-logo.png')
                ->assertDontSee('id="uiTopProgress"', false)
                ->assertDontSee('class="ui-loader-card"', false)
                ->assertDontSee('class="ui-loader-brand"', false)
                ->assertDontSee('onsubmit="return confirm', false)
                ->assertDontSee('window.confirm(');
        }

        // Order complete forms use declarative data-confirm attribute
        $this->withoutVite()
            ->actingAs($this->adminUser)
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('data-confirm="Tandai order ORD-UI-01 sebagai selesai?"', false);

        // Business Owner layout has working POST logout form (not dead ownerLogoutForm link)
        $this->withoutVite()
            ->actingAs($this->ownerUser)
            ->get(route('owner.dashboard'))
            ->assertOk()
            ->assertSee('action="'.route('logout').'"', false)
            ->assertDontSee('ownerLogoutForm');

        $this->actingAs($this->ownerUser)
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_owner_dashboard_metrics_growth_and_chart_card_layout_are_accurate(): void
    {
        $category = Category::create(['name' => 'Frame']);
        $shopee = Platform::create(['name' => 'Shopee']);
        $tiktok = Platform::create(['name' => 'TikTok Shop']);

        $group = ProductGroup::create([
            'code' => 'FRM-01',
            'name' => 'Frame Kayu',
            'category_id' => $category->id,
            'production_method' => 'MTS',
            'price' => 50000,
            'is_active' => true,
        ]);

        $product = Product::create([
            'group_id' => $group->id,
            'sku' => 'FRM-01-V1',
            'variant_name' => 'Natural',
            'current_stock' => 2,
            'min_stock' => 5,
            'is_active' => true,
        ]);

        RawMaterial::create([
            'code' => 'MAT-01',
            'name' => 'Kayu',
            'unit' => 'lembar',
            'material_type' => 'SHEET',
            'sheet_length_cm' => 100,
            'sheet_width_cm' => 100,
            'current_stock' => 3,
            'safety_stock' => 5,
            'target_stock' => 10,
            'is_active' => true,
        ]);

        // Periode sebelumnya: 2 pcs, Rp 100.000, 1 order
        $prevOrder = Order::create([
            'platform_id' => $shopee->id,
            'created_by' => $this->adminUser->id,
            'platform_order_no' => 'ORD-PREV-1',
            'order_date' => '2026-10-20',
            'customer_name' => 'Prev Cust',
            'status' => Order::STATUS_COMPLETED,
            'total_amount' => 100000,
        ]);
        OrderItem::create([
            'order_id' => $prevOrder->id,
            'product_id' => $product->id,
            'sku_snapshot' => $product->sku,
            'product_name_snapshot' => $group->name,
            'qty' => 2,
            'unit_price' => 50000,
            'subtotal' => 100000,
            'production_method' => 'MTS',
        ]);

        // Periode aktif (2026-11-06..2026-12-05): 5 pcs, Rp 250.000, 2 order (Shopee + TikTok)
        $currShopee = Order::create([
            'platform_id' => $shopee->id,
            'created_by' => $this->adminUser->id,
            'platform_order_no' => 'ORD-CURR-1',
            'order_date' => '2026-11-20',
            'customer_name' => 'Curr Shopee',
            'status' => Order::STATUS_COMPLETED,
            'total_amount' => 150000,
        ]);
        OrderItem::create([
            'order_id' => $currShopee->id,
            'product_id' => $product->id,
            'sku_snapshot' => $product->sku,
            'product_name_snapshot' => $group->name,
            'qty' => 3,
            'unit_price' => 50000,
            'subtotal' => 150000,
            'production_method' => 'MTS',
        ]);

        $currTiktok = Order::create([
            'platform_id' => $tiktok->id,
            'created_by' => $this->adminUser->id,
            'platform_order_no' => 'ORD-CURR-2',
            'order_date' => '2026-11-25',
            'customer_name' => 'Curr TikTok',
            'status' => Order::STATUS_READY_TO_PACK,
            'total_amount' => 100000,
        ]);
        OrderItem::create([
            'order_id' => $currTiktok->id,
            'product_id' => $product->id,
            'sku_snapshot' => $product->sku,
            'product_name_snapshot' => $group->name,
            'qty' => 2,
            'unit_price' => 50000,
            'subtotal' => 100000,
            'production_method' => 'MTS',
        ]);

        $response = $this->withoutVite()
            ->actingAs($this->ownerUser)
            ->get(route('owner.dashboard', [
                'start' => '2026-11-06',
                'end' => '2026-12-05',
            ]));

        $response->assertOk()
            ->assertSee('class="owner-card owner-chart-card"', false)
            ->assertSee('ResizeObserver')
            ->assertSee(route('owner.sales-report'), false)
            ->assertSee(route('owner.master-data'), false)
            ->assertViewHas('totalQty', 5)
            ->assertViewHas('qtyGrowth', 150.0)
            ->assertViewHas('totalSales', 250000.0)
            ->assertViewHas('salesGrowth', 150.0)
            ->assertViewHas('totalOrders', 2)
            ->assertViewHas('orderGrowth', 100.0)
            ->assertViewHas('lowStockCount', 1)
            ->assertViewHas('lowMaterialCount', 1);

        $chartData = $response->viewData('initialChartData');
        $chartSum = collect($chartData['series'])->sum(fn (array $s): float => array_sum($s['values']));
        $this->assertSame(250000.0, $chartSum);
    }
}
