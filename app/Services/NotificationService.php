<?php

namespace App\Services;

use App\Models\FormSubmission;
use App\Models\SliNotification;
use App\Models\User;

class NotificationService
{
    public static function send(
        User $recipient,
        string $title,
        string $message,
        string $type,
        ?FormSubmission $submission = null,
        ?string $status = null,
        ?string $actionUrl = null
    ): SliNotification {
        return SliNotification::create([
            'user_id' => $recipient->id,
            'form_submission_id' => $submission?->id,
            'title' => $title,
            'document_number' => $submission?->document_number,
            'form_name' => $submission?->formType?->name,
            'submitter_name' => $submission?->submitter_name,
            'type' => $type,
            'status' => $status ?? $submission?->status,
            'message' => $message,
            'action_url' => $actionUrl ?? ($submission ? route('submissions.show', $submission->id) : null),
            'is_read' => false,
        ]);
    }

    public static function notifySubmissionCreated(FormSubmission $submission): void
    {
        // Notify submitter
        self::send(
            recipient: $submission->user,
            title: 'Pengajuan Berhasil Disimpan',
            message: "Pengajuan {$submission->formType->name} (#{$submission->document_number}) berhasil diajukan dan sedang menunggu proses approval.",
            type: 'SUBMISSION_CREATED',
            submission: $submission
        );
    }

    public static function notifyVerifierAssigned(FormSubmission $submission, User $verifier, string $stepName): void
    {
        self::send(
            recipient: $verifier,
            title: 'Dokumen Menunggu Persetujuan Anda',
            message: "Dokumen {$submission->formType->name} (#{$submission->document_number}) dari {$submission->submitter_name} memerlukan persetujuan Anda pada tahapan '{$stepName}'.",
            type: 'APPROVAL_REQUESTED',
            submission: $submission,
            actionUrl: route('verifier.review', $submission->id)
        );
    }

    public static function notifyStepApproved(FormSubmission $submission, string $verifierName, string $stepName, ?User $nextVerifier = null): void
    {
        // Notify submitter
        self::send(
            recipient: $submission->user,
            title: "Tahapan '{$stepName}' Disetujui",
            message: "Dokumen #{$submission->document_number} telah disetujui oleh {$verifierName}." . ($nextVerifier ? " Dokumen kini diteruskan ke {$nextVerifier->name}." : ""),
            type: 'STEP_APPROVED',
            submission: $submission
        );
    }

    public static function notifyDocumentFullyApproved(FormSubmission $submission): void
    {
        self::send(
            recipient: $submission->user,
            title: 'Pengajuan Selesai & Disetujui Sepenuhnya',
            message: "Selamat! Seluruh tahapan persetujuan untuk dokumen #{$submission->document_number} telah selesai. Dokumen PDF resmi siap diunduh.",
            type: 'DOCUMENT_APPROVED',
            submission: $submission,
            status: 'completed'
        );
    }

    public static function notifyDocumentRejected(FormSubmission $submission, string $verifierName, string $reason): void
    {
        self::send(
            recipient: $submission->user,
            title: 'Pengajuan Ditolak',
            message: "Dokumen #{$submission->document_number} ditolak oleh {$verifierName}. Alasan: {$reason}",
            type: 'DOCUMENT_REJECTED',
            submission: $submission,
            status: 'rejected'
        );
    }

    public static function notifyDocumentVoided(FormSubmission $submission, string $actorName, string $reason): void
    {
        self::send(
            recipient: $submission->user,
            title: 'Dokumen Telah Dibatalkan (Void)',
            message: "Dokumen #{$submission->document_number} telah dibatalkan secara resmi oleh {$actorName}. Alasan: {$reason}",
            type: 'DOCUMENT_VOIDED',
            submission: $submission,
            status: 'void'
        );
    }
}
