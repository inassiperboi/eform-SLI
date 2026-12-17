<?php

use App\Models\FormApproval;
use App\Models\FormSubmission;
use App\Models\FormType;
use App\Services\WorkflowResolutionService;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $fbpd = FormType::where('code', 'FBPD')->first();
        if (!$fbpd) {
            return;
        }

        $resolver = app(WorkflowResolutionService::class);

        $pendingSubmissions = FormSubmission::with(['formType', 'user.position', 'user.division', 'user.department', 'approvals'])
            ->where('form_type_id', $fbpd->id)
            ->whereIn('status', [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW, FormSubmission::STATUS_SUBMITTED])
            ->where('approved_steps_count', 0)
            ->get();

        foreach ($pendingSubmissions as $submission) {
            if (!$submission->user) {
                continue;
            }

            try {
                $expectedSteps = $resolver->resolveWorkflowForSubmission($submission);
            } catch (\Throwable) {
                continue;
            }

            if (count($expectedSteps) <= $submission->approvals->count()) {
                continue;
            }

            $submission->approvals()->delete();
            foreach ($expectedSteps as $step) {
                FormApproval::create([
                    'form_submission_id' => $submission->id,
                    'step_order' => $step['step_order'],
                    'step_name' => $step['step_name'],
                    'user_id' => $step['user_id'],
                    'verifier_name' => $step['verifier_name'],
                    'verifier_employee_id' => $step['verifier_employee_id'],
                    'verifier_position' => $step['verifier_position'],
                    'verifier_division' => $step['verifier_division'],
                    'status' => ((int) $step['step_order'] === 1)
                        ? FormApproval::STATUS_IN_REVIEW
                        : FormApproval::STATUS_PENDING,
                    'received_at' => ((int) $step['step_order'] === 1) ? now() : null,
                ]);
            }

            $submission->update([
                'current_step_order' => 1,
                'total_steps' => count($expectedSteps),
            ]);
        }
    }

    public function down(): void
    {
        // Non-destructive backfill
    }
};
