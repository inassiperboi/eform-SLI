<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserAnnualLeave extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'year',
        'base_quota',
        'adjustment_days',
        'quota',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'base_quota' => 'integer',
            'adjustment_days' => 'integer',
            'quota' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
