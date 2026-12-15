<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HppLogisticsItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'hpp_revision_id',
        'hpp_item_id',
        'option_number',
        'item_name',
        'hpp_supplier_id',
        'supplier_name',
        'offer_date',
        'offer_month',
        'price',
        'price_unit',
        'qty_factor',
        'conversion_quantity',
        'hpp1_amount',
        'hpp1_unit',
        'price_condition',
        'tax_inclusion',
        'additional_note',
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
            'offer_date' => 'date',
            'price' => 'float',
            'qty_factor' => 'float',
            'conversion_quantity' => 'float',
            'hpp1_amount' => 'float',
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
