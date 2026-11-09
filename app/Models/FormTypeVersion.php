<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormTypeVersion extends Model
{
    use HasFactory;

    protected $fillable = [
        'form_type_id',
        'version',
        'definition',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'definition' => 'array',
        ];
    }

    public function formType(): BelongsTo
    {
        return $this->belongsTo(FormType::class);
    }
}
