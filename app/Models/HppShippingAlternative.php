<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HppShippingAlternative extends Model
{
    use HasFactory;

    protected $fillable = [
        'hpp_revision_id',
        'hpp_material_item_id',
        'hpp_revision_shipping_condition_id',
        'material_option_number',
        'condition_code_key',
        'material_name',
        'material_price_condition',
        'shipping_condition_name',
        'so_destination',
        'material_unit_price',
        'logistics_unit_price',
        'subtotal_hpp1',
        'additional_cost_percent',
        'material_additional_cost_percent',
        'material_additional_cost_amount',
        'logistics_additional_cost_percent',
        'logistics_additional_cost_amount',
        'additional_cost_amount',
        'raw_total_hpp1',
        'total_hpp1',
        'unit',
        'tax_note',
        'marketing_note',
        'is_selected_for_final',
        'is_manual_composition',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'material_option_number' => 'integer',
            'material_unit_price' => 'float',
            'logistics_unit_price' => 'float',
            'subtotal_hpp1' => 'float',
            'additional_cost_percent' => 'float',
            'material_additional_cost_percent' => 'float',
            'material_additional_cost_amount' => 'float',
            'logistics_additional_cost_percent' => 'float',
            'logistics_additional_cost_amount' => 'float',
            'additional_cost_amount' => 'float',
            'raw_total_hpp1' => 'float',
            'total_hpp1' => 'float',
            'is_selected_for_final' => 'boolean',
            'is_manual_composition' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(HppRevision::class, 'hpp_revision_id');
    }
}
