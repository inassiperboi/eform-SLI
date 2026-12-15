<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HppDocumentVersionDetail extends Model
{
    use HasFactory;

    protected $fillable = [
        'hpp_document_version_id',
        'section_name',
        'field_label',
        'change_type',
        'old_value',
        'new_value',
    ];

    protected function casts(): array
    {
        return [
            'hpp_document_version_id' => 'integer',
        ];
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(HppDocumentVersion::class, 'hpp_document_version_id');
    }
}
