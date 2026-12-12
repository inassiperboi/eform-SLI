<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HppCalculationDetail extends Model
{
    use HasFactory;

    protected $fillable = [
        'hpp_revision_id',
        'hpp_shipping_alternative_id',
        'component_type',
        'label',
        'formula_expression',
        'base_amount',
        'rate_percent',
        'calculated_amount',
        'rounded_amount',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_amount' => 'float',
            'rate_percent' => 'float',
            'calculated_amount' => 'float',
            'rounded_amount' => 'float',
        ];
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(HppRevision::class, 'hpp_revision_id');
    }

    public function alternative(): BelongsTo
    {
        return $this->belongsTo(HppShippingAlternative::class, 'hpp_shipping_alternative_id');
    }
}
