<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HppMaterialItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'hpp_revision_id',
        'hpp_item_id',
        'option_number',
        'item_name',
        'hpp_supplier_id',
        'supplier_name',
        'price',
        'unit',
        'hpp1_unit',
        'conversion_factor',
        'conversion_quantity',
        'hpp1_price',
        'price_condition',
        'so_destination',
        'note',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'hpp_item_id' => 'integer',
            'option_number' => 'integer',
            'price' => 'float',
            'conversion_factor' => 'float',
            'conversion_quantity' => 'float',
            'hpp1_price' => 'float',
            'sort_order' => 'integer',
        ];
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(HppRevision::class, 'hpp_revision_id');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(HppSupplier::class, 'hpp_supplier_id');
    }
}
