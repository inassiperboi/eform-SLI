<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HppDocumentContributor extends Model
{
    use HasFactory;

    public const ROLE_EDITOR = 'editor';
    public const ROLE_VIEWER = 'viewer';

    protected $fillable = [
        'hpp_document_id',
        'user_id',
        'role',
        'added_by',
    ];

    protected function casts(): array
    {
        return [
            'hpp_document_id' => 'integer',
            'user_id' => 'integer',
            'added_by' => 'integer',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(HppDocument::class, 'hpp_document_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function isEditor(): bool
    {
        return $this->role === self::ROLE_EDITOR;
    }
}
