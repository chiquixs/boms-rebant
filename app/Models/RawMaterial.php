<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RawMaterial extends Model
{
    public const CONTINUOUS_UNITS = ['ml', 'lt', 'kg', 'gr', 'mm', 'cm', 'm'];

    protected $fillable = [
        'code',
        'name',
        'unit',
        'material_type',
        'sheet_length_cm',
        'sheet_width_cm',
        'current_stock',
        'opened_stock',
        'safety_stock',
        'target_stock',
        'avg_daily_usage',
        'reorder_point',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function getHasSheetSizeAttribute(): bool
    {
        return $this->sheet_length_cm > 0 && $this->sheet_width_cm > 0;
    }

    // Tambahan: dipakai view & controller halaman Bahan Mentah
    public function isSheet(): bool
    {
        return $this->material_type === 'SHEET';
    }

    public function allowsDecimalUsage(?ProductMaterial $bom = null): bool
    {
        $normalizedUnit = strtolower(trim((string) ($this->unit ?? '-')));

        if (in_array($normalizedUnit, self::CONTINUOUS_UNITS, true) || $this->isSheet()) {
            return true;
        }

        if ($bom === null) {
            return false;
        }

        if ($bom->usage_method === 'AREA') {
            return true;
        }

        $qtyPerUnit = (float) $bom->qty_per_unit;

        return abs($qtyPerUnit - round($qtyPerUnit)) > 0.000001;
    }

    public function movements(): HasMany
    {
        return $this->hasMany(RawMaterialMovement::class);
    }

    public function remnants(): HasMany
    {
        return $this->hasMany(RawMaterialRemnant::class)
            ->where('remaining_qty', '>', 0)
            ->orderBy('remaining_qty')
            ->orderBy('id');
    }
}
