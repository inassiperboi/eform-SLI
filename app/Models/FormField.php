<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormField extends Model
{
    use HasFactory;

    protected $fillable = [
        'form_type_id',
        'label',
        'name',
        'type',
        'placeholder',
        'default_value',
        'is_required',
        'options',
        'validation_rules',
        'column_width',
        'section_name',
        'order_index',
        'is_visible',
        'scope_division',
        'scope_department',
        'repeater_columns',
        'help_text',
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'is_visible' => 'boolean',
            'scope_division' => 'boolean',
            'scope_department' => 'boolean',
            'options' => 'array',
            'repeater_columns' => 'array',
            'order_index' => 'integer',
        ];
    }

    public function formType(): BelongsTo
    {
        return $this->belongsTo(FormType::class);
    }
}
