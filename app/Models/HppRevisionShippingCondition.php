<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HppRevisionShippingCondition extends Model
{
    use HasFactory;

    protected $fillable = [
        'hpp_revision_id',
        'hpp_shipping_condition_id',
        'code_key',
        'name',
        'selected_logistics_options',
        'formula_label',
        'extra_fee',
        'unit_divisor',
        'unit_label',
        'logistics_subtotal',
        'logistics_hpp1_per_unit',
        'sort_order',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'selected_logistics_options' => 'array',
            'extra_fee' => 'float',
            'unit_divisor' => 'float',
            'logistics_subtotal' => 'float',
            'logistics_hpp1_per_unit' => 'float',
            'sort_order' => 'integer',
        ];
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(HppRevision::class, 'hpp_revision_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(HppShippingCondition::class, 'hpp_shipping_condition_id');
    }
}
