<?php

namespace Tests\Support;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Platform;
use App\Models\Product;
use App\Models\ProductGroup;
use App\Models\ProductionRequest;
use App\Models\ProductMaterial;
use App\Models\RawMaterial;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierMaterial;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class E2eDatabase
{
    public static function buildSchema(): void
    {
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

        Schema::create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        Schema::create('cache', function (Blueprint $table): void {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration');
        });

        Schema::create('cache_locks', function (Blueprint $table): void {
            $table->string('key')->primary();
            $table->string('owner');
            $table->integer('expiration');
        });

        Cache::flush();
    }

    /**
     * Seed dataset E2E dasar (akun 3 role + nonaktif + platform + kategori + bahan + produk + BOM + supplier).
     *
     * @return array<string, mixed>
     */
    public static function seedBaseline(string $password = 'password123'): array
    {
        $adminRole = Role::create(['name' => 'admin']);
        $prodRole = Role::create(['name' => 'produksi']);
        $ownerRole = Role::create(['name' => 'bisnis owner']);

        $hashed = Hash::make($password);

        $admin = User::create([
            'role_id' => $adminRole->id,
            'name' => 'Admin E2E',
            'email' => 'admin@rebant.e2e',
            'password' => $hashed,
            'is_active' => true,
        ]);

        $produksi = User::create([
            'role_id' => $prodRole->id,
            'name' => 'Produksi E2E',
            'email' => 'produksi@rebant.e2e',
            'password' => $hashed,
            'is_active' => true,
        ]);

        $owner = User::create([
            'role_id' => $ownerRole->id,
            'name' => 'Owner E2E',
            'email' => 'owner@rebant.e2e',
            'password' => $hashed,
            'is_active' => true,
        ]);

        $inactive = User::create([
            'role_id' => $adminRole->id,
            'name' => 'Nonaktif E2E',
            'email' => 'inactive@rebant.e2e',
            'password' => $hashed,
            'is_active' => false,
        ]);

        $shopee = Platform::create(['name' => 'Shopee']);
        $tiktok = Platform::create(['name' => 'TikTok Shop']);

        $catWall = Category::create(['name' => 'Hiasan Dinding']);
        $catSign = Category::create(['name' => 'Sign Kayu']);

        // Sheet material cukup stok untuk test remnant terpisah [0.4, 0.4]
        $mdf = RawMaterial::create([
            'code' => 'MDF-E2E',
            'name' => 'MDF 6mm E2E',
            'unit' => 'lembar',
            'material_type' => 'SHEET',
            'sheet_length_cm' => 100,
            'sheet_width_cm' => 100,
            'current_stock' => 3.000,
            'opened_stock' => 0.000,
            'safety_stock' => 5.000,
            'target_stock' => 10.000,
            'is_active' => true,
        ]);

        // Material shortage untuk trigger Laporkan Shortage + PO Receive
        $acrylic = RawMaterial::create([
            'code' => 'ACR-E2E',
            'name' => 'Akrilik Hitam E2E',
            'unit' => 'lembar',
            'material_type' => 'SHEET',
            'sheet_length_cm' => 100,
            'sheet_width_cm' => 100,
            'current_stock' => 0.000,
            'opened_stock' => 0.000,
            'safety_stock' => 5.000,
            'target_stock' => 10.000,
            'is_active' => true,
        ]);

        // Non-sheet discrete (paku) & non-sheet decimal (cat)
        $paku = RawMaterial::create([
            'code' => 'NAIL-E2E',
            'name' => 'Paku Frame E2E',
            'unit' => 'pcs',
            'material_type' => 'NON_SHEET',
            'current_stock' => 100.000,
            'opened_stock' => 0.000,
            'safety_stock' => 20.000,
            'target_stock' => 150.000,
            'is_active' => true,
        ]);

        // Boundary material: stock == safety_stock (50 == 50, tidak boleh masuk Perlu Restock)
        $lem = RawMaterial::create([
            'code' => 'GLUE-E2E',
            'name' => 'Lem Uji Batas',
            'unit' => 'botol',
            'material_type' => 'NON_SHEET',
            'current_stock' => 50.000,
            'opened_stock' => 0.000,
            'safety_stock' => 50.000,
            'target_stock' => 100.000,
            'is_active' => true,
        ]);

        $supplier = Supplier::create([
            'name' => 'Supplier Kayu E2E',
            'email' => 'supplier@rebant.e2e',
            'phone' => '08123456789',
            'address' => 'Malang',
            'is_active' => true,
        ]);

        SupplierMaterial::create([
            'supplier_id' => $supplier->id,
            'raw_material_id' => $acrylic->id,
            'unit_price' => 50000,
            'lead_time_days' => 2,
            'min_order_qty' => 1,
        ]);

        SupplierMaterial::create([
            'supplier_id' => $supplier->id,
            'raw_material_id' => $mdf->id,
            'unit_price' => 35000,
            'lead_time_days' => 2,
            'min_order_qty' => 1,
        ]);

        // Grup MTS: stok ready, stok kurang, dan stok == min_stock boundary
        $mtsGroup = ProductGroup::create([
            'code' => 'MTS-E2E',
            'name' => 'Poster Kayu E2E',
            'category_id' => $catWall->id,
            'production_method' => 'MTS',
            'price' => 50000,
            'is_active' => true,
        ]);

        $mtsReady = Product::create([
            'group_id' => $mtsGroup->id,
            'sku' => 'MTS-READY-1',
            'variant_name' => 'Natural',
            'current_stock' => 10,
            'min_stock' => 5,
            'target_stock' => 20,
            'is_active' => true,
        ]);

        $mtsLow = Product::create([
            'group_id' => $mtsGroup->id,
            'sku' => 'MTS-LOW-1',
            'variant_name' => 'Hitam',
            'current_stock' => 1,
            'min_stock' => 5,
            'target_stock' => 15,
            'is_active' => true,
        ]);

        $mtsBoundary = Product::create([
            'group_id' => $mtsGroup->id,
            'sku' => 'MTS-EQ-1',
            'variant_name' => 'Putih Batas',
            'current_stock' => 30,
            'min_stock' => 30,
            'target_stock' => 40,
            'is_active' => true,
        ]);

        ProductMaterial::create([
            'group_id' => $mtsGroup->id,
            'raw_material_id' => $mdf->id,
            'usage_method' => 'AREA',
            'piece_length_cm' => 60,
            'piece_width_cm' => 100,
            'piece_count' => 1,
            'waste_percent' => 0,
            'qty_per_unit' => 0.600000,
        ]);

        ProductMaterial::create([
            'group_id' => $mtsGroup->id,
            'raw_material_id' => $paku->id,
            'usage_method' => 'FIXED',
            'piece_count' => 2,
            'waste_percent' => 0,
            'qty_per_unit' => 2.000000,
        ]);

        // Grup MTO (menggunakan akrilik kosong -> memicu shortage flow)
        $mtoGroup = ProductGroup::create([
            'code' => 'MTO-E2E',
            'name' => 'Sign Custom MTO E2E',
            'category_id' => $catSign->id,
            'production_method' => 'MTO',
            'price' => 75000,
            'is_active' => true,
        ]);

        $mtoVariant = Product::create([
            'group_id' => $mtoGroup->id,
            'sku' => 'MTO-SIGN-1',
            'variant_name' => 'Custom',
            'current_stock' => 0,
            'min_stock' => null,
            'is_active' => true,
        ]);

        ProductMaterial::create([
            'group_id' => $mtoGroup->id,
            'raw_material_id' => $acrylic->id,
            'usage_method' => 'AREA',
            'piece_length_cm' => 50,
            'piece_width_cm' => 100,
            'piece_count' => 1,
            'waste_percent' => 0,
            'qty_per_unit' => 0.500000,
        ]);

        return compact(
            'admin',
            'produksi',
            'owner',
            'inactive',
            'shopee',
            'tiktok',
            'catWall',
            'catSign',
            'mdf',
            'acrylic',
            'paku',
            'lem',
            'supplier',
            'mtsGroup',
            'mtsReady',
            'mtsLow',
            'mtsBoundary',
            'mtoGroup',
            'mtoVariant'
        );
    }

    /**
     * Seed data analitik Owner: 10 order periode ini vs N order periode lalu + active PR 4/10.
     *
     * @return array<string, mixed>
     */
    public static function seedOwnerAnalytics(
        int $currentOrders = 10,
        int $previousOrders = 8,
        int $prRequested = 10,
        int $prProduced = 4
    ): array {
        $base = static::seedBaseline();

        /** @var User $admin */
        $admin = $base['admin'];
        /** @var User $produksi */
        $produksi = $base['produksi'];
        /** @var Platform $shopee */
        $shopee = $base['shopee'];
        /** @var Platform $tiktok */
        $tiktok = $base['tiktok'];
        /** @var Product $mtsReady */
        $mtsReady = $base['mtsReady'];
        /** @var Product $mtsLow */
        $mtsLow = $base['mtsLow'];

        $curDate = now()->subDays(2);
        for ($i = 1; $i <= $currentOrders; $i++) {
            $platform = $i % 2 === 0 ? $tiktok : $shopee;
            $qty = 2;
            $price = 50000;
            $order = Order::create([
                'platform_id' => $platform->id,
                'created_by' => $admin->id,
                'platform_order_no' => sprintf('ORD-CUR-%03d', $i),
                'customer_name' => 'Pelanggan Cur '.$i,
                'order_date' => $curDate->toDateString(),
                'status' => Order::STATUS_COMPLETED,
                'total_amount' => $qty * $price,
                'ready_at' => $curDate,
                'completed_at' => $curDate,
            ]);
            Order::where('id', $order->id)->update(['created_at' => $curDate, 'updated_at' => $curDate]);

            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $mtsReady->id,
                'sku_snapshot' => $mtsReady->sku,
                'product_name_snapshot' => 'Poster Kayu E2E - Natural',
                'qty' => $qty,
                'unit_price' => $price,
                'subtotal' => $qty * $price,
                'production_method' => 'MTS',
            ]);
        }

        $prevDate = now()->subDays(35);
        for ($i = 1; $i <= $previousOrders; $i++) {
            $platform = $i % 2 === 0 ? $tiktok : $shopee;
            $qty = 2;
            $price = 50000;
            $order = Order::create([
                'platform_id' => $platform->id,
                'created_by' => $admin->id,
                'platform_order_no' => sprintf('ORD-PREV-%03d', $i),
                'customer_name' => 'Pelanggan Prev '.$i,
                'order_date' => $prevDate->toDateString(),
                'status' => Order::STATUS_COMPLETED,
                'total_amount' => $qty * $price,
                'ready_at' => $prevDate,
                'completed_at' => $prevDate,
            ]);
            Order::where('id', $order->id)->update(['created_at' => $prevDate, 'updated_at' => $prevDate]);

            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $mtsReady->id,
                'sku_snapshot' => $mtsReady->sku,
                'product_name_snapshot' => 'Poster Kayu E2E - Natural',
                'qty' => $qty,
                'unit_price' => $price,
                'subtotal' => $qty * $price,
                'production_method' => 'MTS',
            ]);
        }

        if ($prRequested > 0) {
            ProductionRequest::create([
                'product_id' => $mtsLow->id,
                'order_item_id' => null,
                'requested_by' => $produksi->id,
                'request_no' => 'PR-E2E-PROG1',
                'source' => 'RESTOCK',
                'qty_requested' => $prRequested,
                'qty_produced' => $prProduced,
                'status' => 'IN_PROCESS',
                'started_at' => now()->subHours(2),
            ]);
        }

        return $base;
    }
}
