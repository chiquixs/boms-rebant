<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('raw_materials', function (Blueprint $table): void {
            $table->decimal('opened_stock', 12, 3)->default(0)->after('current_stock');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE raw_materials ADD CONSTRAINT raw_materials_opened_stock_non_negative CHECK (opened_stock >= 0)');
        }

        Schema::create('raw_material_remnants', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('raw_material_id')->constrained('raw_materials')->cascadeOnDelete();
            $table->decimal('remaining_qty', 12, 3);
            $table->foreignId('production_log_material_id')->nullable()->constrained('production_log_materials')->nullOnDelete();
            $table->timestamps();

            $table->index(['raw_material_id', 'remaining_qty'], 'raw_material_remnants_material_qty_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE raw_material_remnants ADD CONSTRAINT raw_material_remnants_qty_positive CHECK (remaining_qty > 0)');
        }

        // Bila ada bahan SHEET lama yang terlanjur memiliki pecahan di current_stock, pisahkan pecahannya ke opened_stock + 1 remnant.
        $sheets = DB::table('raw_materials')
            ->where('material_type', 'SHEET')
            ->get(['id', 'current_stock']);

        $now = now();
        foreach ($sheets as $sheet) {
            $stock = round((float) $sheet->current_stock, 3);
            $whole = (int) floor($stock + 0.000001);
            $fraction = round($stock - $whole, 3);

            if ($fraction > 0) {
                DB::table('raw_materials')
                    ->where('id', $sheet->id)
                    ->update([
                        'current_stock' => $whole,
                        'opened_stock' => $fraction,
                        'updated_at' => $now,
                    ]);

                DB::table('raw_material_remnants')->insert([
                    'raw_material_id' => $sheet->id,
                    'remaining_qty' => $fraction,
                    'production_log_material_id' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('raw_material_remnants');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE raw_materials DROP CONSTRAINT IF EXISTS raw_materials_opened_stock_non_negative');
        }

        Schema::table('raw_materials', function (Blueprint $table): void {
            $table->dropColumn('opened_stock');
        });
    }
};
