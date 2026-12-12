<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HppAdditionalCost extends Model
{
    use HasFactory;

    protected $fillable = [
        'hpp_revision_id',
        'name',
        'percentage',
        'notes',
        'applies_to_all',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'percentage' => 'float',
            'applies_to_all' => 'boolean',
        ];
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(HppRevision::class, 'hpp_revision_id');
    }
}
