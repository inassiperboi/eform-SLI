<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class FormSubmission extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_WAITING_APPROVAL = 'waiting_approval';
    public const STATUS_IN_REVIEW = 'in_review';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_VOID = 'void';

    protected $fillable = [
        'form_type_id',
        'form_version',
        'document_number',
        'title',
        'status',
        'user_id',
        'submitted_by',
        'submitted_at',
        'completed_at',
        'voided_by',
        'voided_at',
        'void_reason',
        'current_step_order',
        'total_steps',
        'approved_steps_count',
        'submitter_name',
        'submitter_employee_id',
        'submitter_division_name',
        'submitter_division_id',
        'submitter_department_name',
        'submitter_department_id',
        'submitter_position_name',
        'submitter_position_id',
        'submitter_email',
    ];

    protected function casts(): array
    {
        return [
            'form_version' => 'integer',
            'current_step_order' => 'integer',
            'total_steps' => 'integer',
            'approved_steps_count' => 'integer',
            'submitted_at' => 'datetime',
            'completed_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function formType(): BelongsTo
    {
        return $this->belongsTo(FormType::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function submitterUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function voidedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function values(): HasMany
    {
        return $this->hasMany(FormSubmissionValue::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(FormAttachment::class);
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(FormApproval::class)->orderBy('step_order');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(ApprovalHistory::class)->orderBy('id');
    }

    public function currentApproval(): HasOne
    {
        return $this->hasOne(FormApproval::class)
            ->where('step_order', $this->current_step_order)
            ->whereIn('status', ['pending', 'in_review']);
    }

    /**
     * Strict Deletion Rule:
     * - Count of actual approvals == 0: Submitter (or Super Admin) can delete.
     * - Count of actual approvals >= 1: STRICTLY locked from deletion!
     */
    public function canBeDeletedBy(User $user): bool
    {
        // If 1 or more verifiers have approved, deletion is strictly forbidden forever
        if ($this->approved_steps_count >= 1) {
            return false;
        }

        // Only owner or super admin can delete when approved_steps_count == 0
        if ($user->id === $this->user_id || $user->hasRole('Super Administrator')) {
            return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_SUBMITTED, self::STATUS_WAITING_APPROVAL]);
        }

        return false;
    }

    public function canBeEditedBy(User $user): bool
    {
        return $this->status === self::STATUS_DRAFT && $this->user_id === $user->id;
    }

    public function canBeVoidedBy(User $user): bool
    {
        if (in_array($this->status, [self::STATUS_DRAFT, self::STATUS_VOID])) {
            return false;
        }

        return $user->hasRole('Super Administrator') || $user->can('documents.void');
    }

    public function isFullyApproved(): bool
    {
        return in_array($this->status, [self::STATUS_APPROVED, self::STATUS_COMPLETED]);
    }

    public function canDownloadPdf(): bool
    {
        return $this->isFullyApproved();
    }

    public function getValue(string $fieldName, mixed $default = null): mixed
    {
        $val = $this->values->firstWhere('field_name', $fieldName);
        if (!$val) {
            return $default;
        }
        
        $decoded = json_decode($val->value, true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : $val->value;
    }
}
