<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class FormType extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'form_identifier',
        'name',
        'category',
        'description',
        'document_number_prefix',
        'version',
        'is_active',
        'access_roles',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'is_active' => 'boolean',
            'access_roles' => 'array',
        ];
    }

    public function fields(): HasMany
    {
        return $this->hasMany(FormField::class)->orderBy('order_index');
    }

    public function workflow(): HasOne
    {
        return $this->hasOne(ApprovalWorkflow::class);
    }

    public function pdfTemplate(): HasOne
    {
        return $this->hasOne(PdfTemplate::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(FormTypeVersion::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
