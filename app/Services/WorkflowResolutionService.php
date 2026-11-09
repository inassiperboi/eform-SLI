<?php

namespace App\Services;

use App\Models\ApprovalWorkflow;
use App\Models\ApprovalWorkflowStep;
use App\Models\FormApproval;
use App\Models\FormSubmission;
use App\Models\Position;
use App\Models\User;
use Exception;
use Illuminate\Support\Collection;

class WorkflowResolutionService
{
    /**
     * Resolve and build the sequential approval steps for a submission based on submitter's organizational context.
     *
     * @return array<int, array<string, mixed>>
     * @throws Exception
     */
    public function resolveWorkflowForSubmission(FormSubmission $submission): array
    {
        $formType = $submission->formType;
        $workflow = ApprovalWorkflow::where('form_type_id', $formType->id)
            ->where('is_active', true)
            ->with(['steps.position', 'steps.division', 'steps.user'])
            ->first();

        // If no custom workflow is defined, use default SLI enterprise workflow:
        // Step 1: General Manager of Submitter's Division
        // Step 2: Human Capital Manager (Mandatory Final Approval)
        if (!$workflow || $workflow->steps->isEmpty()) {
            return $this->resolveDefaultSliWorkflow($submission);
        }

        $steps = [];
        $submitter = $submission->user;
        $order = 1;

        foreach ($workflow->steps as $stepConfig) {
            $approver = $this->findApproverForStep($stepConfig, $submitter, $submission);

            if (!$approver && $stepConfig->is_mandatory) {
                if (in_array($stepConfig->approver_type, ['replacement_employee', 'pegawai_pengganti', 'form_field_employee'])) {
                    throw new Exception("Pegawai pengganti tugas (Handover) wajib dipilih pada formulir sebelum mengajukan permohonan cuti.");
                }
                throw new Exception("Pejabat berwenang untuk tahapan '{$stepConfig->step_name}' belum ditentukan atau tidak aktif dalam sistem.");
            }

            if ($approver) {
                $steps[] = [
                    'step_order' => $order++,
                    'step_name' => $stepConfig->step_name,
                    'user_id' => $approver->id,
                    'verifier_name' => $approver->name,
                    'verifier_employee_id' => $approver->employee_id ?? 'N/A',
                    'verifier_position' => $approver->position?->name ?? 'Pejabat Terkait',
                    'verifier_division' => $approver->division?->name ?? 'Kantor Pusat',
                    'status' => FormApproval::STATUS_PENDING,
                ];
            }
        }

        // Ensure Human Capital Manager is present as final approval if specified in rules
        $hasHcmFinal = false;
        $hcm = $this->findHumanCapitalManager();

        foreach ($steps as $s) {
            if (
                str_contains(strtolower($s['verifier_position']), 'human capital') ||
                str_contains(strtolower($s['step_name']), 'human capital') ||
                str_contains(strtolower($s['step_name']), 'hcm') ||
                ($hcm && $s['user_id'] === $hcm->id)
            ) {
                $hasHcmFinal = true;
                break;
            }
        }

        if (!$hasHcmFinal && $hcm) {
            $steps[] = [
                'step_order' => $order++,
                'step_name' => 'Final Approval Human Capital Manager',
                'user_id' => $hcm->id,
                'verifier_name' => $hcm->name,
                'verifier_employee_id' => $hcm->employee_id ?? 'N/A',
                'verifier_position' => $hcm->position?->name ?? 'Human Capital Manager',
                'verifier_division' => $hcm->division?->name ?? 'Human Capital',
                'status' => FormApproval::STATUS_PENDING,
            ];
        }

        return $steps;
    }

    /**
     * Default SLI Workflow:
     * 1. General Manager (Auto from submitter's division)
     * 2. Human Capital Manager (Mandatory Final)
     */
    protected function resolveDefaultSliWorkflow(FormSubmission $submission): array
    {
        $submitter = $submission->user;
        $steps = [];
        $order = 1;

        // Step 1: General Manager of Submitter's Division
        $gm = $this->findGeneralManagerForUser($submitter);
        if ($gm && $gm->id !== $submitter->id) {
            $steps[] = [
                'step_order' => $order++,
                'step_name' => 'Persetujuan General Manager (' . ($gm->division?->name ?? 'Divisi') . ')',
                'user_id' => $gm->id,
                'verifier_name' => $gm->name,
                'verifier_employee_id' => $gm->employee_id ?? 'N/A',
                'verifier_position' => $gm->position?->name ?? 'General Manager',
                'verifier_division' => $gm->division?->name ?? 'Divisi Terkait',
                'status' => FormApproval::STATUS_PENDING,
            ];
        }

        // Step 2: Human Capital Manager (Mandatory Final Approval)
        $hcm = $this->findHumanCapitalManager();
        if ($hcm) {
            $steps[] = [
                'step_order' => $order++,
                'step_name' => 'Final Approval Human Capital Manager',
                'user_id' => $hcm->id,
                'verifier_name' => $hcm->name,
                'verifier_employee_id' => $hcm->employee_id ?? 'N/A',
                'verifier_position' => $hcm->position?->name ?? 'Human Capital Manager',
                'verifier_division' => $hcm->division?->name ?? 'Human Capital',
                'status' => FormApproval::STATUS_PENDING,
            ];
        }

        if (empty($steps)) {
            // Fallback to active administrator if neither GM nor HCM exists in seed
            $admin = User::whereHas('roles', function ($q) {
                $q->whereIn('name', ['Super Administrator', 'Administrator']);
            })->where('is_active', true)->first();

            if ($admin) {
                $steps[] = [
                    'step_order' => 1,
                    'step_name' => 'Persetujuan Manajemen',
                    'user_id' => $admin->id,
                    'verifier_name' => $admin->name,
                    'verifier_employee_id' => $admin->employee_id ?? 'ADM-001',
                    'verifier_position' => $admin->position?->name ?? 'Administrator',
                    'verifier_division' => $admin->division?->name ?? 'Kantor Pusat',
                    'status' => FormApproval::STATUS_PENDING,
                ];
            }
        }

        return $steps;
    }

    protected function findApproverForStep(ApprovalWorkflowStep $step, User $submitter, FormSubmission $submission): ?User
    {
        return match ($step->approver_type) {
            'replacement_employee', 'pegawai_pengganti', 'form_field_employee' => $this->findReplacementEmployeeFromSubmission($submission),
            'gm_division' => $this->findGeneralManagerForUser($submitter),
            'hcm_final' => $this->findHumanCapitalManager(),
            'department_manager' => $this->findDepartmentManagerForUser($submitter),
            'specific_position' => $this->findByPositionAndDivision($step->position_id, $step->division_id ?? $submitter->division_id),
            'specific_user' => $step->user_id ? User::where('id', $step->user_id)->where('is_active', true)->first() : null,
            default => null,
        };
    }

    /**
     * Dynamically resolve replacement employee chosen in form submission
     */
    public function findReplacementEmployeeFromSubmission(FormSubmission $submission): ?User
    {
        $val = $submission->values()
            ->whereIn('field_name', ['pegawai_pengganti', 'replacement_employee', 'handover_to', 'rekan_koordinasi'])
            ->first();

        if ($val && !empty($val->value)) {
            $identifier = trim($val->value);
            return User::where('id', $identifier)
                ->orWhere('employee_id', $identifier)
                ->orWhere('username', $identifier)
                ->first();
        }

        return null;
    }

    /**
     * Find active General Manager for user's division or parent division
     */
    public function findGeneralManagerForUser(User $user): ?User
    {
        $divisionId = $user->division_id;
        if (!$divisionId && $user->department?->division_id) {
            $divisionId = $user->department->division_id;
        }

        if ($divisionId) {
            $gm = User::where('division_id', $divisionId)
                ->where('is_active', true)
                ->whereHas('position', function ($q) {
                    $q->where(function ($sub) {
                        $sub->where('name', 'like', '%General Manager%')
                            ->orWhere('level', '>=', 5);
                    });
                })->first();

            if ($gm) {
                return $gm;
            }
        }

        // Fallback: any active General Manager
        return User::where('is_active', true)
            ->whereHas('position', function ($q) {
                $q->where('name', 'like', '%General Manager%');
            })->first();
    }

    /**
     * Find active Human Capital Manager
     */
    public function findHumanCapitalManager(): ?User
    {
        // 1. Primary: Exact Human Capital Manager
        $hcm = User::where('is_active', true)
            ->whereHas('position', function ($q) {
                $q->where('name', 'like', '%Human Capital Manager%')
                    ->orWhere('name', 'like', '%HCM%')
                    ->orWhere('name', 'like', '%HR Manager%');
            })->first();

        if ($hcm) {
            return $hcm;
        }

        // 2. Representative: Human Capital Staff / Officer (e.g. Rani Andri Permatasari)
        $hcStaff = User::where('is_active', true)
            ->whereHas('position', function ($q) {
                $q->where('name', 'like', '%Human Capital%');
            })->first();

        if ($hcStaff) {
            return $hcStaff;
        }

        // 3. Fallback: Super Administrator / Administrator
        return User::where('is_active', true)
            ->whereHas('roles', function ($q) {
                $q->whereIn('name', ['Super Administrator', 'Administrator']);
            })->first();
    }

    /**
     * Find active Manager of submitter's department
     */
    public function findDepartmentManagerForUser(User $user): ?User
    {
        if ($user->department_id) {
            $mgr = User::where('department_id', $user->department_id)
                ->where('is_active', true)
                ->whereHas('position', function ($q) {
                    $q->where('name', 'like', '%Manager%')
                        ->where('name', 'not like', '%General Manager%')
                        ->where('name', 'not like', '%Human Capital%');
                })->first();

            if ($mgr) {
                return $mgr;
            }
        }

        return null;
    }

    public function findByPositionAndDivision(?int $positionId, ?int $divisionId): ?User
    {
        if (!$positionId) {
            return null;
        }

        $query = User::where('position_id', $positionId)->where('is_active', true);
        if ($divisionId) {
            $query->where('division_id', $divisionId);
        }

        return $query->first();
    }
}
