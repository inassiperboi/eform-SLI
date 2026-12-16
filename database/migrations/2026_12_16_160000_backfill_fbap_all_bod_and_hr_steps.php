<?php

use App\Models\FormApproval;
use App\Models\FormSubmission;
use App\Models\FormType;
use App\Services\WorkflowResolutionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $fbap = FormType::where('code', 'FBAP')->first();
        if (!$fbap) {
            return;
        }

        $workflowService = app(WorkflowResolutionService::class);
        $allBods = $workflowService->findAllBodApprovers();
        $hcm = $workflowService->findHumanCapitalManager();

        $submissions = FormSubmission::with('user')
            ->where('form_type_id', $fbap->id)
            ->whereIn('status', [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW])
            ->get();

        foreach ($submissions as $submission) {
            DB::transaction(function () use ($submission, $allBods, $hcm): void {
                $approvals = FormApproval::where('form_submission_id', $submission->id)
                    ->orderBy('step_order')
                    ->lockForUpdate()
                    ->get();

                if ($approvals->isEmpty()) {
                    return;
                }

                $isBodStep = static function (FormApproval $appr): bool {
                    $combined = strtolower((string) ($appr->step_name . ' ' . $appr->verifier_position . ' ' . $appr->verifier_division));

                    return str_contains($combined, 'bod')
                        || str_contains($combined, 'direktur')
                        || str_contains($combined, 'komisaris')
                        || str_contains($combined, 'direksi');
                };

                $isHrStep = static function (FormApproval $appr) use ($isBodStep): bool {
                    if ($isBodStep($appr)) {
                        return false;
                    }

                    $combined = strtolower((string) ($appr->step_name . ' ' . $appr->verifier_position));

                    return str_contains($combined, 'human capital')
                        || str_contains($combined, 'hr manager')
                        || str_contains($combined, 'hcm');
                };

                $bodApprovals = $approvals->filter($isBodStep)->values();
                $hrApprovals = $approvals->filter($isHrStep)->values();
                $prefixApprovals = $approvals
                    ->reject(fn (FormApproval $a): bool => $isBodStep($a) || $isHrStep($a))
                    ->values();

                // Only adjust BOD slots if no BOD has approved/rejected yet
                $hasBodDecision = $bodApprovals->contains(
                    fn (FormApproval $a): bool => in_array($a->status, [FormApproval::STATUS_APPROVED, FormApproval::STATUS_REJECTED], true)
                );

                $currentActive = $approvals->firstWhere('step_order', (int) $submission->current_step_order);
                $isCurrentlyAtBodStage = $currentActive && $isBodStep($currentActive);

                if (!$hasBodDecision) {
                    $existingBodByUserId = $bodApprovals->keyBy('user_id');
                    $rebuiltBodSteps = collect();

                    foreach ($allBods as $bodUser) {
                        if ($submission->user_id && (int) $bodUser->id === (int) $submission->user_id) {
                            continue;
                        }

                        $existing = $existingBodByUserId->get($bodUser->id);
                        if ($existing) {
                            $existing->step_name = 'Menyetujui BOD';
                            if ($isCurrentlyAtBodStage && $existing->status === FormApproval::STATUS_PENDING) {
                                $existing->status = FormApproval::STATUS_IN_REVIEW;
                                $existing->received_at = $existing->received_at ?? now();
                            }
                            $rebuiltBodSteps->push($existing);
                        } else {
                            $rebuiltBodSteps->push(new FormApproval([
                                'form_submission_id' => $submission->id,
                                'step_order' => 999,
                                'step_name' => 'Menyetujui BOD',
                                'user_id' => $bodUser->id,
                                'verifier_name' => $bodUser->name,
                                'verifier_employee_id' => $bodUser->employee_id ?? 'N/A',
                                'verifier_position' => $bodUser->position?->name ?? 'Direksi',
                                'verifier_division' => $bodUser->division?->name ?? 'Direksi & Dewan Komisaris',
                                'status' => $isCurrentlyAtBodStage ? FormApproval::STATUS_IN_REVIEW : FormApproval::STATUS_PENDING,
                                'received_at' => $isCurrentlyAtBodStage ? now() : null,
                            ]));
                        }
                    }

                    $bodApprovals = $rebuiltBodSteps;
                }

                if ($hrApprovals->isEmpty() && $hcm && (int) $hcm->id !== (int) $submission->user_id) {
                    $hrApprovals = collect([
                        new FormApproval([
                            'form_submission_id' => $submission->id,
                            'step_order' => 999,
                            'step_name' => 'Final Approval Human Capital Manager',
                            'user_id' => $hcm->id,
                            'verifier_name' => $hcm->name,
                            'verifier_employee_id' => $hcm->employee_id ?? 'N/A',
                            'verifier_position' => $hcm->position?->name ?? 'Human Capital Manager',
                            'verifier_division' => $hcm->division?->name ?? 'Divisi Human Capital & Umum',
                            'status' => FormApproval::STATUS_PENDING,
                        ]),
                    ]);
                }

                $orderedAll = $prefixApprovals
                    ->concat($bodApprovals)
                    ->concat($hrApprovals)
                    ->values();

                // Assign high temporary orders first to avoid unique index conflicts if any
                $tempOrder = 1000;
                foreach ($orderedAll as $step) {
                    if ($step->exists) {
                        $step->step_order = $tempOrder++;
                        $step->save();
                    }
                }

                $finalOrder = 1;
                $newCurrentOrder = (int) $submission->current_step_order;
                foreach ($orderedAll as $step) {
                    $step->step_order = $finalOrder;
                    $step->save();

                    if ($currentActive && $step->is($currentActive)) {
                        $newCurrentOrder = $finalOrder;
                    } elseif ($isCurrentlyAtBodStage && $isBodStep($step) && $step->status === FormApproval::STATUS_IN_REVIEW && $newCurrentOrder === (int) $submission->current_step_order) {
                        $newCurrentOrder = $finalOrder;
                    }

                    $finalOrder++;
                }

                $submission->current_step_order = $newCurrentOrder;
                $submission->total_steps = $orderedAll->count();
                $submission->save();
            });
        }
    }

    public function down(): void
    {
        // Forward-only backfill for active FBAP records
    }
};
