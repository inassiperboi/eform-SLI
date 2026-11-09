<?php

namespace App\Services;

use App\Models\ApprovalHistory;
use App\Models\AuditLog;
use App\Models\FormApproval;
use App\Models\FormSubmission;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\DB;

class ApprovalService
{
    /**
     * Process sequential approval
     */
    public function approve(FormSubmission $submission, User $verifier, ?string $notes = null): FormApproval
    {
        return DB::transaction(function () use ($submission, $verifier, $notes) {
            // Lock submission for update to avoid race conditions
            $submission = FormSubmission::where('id', $submission->id)->lockForUpdate()->firstOrFail();

            if (!in_array($submission->status, [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW])) {
                throw new Exception("Dokumen ini tidak dalam status menunggu persetujuan (status saat ini: {$submission->status}).");
            }

            // Find current approval step
            $currentApproval = FormApproval::where('form_submission_id', $submission->id)
                ->where('step_order', $submission->current_step_order)
                ->lockForUpdate()
                ->firstOrFail();

            // Validate that the acting user is the assigned verifier (or Super Administrator)
            if ($currentApproval->user_id !== $verifier->id && !$verifier->hasRole('Super Administrator')) {
                throw new Exception("Anda tidak memiliki kewenangan untuk melakukan persetujuan pada tahapan ini (verifier terdaftar: {$currentApproval->verifier_name}).");
            }

            if ($currentApproval->status === FormApproval::STATUS_APPROVED) {
                throw new Exception("Tahapan persetujuan ini sudah disetujui sebelumnya.");
            }

            // Update current approval step
            $currentApproval->status = FormApproval::STATUS_APPROVED;
            $currentApproval->decided_at = now();
            $currentApproval->notes = $notes;
            $currentApproval->ip_address = request()->ip();
            $currentApproval->save();

            // Increment approved steps counter (Critical for locking formula!)
            $submission->approved_steps_count += 1;

            // Check if there are subsequent steps
            $nextApproval = FormApproval::where('form_submission_id', $submission->id)
                ->where('step_order', $submission->current_step_order + 1)
                ->lockForUpdate()
                ->first();

            $previousStatus = $submission->status;

            if ($nextApproval) {
                // Advance to next step
                $submission->current_step_order += 1;
                $submission->status = FormSubmission::STATUS_IN_REVIEW;
                $submission->save();

                // Activate next step
                $nextApproval->status = FormApproval::STATUS_IN_REVIEW;
                $nextApproval->received_at = now();
                $nextApproval->save();

                $nextVerifier = User::find($nextApproval->user_id);

                // Notifications
                NotificationService::notifyStepApproved($submission, $verifier->name, $currentApproval->step_name, $nextVerifier);
                if ($nextVerifier) {
                    NotificationService::notifyVerifierAssigned($submission, $nextVerifier, $nextApproval->step_name);
                }

                $newStatus = FormSubmission::STATUS_IN_REVIEW;
            } else {
                // Final step approved -> Completed!
                $submission->status = FormSubmission::STATUS_COMPLETED;
                $submission->completed_at = now();
                $submission->save();

                NotificationService::notifyDocumentFullyApproved($submission);

                $newStatus = FormSubmission::STATUS_COMPLETED;
            }

            // Record history
            ApprovalHistory::create([
                'form_submission_id' => $submission->id,
                'form_approval_id' => $currentApproval->id,
                'user_id' => $verifier->id,
                'action' => 'APPROVE',
                'step_order' => $currentApproval->step_order,
                'step_name' => $currentApproval->step_name,
                'previous_status' => $previousStatus,
                'new_status' => $newStatus,
                'comments' => $notes ?: 'Dokumen disetujui.',
                'ip_address' => request()->ip(),
                'action_at' => now(),
            ]);

            // Audit Log
            AuditLog::log(
                action: 'APPROVE_DOCUMENT',
                notes: "Tahapan '{$currentApproval->step_name}' disetujui oleh {$verifier->name} ({$currentApproval->verifier_position}). Status dokumen: {$newStatus}.",
                auditable: $submission,
                oldValues: ['status' => $previousStatus, 'approved_steps_count' => $submission->approved_steps_count - 1],
                newValues: ['status' => $newStatus, 'approved_steps_count' => $submission->approved_steps_count]
            );

            return $currentApproval;
        });
    }

    /**
     * Process rejection with mandatory reason
     */
    public function reject(FormSubmission $submission, User $verifier, string $rejectionReason): FormApproval
    {
        if (empty(trim($rejectionReason))) {
            throw new Exception("Alasan penolakan dokumen wajib diisi.");
        }

        return DB::transaction(function () use ($submission, $verifier, $rejectionReason) {
            $submission = FormSubmission::where('id', $submission->id)->lockForUpdate()->firstOrFail();

            if (!in_array($submission->status, [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW])) {
                throw new Exception("Dokumen ini tidak dalam status menunggu persetujuan.");
            }

            $currentApproval = FormApproval::where('form_submission_id', $submission->id)
                ->where('step_order', $submission->current_step_order)
                ->lockForUpdate()
                ->firstOrFail();

            if ($currentApproval->user_id !== $verifier->id && !$verifier->hasRole('Super Administrator')) {
                throw new Exception("Anda tidak memiliki kewenangan untuk menolak dokumen pada tahapan ini.");
            }

            $previousStatus = $submission->status;

            // Update current step to rejected
            $currentApproval->status = FormApproval::STATUS_REJECTED;
            $currentApproval->decided_at = now();
            $currentApproval->rejection_reason = $rejectionReason;
            $currentApproval->ip_address = request()->ip();
            $currentApproval->save();

            // Set subsequent steps to skipped
            FormApproval::where('form_submission_id', $submission->id)
                ->where('step_order', '>', $submission->current_step_order)
                ->update(['status' => FormApproval::STATUS_SKIPPED]);

            // Set document status to rejected
            $submission->status = FormSubmission::STATUS_REJECTED;
            $submission->save();

            // Record history
            ApprovalHistory::create([
                'form_submission_id' => $submission->id,
                'form_approval_id' => $currentApproval->id,
                'user_id' => $verifier->id,
                'action' => 'REJECT',
                'step_order' => $currentApproval->step_order,
                'step_name' => $currentApproval->step_name,
                'previous_status' => $previousStatus,
                'new_status' => FormSubmission::STATUS_REJECTED,
                'comments' => "Dokumen ditolak. Alasan: {$rejectionReason}",
                'ip_address' => request()->ip(),
                'action_at' => now(),
            ]);

            // Notify submitter
            NotificationService::notifyDocumentRejected($submission, $verifier->name, $rejectionReason);

            // Audit log
            AuditLog::log(
                action: 'REJECT_DOCUMENT',
                notes: "Dokumen #{$submission->document_number} ditolak oleh {$verifier->name} pada tahapan '{$currentApproval->step_name}'. Alasan: {$rejectionReason}",
                auditable: $submission,
                oldValues: ['status' => $previousStatus],
                newValues: ['status' => FormSubmission::STATUS_REJECTED, 'rejection_reason' => $rejectionReason]
            );

            return $currentApproval;
        });
    }

    /**
     * Reassign verifier (Super Administrator emergency feature)
     */
    public function reassignVerifier(FormApproval $approval, User $newVerifier, User $admin, string $reason): void
    {
        if (!$admin->hasRole('Super Administrator') && !$admin->can('workflows.reassign')) {
            throw new Exception("Anda tidak memiliki izin untuk mengalihkan verifier.");
        }

        if ($approval->status === FormApproval::STATUS_APPROVED) {
            throw new Exception("Tahapan yang sudah disetujui tidak dapat dialihkan.");
        }

        DB::transaction(function () use ($approval, $newVerifier, $admin, $reason) {
            $oldVerifierName = $approval->verifier_name;

            $approval->user_id = $newVerifier->id;
            $approval->verifier_name = $newVerifier->name;
            $approval->verifier_employee_id = $newVerifier->employee_id ?? 'N/A';
            $approval->verifier_position = $newVerifier->position?->name ?? 'Pejabat Terkait';
            $approval->verifier_division = $newVerifier->division?->name ?? 'Kantor Pusat';
            $approval->save();

            ApprovalHistory::create([
                'form_submission_id' => $approval->form_submission_id,
                'form_approval_id' => $approval->id,
                'user_id' => $admin->id,
                'action' => 'REASSIGN',
                'step_order' => $approval->step_order,
                'step_name' => $approval->step_name,
                'previous_status' => $approval->status,
                'new_status' => $approval->status,
                'comments' => "Pengalihan verifier dari {$oldVerifierName} kepada {$newVerifier->name} oleh Admin {$admin->name}. Alasan: {$reason}",
                'ip_address' => request()->ip(),
                'action_at' => now(),
            ]);

            NotificationService::notifyVerifierAssigned($approval->submission, $newVerifier, $approval->step_name);

            AuditLog::log(
                action: 'REASSIGN_VERIFIER',
                notes: "Pengalihan verifier dokumen #{$approval->submission->document_number} tahap {$approval->step_name} kepada {$newVerifier->name}.",
                auditable: $approval->submission
            );
        });
    }
}
