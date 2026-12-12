<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HppApprovalHistory extends Model
{
    use HasFactory;

    protected $fillable = [
        'hpp_document_id',
        'hpp_revision_id',
        'hpp_signer_id',
        'actor_user_id',
        'actor_name',
        'actor_position',
        'signer_group',
        'action',
        'from_status',
        'to_status',
        'notes',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(HppDocument::class, 'hpp_document_id');
    }

    public function revision(): BelongsTo
    {
        return $this->belongsTo(HppRevision::class, 'hpp_revision_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
