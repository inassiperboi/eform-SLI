<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('submissions:inspect', function () {
    $subCount = \App\Models\FormSubmission::count();
    $valCount = \App\Models\FormSubmissionValue::count();
    $attCount = \App\Models\FormAttachment::count();
    $apprCount = \App\Models\FormApproval::count();
    $histCount = \App\Models\ApprovalHistory::count();
    $hcCount = \App\Models\HcDocumentConfirmation::count();
    $notifCount = \App\Models\SliNotification::count();
    $auditCount = \App\Models\AuditLog::count();
    $publicFiles = count(\Illuminate\Support\Facades\Storage::disk('public')->allFiles('attachments'));

    $this->info("Submissions: {$subCount}");
    $this->info("Submission Values: {$valCount}");
    $this->info("Attachments (DB): {$attCount}");
    $this->info("Attachment files (Storage): {$publicFiles}");
    $this->info("Approvals: {$apprCount}");
    $this->info("Approval Histories: {$histCount}");
    $this->info("HC Confirmations: {$hcCount}");
    $this->info("Notifications: {$notifCount}");
    $this->info("Audit Logs: {$auditCount}");
});

Artisan::command('submissions:reset', function () {
    $this->info("Starting reset of submission histories...");

    // 1. Delete physical attachment files
    $files = \Illuminate\Support\Facades\Storage::disk('public')->allFiles('attachments');
    if (!empty($files)) {
        \Illuminate\Support\Facades\Storage::disk('public')->delete($files);
        $this->info("Deleted " . count($files) . " attachment files from storage.");
    }

    \Illuminate\Support\Facades\DB::transaction(function () {
        // 2. Delete child tables
        \App\Models\HcDocumentConfirmation::query()->delete();
        \App\Models\ApprovalHistory::query()->delete();
        \App\Models\FormApproval::query()->delete();
        \App\Models\FormAttachment::query()->delete();
        \App\Models\FormSubmissionValue::query()->delete();

        // 3. Delete submissions
        $subCount = \App\Models\FormSubmission::query()->delete();
        $this->info("Deleted {$subCount} form submissions.");

        // 4. Delete notifications related to submissions
        $notifCount = \App\Models\SliNotification::whereNotNull('form_submission_id')
            ->orWhereIn('type', [
                'SUBMISSION_CREATED',
                'APPROVAL_REQUESTED',
                'STEP_APPROVED',
                'DOCUMENT_APPROVED',
                'DOCUMENT_REJECTED',
                'DOCUMENT_VOIDED',
                'HC_CONFIRMATION_RECEIVED',
                'HC_CONFIRMATION_REVIEWED',
            ])->delete();
        $this->info("Deleted {$notifCount} submission notifications.");

        // 5. Delete document audit logs
        $auditCount = \App\Models\AuditLog::whereIn('action', [
            'SUBMIT_DOCUMENT',
            'APPROVE_DOCUMENT',
            'REJECT_DOCUMENT',
            'VOID_DOCUMENT',
            'DELETE_DOCUMENT',
            'CREATE_DRAFT',
            'UPDATE_DRAFT',
            'DELETE_DRAFT',
            'DOWNLOAD_PDF',
        ])->orWhere('auditable_type', 'like', '%FormSubmission%')->delete();
        $this->info("Deleted {$auditCount} document audit logs.");
    });

    // Reset auto-increment
    try {
        \Illuminate\Support\Facades\DB::statement("ALTER TABLE form_submissions AUTO_INCREMENT = 1");
        \Illuminate\Support\Facades\DB::statement("ALTER TABLE form_submission_values AUTO_INCREMENT = 1");
        \Illuminate\Support\Facades\DB::statement("ALTER TABLE form_attachments AUTO_INCREMENT = 1");
        \Illuminate\Support\Facades\DB::statement("ALTER TABLE form_approvals AUTO_INCREMENT = 1");
        \Illuminate\Support\Facades\DB::statement("ALTER TABLE approval_histories AUTO_INCREMENT = 1");
        \Illuminate\Support\Facades\DB::statement("ALTER TABLE hc_document_confirmations AUTO_INCREMENT = 1");
        $this->info("Auto-increment counters reset to 1.");
    } catch (\Throwable $e) {
        $this->warn("Note on auto-increment: " . $e->getMessage());
    }

    $this->info("Reset completed successfully! All submission histories are clean.");
});
