<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HppRevision extends Model
{
    use HasFactory;

    protected $fillable = [
        'hpp_document_id',
        'revision_number',
        'document_number',
        'parent_revision_id',
        'status',
        'document_date',
        'hpp_customer_id',
        'customer_name',
        'project_name',
        'project_location',
        'loading_origin',
        'hpp_item_id',
        'item_name',
        'quantity',
        'hpp_unit_id',
        'unit',
        'header_note',
        'logistics_section_label',
        'material_section_title',
        'additional_cost_percent',
        'material_additional_cost_percent',
        'logistics_additional_cost_percent',
        'additional_cost_label',
        'tax_note',
        'roundup_digits',
        'valid_from',
        'valid_until',
        'validity_note',
        'approval_mode',
        'revision_summary',
        'previewed_at',
        'submitted_at',
        'submitted_by',
        'approved_at',
        'archived_pdf_path',
        'archived_pdf_hash',
        'created_by',
        'created_by_user_id',
        'updated_by_user_id',
        'represented_employee_id',
        'delegation_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'revision_number' => 'integer',
            'parent_revision_id' => 'integer',
            'hpp_item_id' => 'integer',
            'hpp_unit_id' => 'integer',
            'created_by' => 'integer',
            'created_by_user_id' => 'integer',
            'updated_by_user_id' => 'integer',
            'represented_employee_id' => 'integer',
            'delegation_id' => 'integer',
            'document_date' => 'date',
            'valid_from' => 'date',
            'valid_until' => 'date',
            'quantity' => 'float',
            'additional_cost_percent' => 'float',
            'material_additional_cost_percent' => 'float',
            'logistics_additional_cost_percent' => 'float',
            'roundup_digits' => 'integer',
            'previewed_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(HppDocument::class, 'hpp_document_id');
    }

    public function parentRevision(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_revision_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(HppCustomer::class, 'hpp_customer_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    public function representedEmployee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'represented_employee_id');
    }

    public function delegation(): BelongsTo
    {
        return $this->belongsTo(FormDelegation::class, 'delegation_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function logisticsItems(): HasMany
    {
        return $this->hasMany(HppLogisticsItem::class)->orderBy('sort_order')->orderBy('option_number');
    }

    public function materialItems(): HasMany
    {
        return $this->hasMany(HppMaterialItem::class)->orderBy('sort_order')->orderBy('option_number');
    }

    public function shippingConditions(): HasMany
    {
        return $this->hasMany(HppRevisionShippingCondition::class)->orderBy('sort_order');
    }

    public function shippingAlternatives(): HasMany
    {
        return $this->hasMany(HppShippingAlternative::class)->orderBy('sort_order');
    }

    public function additionalCosts(): HasMany
    {
        return $this->hasMany(HppAdditionalCost::class);
    }

    public function calculationDetails(): HasMany
    {
        return $this->hasMany(HppCalculationDetail::class);
    }

    public function documentNotes(): HasMany
    {
        return $this->hasMany(HppDocumentNote::class)->orderBy('sort_order');
    }

    public function signers(): HasMany
    {
        return $this->hasMany(HppSigner::class)->orderBy('order_index')->orderBy('id');
    }

    public function approvalHistories(): HasMany
    {
        return $this->hasMany(HppApprovalHistory::class)->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * Determine if this revision can still be edited in form mode.
     */
    public function isEditable(): bool
    {
        return in_array($this->status, [
            HppDocument::STATUS_DRAFT,
            HppDocument::STATUS_PREVIEW,
            HppDocument::STATUS_REVISION_REQUESTED,
        ], true);
    }

    /**
     * Determine if this revision is locked from edits (submitted, approved, rejected, or amended).
     */
    public function isLocked(): bool
    {
        return !$this->isEditable();
    }
}
