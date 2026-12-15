<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HppDocumentVersion extends Model
{
    use HasFactory;

    protected $fillable = [
        'hpp_document_id',
        'hpp_revision_id',
        'version_number',
        'user_id',
        'user_name',
        'action_type',
        'change_summary',
        'snapshot_payload',
        'snapshot_hash',
        'restored_from_version_id',
    ];

    protected function casts(): array
    {
        return [
            'hpp_document_id' => 'integer',
            'hpp_revision_id' => 'integer',
            'version_number' => 'integer',
            'user_id' => 'integer',
            'restored_from_version_id' => 'integer',
            'snapshot_payload' => 'array',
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function details(): HasMany
    {
        return $this->hasMany(HppDocumentVersionDetail::class)->orderBy('id');
    }
}
