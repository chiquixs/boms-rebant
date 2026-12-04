<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RawMaterialRemnant extends Model
{
    protected $fillable = [
        'raw_material_id',
        'remaining_qty',
        'production_log_material_id',
    ];

    protected function casts(): array
    {
        return [
            'remaining_qty' => 'decimal:3',
        ];
    }

    public function rawMaterial(): BelongsTo
    {
        return $this->belongsTo(RawMaterial::class);
    }

    public function sourceLogMaterial(): BelongsTo
    {
        return $this->belongsTo(ProductionLogMaterial::class, 'production_log_material_id');
    }
}
