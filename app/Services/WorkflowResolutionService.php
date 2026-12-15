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
        if ($formType->code === 'FPRD') {
            return $this->resolveFprdWorkflow($submission);
        }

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
            // Respect per-employee optional skip configuration for Stage 2 and Stage 3
            if ($stepConfig->approver_type === 'gm_division' && $submitter->skip_level2_approval) {
                continue;
            }
            if ($stepConfig->approver_type === 'hcm_final' && $submitter->skip_level3_approval) {
                continue;
            }
            // Pada Form Pengajuan dan Realisasi Dana (FPRD), jika pengaju sudah menjabat GM (atau BOD),
            // tahap General Manager Divisi dilewati agar tidak otomatis dieskalasi ke atasannya lagi (BOD).
            if (
                $formType->code === 'FPRD'
                && $stepConfig->approver_type === 'gm_division'
                && ($submitter->isGeneralManager() || $submitter->isBod())
            ) {
                continue;
            }

            if ($stepConfig->approver_type === 'bod_fprd_conditional') {
                $bodApprovers = $this->resolveFprdConditionalBods($submitter, $submission);
                foreach ($bodApprovers as $bodApprover) {
                    $alreadyIncluded = collect($steps)->contains(fn (array $s): bool => (int) $s['user_id'] === (int) $bodApprover->id);
                    if ($alreadyIncluded) {
                        continue;
                    }

                    $stepName = $this->resolveStepDisplayName($stepConfig->approver_type, $stepConfig->step_name, $bodApprover);

                    $steps[] = [
                        'step_order' => $order++,
                        'step_name' => $stepName,
                        'user_id' => $bodApprover->id,
                        'verifier_name' => $bodApprover->name,
                        'verifier_employee_id' => $bodApprover->employee_id ?? 'N/A',
                        'verifier_position' => $bodApprover->position?->name ?? 'Direksi',
                        'verifier_division' => $bodApprover->division?->name ?? 'Direksi & Dewan Komisaris',
                        'status' => FormApproval::STATUS_PENDING,
                    ];
                }

                continue;
            }

            $approver = $this->findApproverForStep($stepConfig, $submitter, $submission);

            if (!$approver && $stepConfig->is_mandatory) {
                if (in_array($stepConfig->approver_type, ['replacement_employee', 'pegawai_pengganti', 'form_field_employee'])) {
                    throw new Exception("Pegawai pengganti tugas (Handover) wajib dipilih pada formulir sebelum mengajukan permohonan cuti.");
                }
                throw new Exception("Pejabat berwenang untuk tahapan '{$stepConfig->step_name}' belum ditentukan atau tidak aktif dalam sistem.");
            }

            if ($approver) {
                $stepName = $this->resolveStepDisplayName($stepConfig->approver_type, $stepConfig->step_name, $approver);

                $steps[] = [
                    'step_order' => $order++,
                    'step_name' => $stepName,
                    'user_id' => $approver->id,
                    'verifier_name' => $approver->name,
                    'verifier_employee_id' => $approver->employee_id ?? 'N/A',
                    'verifier_position' => $approver->position?->name ?? 'Pejabat Terkait',
                    'verifier_division' => $approver->division?->name ?? 'Kantor Pusat',
                    'status' => FormApproval::STATUS_PENDING,
                ];
            }
        }

        // Append Level 3 / Final Approval only if Level 3 is not skipped and workflow has no explicit final approval (HCM or BOD Final)
        $workflowHasBodFinal = $workflow->steps->contains('approver_type', 'bod_final');
        if (!$submitter->skip_level3_approval && !$workflowHasBodFinal) {
            $hasFinalApproval = false;
            $level3Approver = $this->resolveLevel3Approver($submitter);

            foreach ($steps as $s) {
                $stepNameLower = strtolower($s['step_name']);
                $posLower = strtolower($s['verifier_position']);
                if (
                    str_contains($posLower, 'human capital') ||
                    str_contains($stepNameLower, 'human capital') ||
                    str_contains($stepNameLower, 'hcm') ||
                    str_contains($stepNameLower, 'final approval') ||
                    str_contains($stepNameLower, 'level 3')
                ) {
                    $hasFinalApproval = true;
                    break;
                }
            }

            if (!$hasFinalApproval && $level3Approver) {
                $steps[] = [
                    'step_order' => $order++,
                    'step_name' => $this->resolveStepDisplayName('hcm_final', 'Final Approval Human Capital Manager', $level3Approver),
                    'user_id' => $level3Approver->id,
                    'verifier_name' => $level3Approver->name,
                    'verifier_employee_id' => $level3Approver->employee_id ?? 'N/A',
                    'verifier_position' => $level3Approver->position?->name ?? 'Human Capital Manager',
                    'verifier_division' => $level3Approver->division?->name ?? 'Human Capital',
                    'status' => FormApproval::STATUS_PENDING,
                ];
            }
        }

        return $steps;
    }

    /**
     * Resolve deterministic approval flow for Form Pengajuan dan Realisasi Dana (FPRD):
     * - Non-GM / Staff / Manager: HR (HCM) -> GM Divisi -> (BOD if explicitly selected) -> Finance Manager (FAT)
     * - GM: HR (HCM) -> BOD (if selected) -> Finance Manager (FAT)
     *
     * @return array<int, array<string, mixed>>
     * @throws Exception
     */
    protected function resolveFprdWorkflow(FormSubmission $submission): array
    {
        $submitter = $submission->user;
        $steps = [];
        $order = 1;

        // 1. HR (Human Capital Manager) pertama
        if (!$submitter->skip_level3_approval) {
            $hcm = $this->findHumanCapitalManager();
            if (!$hcm) {
                throw new Exception("Pejabat berwenang untuk tahapan 'Persetujuan Human Capital Manager' belum ditentukan atau tidak aktif dalam sistem.");
            }
            $steps[] = $this->formatFprdStep(
                $order++,
                $this->resolveStepDisplayName('hcm_final', 'Persetujuan Human Capital Manager', $hcm),
                $hcm,
                'Human Capital Manager',
                'Human Capital'
            );
        }

        // 2. Atasan: Non-GM ke GM Divisi; GM langsung ke BOD yang dipilih (jika ada)
        if (!$submitter->isGeneralManager() && !$submitter->isBod()) {
            if (!$submitter->skip_level2_approval) {
                $gm = $this->findGeneralManagerForUser($submitter);
                if (!$gm) {
                    throw new Exception("Pejabat berwenang untuk tahapan 'Persetujuan General Manager Divisi' belum ditentukan atau tidak aktif dalam sistem.");
                }
                $steps[] = $this->formatFprdStep(
                    $order++,
                    $this->resolveStepDisplayName('gm_division', 'Persetujuan General Manager Divisi', $gm),
                    $gm,
                    'General Manager',
                    $gm->division?->name ?? 'Divisi Terkait'
                );
            }
        }

        $bodApprovers = $this->resolveFprdConditionalBods($submitter, $submission);
        foreach ($bodApprovers as $bodApprover) {
            $alreadyIncluded = collect($steps)->contains(fn (array $s): bool => (int) $s['user_id'] === (int) $bodApprover->id);
            if ($alreadyIncluded) {
                continue;
            }
            $steps[] = $this->formatFprdStep(
                $order++,
                $this->resolveStepDisplayName('bod_fprd_conditional', 'Persetujuan BOD (Direksi)', $bodApprover),
                $bodApprover,
                'Direksi',
                'Direksi & Dewan Komisaris'
            );
        }

        // 3. Tahap Akhir: Finance / FAT Manager
        $financeManager = $this->findFinanceManager();
        if (!$financeManager) {
            throw new Exception("Pejabat berwenang untuk tahapan 'Final Approval Finance Manager' belum ditentukan atau tidak aktif dalam sistem.");
        }
        $steps[] = $this->formatFprdStep(
            $order++,
            $this->resolveStepDisplayName('finance_manager', 'Final Approval Finance Manager', $financeManager),
            $financeManager,
            'FAT Manager',
            'Divisi Keuangan & Akuntansi (FAT)'
        );

        return $steps;
    }

    /**
     * Format a standardized approval step array for FPRD workflow resolution.
     *
     * @return array<string, mixed>
     */
    protected function formatFprdStep(int $order, string $stepName, User $approver, string $defaultPosition, string $defaultDivision): array
    {
        return [
            'step_order' => $order,
            'step_name' => $stepName,
            'user_id' => $approver->id,
            'verifier_name' => $approver->name,
            'verifier_employee_id' => $approver->employee_id ?? 'N/A',
            'verifier_position' => $approver->position?->name ?? $defaultPosition,
            'verifier_division' => $approver->division?->name ?? $defaultDivision,
            'status' => FormApproval::STATUS_PENDING,
        ];
    }

    /**
     * Default SLI Workflow:
     * 1. Level 2 Approver (Configurable per employee: GM Divisi / BOD / Optional)
     * 2. Level 3 Final Approver (Configurable per employee: HCM / Optional)
     */
    protected function resolveDefaultSliWorkflow(FormSubmission $submission): array
    {
        $submitter = $submission->user;
        $steps = [];
        $order = 1;

        // Step 1: Level 2 Approver (GM Divisi / BOD / Custom) unless skipped
        if (!$submitter->skip_level2_approval) {
            $level2Approver = $this->resolveLevel2Approver($submitter);
            if ($level2Approver && $level2Approver->id !== $submitter->id) {
                $steps[] = [
                    'step_order' => $order++,
                    'step_name' => $this->resolveStepDisplayName(
                        'gm_division',
                        'Persetujuan General Manager (' . ($level2Approver->division?->name ?? 'Divisi') . ')',
                        $level2Approver
                    ),
                    'user_id' => $level2Approver->id,
                    'verifier_name' => $level2Approver->name,
                    'verifier_employee_id' => $level2Approver->employee_id ?? 'N/A',
                    'verifier_position' => $level2Approver->position?->name ?? 'General Manager',
                    'verifier_division' => $level2Approver->division?->name ?? 'Divisi Terkait',
                    'status' => FormApproval::STATUS_PENDING,
                ];
            }
        }

        // Step 2: Level 3 Final Approval (HCM / Custom) unless skipped
        if (!$submitter->skip_level3_approval) {
            $level3Approver = $this->resolveLevel3Approver($submitter);
            if ($level3Approver) {
                $steps[] = [
                    'step_order' => $order++,
                    'step_name' => $this->resolveStepDisplayName(
                        'hcm_final',
                        'Final Approval Human Capital Manager',
                        $level3Approver
                    ),
                    'user_id' => $level3Approver->id,
                    'verifier_name' => $level3Approver->name,
                    'verifier_employee_id' => $level3Approver->employee_id ?? 'N/A',
                    'verifier_position' => $level3Approver->position?->name ?? 'Human Capital Manager',
                    'verifier_division' => $level3Approver->division?->name ?? 'Human Capital',
                    'status' => FormApproval::STATUS_PENDING,
                ];
            }
        }

        if (empty($steps) && !($submitter->skip_level2_approval && $submitter->skip_level3_approval)) {
            // Fallback to active administrator only when steps were not intentionally skipped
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
            'gm_division' => $this->resolveLevel2Approver($submitter),
            'hcm_final' => $this->resolveLevel3Approver($submitter),
            'finance_manager' => $this->findFinanceManager(),
            'bod_final' => $this->findBodApprover($submitter),
            'bod_fprd_conditional' => $this->resolveFprdConditionalBod($submitter, $submission),
            'department_manager' => $this->findDepartmentManagerForUser($submitter),
            'specific_position' => $this->findByPositionAndDivision($step->position_id, $step->division_id ?? $submitter->division_id),
            'specific_user' => $step->user_id ? User::where('id', $step->user_id)->where('is_active', true)->first() : null,
            default => null,
        };
    }

    /**
     * Resolve selected or conditional BOD approver(s) for FPRD.
     * Supports explicit user choice (none vs one or more BOD/Direksi), with legacy automatic fallback.
     *
     * @return array<int, User>
     */
    protected function resolveFprdConditionalBods(User $submitter, FormSubmission $submission): array
    {
        $submission->loadMissing('values');
        $useBodRaw = strtolower(trim((string) ($submission->getValue('fprd_use_bod') ?? '')));

        if ($useBodRaw === 'tidak') {
            return [];
        }

        if ($useBodRaw === 'ya') {
            $rawIds = $submission->getValue('fprd_bod_user_ids');
            $decodedIds = is_string($rawIds) ? json_decode($rawIds, true) : $rawIds;
            $bodIds = collect(is_array($decodedIds) ? $decodedIds : [])
                ->map(fn ($id): int => (int) $id)
                ->filter(fn (int $id): bool => $id > 0 && $id !== $submitter->id)
                ->unique()
                ->values();

            if ($bodIds->isEmpty()) {
                $fallback = $this->findBodApprover($submitter);

                return $fallback ? [$fallback] : [];
            }

            $usersById = User::with(['position', 'division'])
                ->whereIn('id', $bodIds->all())
                ->where('is_active', true)
                ->get()
                ->keyBy('id');

            $resolved = [];
            foreach ($bodIds as $id) {
                $candidate = $usersById->get($id);
                if ($candidate && $candidate->isBod()) {
                    $resolved[] = $candidate;
                }
            }

            return $resolved;
        }

        // Default ketika fprd_use_bod belum dipilih: hanya aktifkan BOD otomatis jika pengaju adalah GM pada Non-Project/kelebihan realisasi
        if (!$submitter->isGeneralManager()) {
            return [];
        }

        $kategori = strtoupper(trim((string) ($submission->getValue('kategori_biaya') ?? '')));
        $pengajuanNominal = FormSubmission::parseNumericValue($submission->getValue('pengajuan_nominal') ?? 0);
        $realisasiNominal = FormSubmission::parseNumericValue($submission->getValue('realisasi_nominal') ?? 0);

        $requiresBod = ($kategori === 'NON_PROJECT') || ($realisasiNominal > $pengajuanNominal);

        if (!$requiresBod) {
            return [];
        }

        $bod = $this->findBodApprover($submitter);

        return $bod ? [$bod] : [];
    }

    /**
     * Resolve BOD approver for FPRD when category is NON_PROJECT or realisasi > pengajuan.
     */
    protected function resolveFprdConditionalBod(User $submitter, FormSubmission $submission): ?User
    {
        return $this->resolveFprdConditionalBods($submitter, $submission)[0] ?? null;
    }

    /**
     * Format descriptive step name while preserving stage identity for timeline and PDF signatures.
     */
    protected function resolveStepDisplayName(string $approverType, string $configuredStepName, User $approver): string
    {
        $posName = $approver->position?->name ?? 'Pejabat Penyetuju';
        $posLower = strtolower($posName);

        if ($approverType === 'bod_fprd_conditional') {
            return "Persetujuan BOD ({$posName})";
        }

        if ($approverType === 'gm_division') {
            if (str_contains($posLower, 'general manager')) {
                return $configuredStepName;
            }

            if (str_contains($posLower, 'direktur') || str_contains(strtolower((string) ($approver->division?->name ?? '')), 'direksi')) {
                return "Persetujuan Atasan Level 2 - BOD ({$posName})";
            }

            return "Persetujuan Atasan Level 2 ({$posName})";
        }

        if ($approverType === 'hcm_final') {
            if (
                $approver->employee_id === '301031' ||
                str_contains($posLower, 'human capital') ||
                str_contains($posLower, 'hr')
            ) {
                return $configuredStepName;
            }

            return "Final Approval Level 3 ({$posName})";
        }

        return $configuredStepName;
    }

    /**
     * Resolve Stage 2 approver (Atasan / GM / BOD) honoring per-employee configuration and optional skip.
     */
    public function resolveLevel2Approver(User $submitter): ?User
    {
        if ($submitter->skip_level2_approval) {
            return null;
        }

        if ($submitter->approver_level2_id) {
            $configured = User::with(['position', 'division'])
                ->where('id', $submitter->approver_level2_id)
                ->where('is_active', true)
                ->first();

            if ($configured && $configured->id !== $submitter->id) {
                return $configured;
            }
        }

        // Backward-compatible automatic resolution for unconfigured or factory users
        $posLower = strtolower((string) ($submitter->position?->name ?? ''));
        $usernameLower = strtolower((string) ($submitter->username ?? ''));
        $empIdUpper = strtoupper((string) ($submitter->employee_id ?? ''));

        $requiresBod = str_contains($posLower, 'general manager')
            || in_array($usernameLower, ['nuronkarimatun', 'charina.ga', 'imelda.i'], true)
            || in_array($empIdUpper, ['301004', '301028', '301031'], true);

        if ($requiresBod) {
            $bod = $this->findBodApprover($submitter);
            if ($bod) {
                return $bod;
            }
        }

        $gm = $this->findGeneralManagerForUser($submitter);
        if ($gm && $gm->id === $submitter->id) {
            return $this->findBodApprover($submitter);
        }

        return $gm;
    }

    /**
     * Resolve Stage 3 final approver (HCM / Direksi / Custom) honoring per-employee configuration and optional skip.
     */
    public function resolveLevel3Approver(User $submitter): ?User
    {
        if ($submitter->skip_level3_approval) {
            return null;
        }

        if ($submitter->approver_level3_id) {
            $configured = User::with(['position', 'division'])
                ->where('id', $submitter->approver_level3_id)
                ->where('is_active', true)
                ->first();

            if ($configured) {
                return $configured;
            }
        }

        return $this->findHumanCapitalManager();
    }

    /**
     * Find default active Board of Directors approver (Endang Hartanti / Direksi).
     */
    public function findBodApprover(?User $excludeUser = null): ?User
    {
        $query = User::with(['position', 'division'])->where('is_active', true);
        if ($excludeUser) {
            $query->where('id', '!=', $excludeUser->id);
        }

        $primary = (clone $query)
            ->where(function ($q) {
                $q->where('username', 'lieyin')
                    ->orWhere('employee_id', '101003');
            })->first();

        if ($primary) {
            return $primary;
        }

        return (clone $query)
            ->whereDoesntHave('position', function ($pq) {
                $pq->where('name', 'like', '%Sekretaris%');
            })
            ->where(function ($q) {
                $q->whereHas('position', function ($pq) {
                    $pq->where('level', '>=', 7)
                        ->orWhere('name', 'like', '%Direktur%');
                })->orWhereHas('division', function ($dq) {
                    $dq->where('name', 'like', '%Direksi%');
                });
            })->first();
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
     * Find active Human Capital Manager / HR Manager (Imelda Ingkiriwang)
     */
    public function findHumanCapitalManager(): ?User
    {
        // 1. Primary: Imelda Ingkiriwang (HR Manager - SLI)
        $hcm = User::where('is_active', true)
            ->where(function ($q) {
                $q->where('employee_id', '301031')
                    ->orWhere('name', 'like', '%IMELDA INGKIRIWANG%');
            })->first();

        if ($hcm) {
            return $hcm;
        }

        // 2. Position match: HR Manager / Human Capital Manager
        $hcm = User::where('is_active', true)
            ->whereHas('position', function ($q) {
                $q->where('name', 'like', '%HR Manager%')
                    ->orWhere('name', 'like', '%Human Capital Manager%')
                    ->orWhere('name', 'like', '%HCM%');
            })->first();

        if ($hcm) {
            return $hcm;
        }

        // 3. Representative: Human Capital Staff / Officer
        $hcStaff = User::where('is_active', true)
            ->whereHas('position', function ($q) {
                $q->where('name', 'like', '%Human Capital%')
                    ->orWhere('name', 'like', '%HR%');
            })->first();

        if ($hcStaff) {
            return $hcStaff;
        }

        // 4. Fallback: Super Administrator / Administrator
        return User::where('is_active', true)
            ->whereHas('roles', function ($q) {
                $q->whereIn('name', ['Super Administrator', 'Administrator']);
            })->first();
    }

    /**
     * Find active Finance / FAT Manager (Nicole Christia Verena)
     */
    public function findFinanceManager(): ?User
    {
        $fatManager = User::where('is_active', true)
            ->where(function ($q) {
                $q->where('employee_id', '301017')
                    ->orWhere('username', 'nicole.cv')
                    ->orWhere('name', 'like', '%NICOLE CHRISTIA VERENA%');
            })->first();

        if ($fatManager) {
            return $fatManager;
        }

        $fatManager = User::where('is_active', true)
            ->whereHas('position', function ($q) {
                $q->where('name', 'like', '%FAT Manager%')
                    ->orWhere('name', 'like', '%Finance Manager%');
            })->first();

        if ($fatManager) {
            return $fatManager;
        }

        return User::where('is_active', true)
            ->whereHas('position', function ($q) {
                $q->where('name', 'like', '%General Manager FAT%');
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
