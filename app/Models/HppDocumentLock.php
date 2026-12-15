<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HppDocumentLock extends Model
{
    use HasFactory;

    protected $fillable = [
        'hpp_document_id',
        'locked_by_user_id',
        'locked_at',
        'last_heartbeat_at',
        'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'hpp_document_id' => 'integer',
            'locked_by_user_id' => 'integer',
            'locked_at' => 'datetime',
            'last_heartbeat_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(HppDocument::class, 'hpp_document_id');
    }

    public function lockedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by_user_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
