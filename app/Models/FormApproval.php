<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FormApproval extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_IN_REVIEW = 'in_review';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_SKIPPED = 'skipped';

    protected $fillable = [
        'form_submission_id',
        'step_order',
        'step_name',
        'user_id',
        'verifier_name',
        'verifier_employee_id',
        'verifier_position',
        'verifier_division',
        'status',
        'received_at',
        'decided_at',
        'notes',
        'rejection_reason',
        'ip_address',
    ];

    protected function casts(): array
    {
        return [
            'step_order' => 'integer',
            'received_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function submission(): BelongsTo
    {
        return $this->belongsTo(FormSubmission::class, 'form_submission_id');
    }

    public function getSubmissionIdAttribute(): ?int
    {
        return $this->form_submission_id;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING || $this->status === self::STATUS_IN_REVIEW;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    /**
     * Scope approvals visible in a verifier's active pending queue:
     * - Standard active turn (step_order = current_step_order, status = in_review)
     * - OR FBAP GM dual-visibility / bypass turn (step_order = 2 GM while step_order = 1 Manager is active)
     */
    public function scopePendingQueueFor(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId)
            ->where(function (Builder $q): void {
                $q->where(function (Builder $active): void {
                    $active->where('status', self::STATUS_IN_REVIEW)
                        ->whereHas('submission', function (Builder $sub): void {
                            $sub->whereIn('status', [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW])
                                ->whereColumn('form_submissions.current_step_order', 'form_approvals.step_order');
                        });
                })->orWhere(function (Builder $fbapParallelBod): void {
                    $fbapParallelBod->where('status', self::STATUS_IN_REVIEW)
                        ->where('step_name', 'like', '%BOD%')
                        ->whereHas('submission', function (Builder $sub): void {
                            $sub->whereIn('status', [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW])
                                ->whereHas('formType', function (Builder $ft): void {
                                    $ft->where('code', 'FBAP');
                                });
                        });
                })->orWhere(function (Builder $fbapGm): void {
                    $fbapGm->where('step_order', 2)
                        ->where('status', self::STATUS_PENDING)
                        ->where(function (Builder $nameQ): void {
                            $nameQ->where('step_name', 'like', '%Atasan%')
                                ->orWhere('step_name', 'like', '%General Manager%')
                                ->orWhere('verifier_position', 'like', '%General Manager%');
                        })
                        ->whereHas('submission', function (Builder $sub): void {
                            $sub->where('current_step_order', 1)
                                ->whereIn('status', [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW])
                                ->whereHas('formType', function (Builder $ft): void {
                                    $ft->where('code', 'FBAP');
                                })
                                ->whereHas('approvals', function (Builder $step1): void {
                                    $step1->where('step_order', 1)
                                        ->where('status', self::STATUS_IN_REVIEW)
                                        ->where('step_name', 'like', '%Manager%')
                                        ->where('step_name', 'not like', '%General Manager%');
                                });
                        });
                });
            });
    }

    /**
     * Return the active parallel BOD approval step assigned to the given user on FBAP when the submission
     * has reached the BOD stage, or null if not applicable.
     */
    public static function canUserActOnFbapBodStage(FormSubmission $submission, User $user): ?self
    {
        $submission->loadMissing(['formType', 'approvals']);

        if (strtoupper((string) ($submission->formType?->code ?? '')) !== 'FBAP') {
            return null;
        }

        if (!in_array($submission->status, [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW], true)) {
            return null;
        }

        $currentStep = $submission->approvals->firstWhere('step_order', (int) $submission->current_step_order);
        if (!$currentStep || !str_contains(strtolower((string) $currentStep->step_name), 'bod')) {
            return null;
        }

        return $submission->approvals->first(function (self $appr) use ($user): bool {
            return (int) $appr->user_id === (int) $user->id
                && $appr->status === self::STATUS_IN_REVIEW
                && str_contains(strtolower((string) $appr->step_name), 'bod');
        });
    }

    /**
     * Determine whether the given user is the Stage 2 GM allowed to bypass Stage 1 Manager on FBAP.
     */
    public static function canUserBypassStep1AsFbapGm(FormSubmission $submission, User $user): bool
    {
        $submission->loadMissing(['formType', 'approvals']);

        if (strtoupper((string) ($submission->formType?->code ?? '')) !== 'FBAP') {
            return false;
        }

        if (!in_array($submission->status, [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW], true)) {
            return false;
        }

        if ((int) $submission->current_step_order !== 1) {
            return false;
        }

        $step1 = $submission->approvals->firstWhere('step_order', 1);
        $step2 = $submission->approvals->firstWhere('step_order', 2);

        if (!$step1 || !$step2) {
            return false;
        }

        $step1Lower = strtolower((string) $step1->step_name);
        $step1IsManager = $step1->status === self::STATUS_IN_REVIEW
            && str_contains($step1Lower, 'manager')
            && !str_contains($step1Lower, 'general manager');

        if (!$step1IsManager) {
            return false;
        }

        $step2Lower = strtolower((string) ($step2->step_name . ' ' . ($step2->verifier_position ?? '')));
        $step2IsGm = $step2->status === self::STATUS_PENDING
            && (str_contains($step2Lower, 'atasan') || str_contains($step2Lower, 'general manager'));

        return $step2IsGm && (int) $step2->user_id === (int) $user->id;
    }
}
