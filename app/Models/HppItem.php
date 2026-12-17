<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Schema;

class HppItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'category',
        'description',
        'default_unit_id',
        'standard_unit',
        'is_active',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'default_unit_id' => 'integer',
            'is_active' => 'boolean',
            'created_by' => 'integer',
        ];
    }

    public function defaultUnit(): BelongsTo
    {
        return $this->belongsTo(HppUnit::class, 'default_unit_id');
    }

    public function units(): BelongsToMany
    {
        return $this->belongsToMany(HppUnit::class, 'hpp_item_units', 'hpp_item_id', 'hpp_unit_id')
            ->withPivot('is_default')
            ->withTimestamps();
    }

    /**
     * Collect distinct uppercase unit codes configured for this Master Item.
     *
     * @return array<int, string>
     */
    public function availableUnitCodes(): array
    {
        $codes = [];

        if (!empty($this->standard_unit)) {
            $codes[] = strtoupper(trim((string) $this->standard_unit));
        }
        if ($this->defaultUnit?->code) {
            $codes[] = strtoupper(trim((string) $this->defaultUnit->code));
        }

        $units = collect();
        if ($this->relationLoaded('units')) {
            $units = $this->units;
        } elseif (Schema::hasTable('hpp_item_units')) {
            $units = $this->units()->get();
        }
        foreach ($units as $u) {
            if (!empty($u->code)) {
                $codes[] = strtoupper(trim((string) $u->code));
            }
        }

        return array_values(array_unique(array_filter($codes)));
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
