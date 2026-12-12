<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HppProject extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'default_location',
        'default_loading_origin',
        'next_sequence',
        'created_by',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'next_sequence' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(HppDocument::class);
    }

    public function shippingConditions(): HasMany
    {
        return $this->hasMany(HppShippingCondition::class)->orderBy('sort_order');
    }
}
