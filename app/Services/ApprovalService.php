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
            $submission = FormSubmission::with(['formType', 'values', 'approvals'])
                ->where('id', $submission->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!in_array($submission->status, [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW])) {
                throw new Exception("Dokumen ini tidak dalam status menunggu persetujuan (status saat ini: {$submission->status}).");
            }

            // Find current approval step (or handle FBAP GM bypass when Manager Stage 1 has not approved yet)
            if (FormApproval::canUserBypassStep1AsFbapGm($submission, $verifier)) {
                $bypassedStep1 = FormApproval::where('form_submission_id', $submission->id)
                    ->where('step_order', 1)
                    ->lockForUpdate()
                    ->firstOrFail();

                $bypassedStep1->status = FormApproval::STATUS_SKIPPED;
                $bypassedStep1->decided_at = now();
                $bypassedStep1->notes = 'Bypass langsung oleh General Manager.';
                $bypassedStep1->save();

                $submission->approved_steps_count += 1;
                $submission->current_step_order = 2;
                $submission->save();

                ApprovalHistory::create([
                    'form_submission_id' => $submission->id,
                    'form_approval_id' => $bypassedStep1->id,
                    'user_id' => $verifier->id,
                    'action' => 'BYPASS_GM',
                    'step_order' => 1,
                    'step_name' => $bypassedStep1->step_name,
                    'previous_status' => $submission->status,
                    'new_status' => FormSubmission::STATUS_IN_REVIEW,
                    'comments' => "Tahap Manager ({$bypassedStep1->verifier_name}) dilewati via bypass oleh General Manager ({$verifier->name}).",
                    'ip_address' => request()->ip(),
                    'action_at' => now(),
                ]);
            }

            // Find current approval step (or parallel FBAP BOD step belonging to verifier)
            $parallelFbapBod = FormApproval::canUserActOnFbapBodStage($submission, $verifier);
            $currentApproval = $parallelFbapBod
                ? FormApproval::where('id', $parallelFbapBod->id)->lockForUpdate()->firstOrFail()
                : FormApproval::where('form_submission_id', $submission->id)
                    ->where('step_order', $submission->current_step_order)
                    ->lockForUpdate()
                    ->firstOrFail();

            $isHrRealisasiStep = strtoupper((string) ($submission->formType?->code ?? '')) === 'FPRD'
                && str_contains(strtolower((string) $currentApproval->step_name), 'pengisian realisasi');

            // Validate that the acting user is the assigned verifier (or parallel FBAP BOD, HR on Realisasi step, or Super Administrator)
            if (
                $currentApproval->user_id !== $verifier->id
                && !$verifier->hasRole('Super Administrator')
                && !($isHrRealisasiStep && $verifier->isHr())
                && !$parallelFbapBod
            ) {
                throw new Exception("Anda tidak memiliki kewenangan untuk melakukan persetujuan pada tahapan ini (verifier terdaftar: {$currentApproval->verifier_name}).");
            }

            if ($currentApproval->status === FormApproval::STATUS_APPROVED) {
                throw new Exception("Tahapan persetujuan ini sudah disetujui sebelumnya.");
            }

            if ($isHrRealisasiStep) {
                $submission->load('values');
                $rTanggal = trim((string) ($submission->getValue('realisasi_tanggal') ?? ''));
                $rNominal = trim((string) ($submission->getValue('realisasi_nominal') ?? ''));
                $rRincian = trim((string) ($submission->getValue('realisasi_rincian') ?? ''));

                if ($rTanggal === '' || $rNominal === '' || $rRincian === '') {
                    throw new Exception('Harap lengkapi Tanggal Realisasi, Nominal Realisasi, dan Rincian Realisasi terlebih dahulu sebelum mengirim ke Finance.');
                }

                if ($currentApproval->user_id !== $verifier->id && $verifier->isHr()) {
                    $currentApproval->user_id = $verifier->id;
                    $currentApproval->verifier_name = $verifier->name;
                    $currentApproval->verifier_employee_id = $verifier->employee_id ?? 'N/A';
                    $currentApproval->verifier_position = $verifier->position?->name ?? 'Human Capital';
                    $currentApproval->verifier_division = $verifier->division?->name ?? 'Divisi Human Capital & Umum';
                }
            }

            // Update current approval step
            $currentApproval->status = FormApproval::STATUS_APPROVED;
            $currentApproval->decided_at = now();
            $currentApproval->notes = $notes;
            $currentApproval->ip_address = request()->ip();
            $currentApproval->save();

            // Increment approved steps counter (Critical for locking formula!)
            $submission->approved_steps_count += 1;

            $isFbapForm = strtoupper((string) ($submission->formType?->code ?? '')) === 'FBAP';
            $isFbapBodStep = $isFbapForm && str_contains(strtolower((string) $currentApproval->step_name), 'bod');

            if ($isFbapBodStep) {
                // First BOD approval skips sibling BOD steps and advances to HR final approval step (if any)
                FormApproval::where('form_submission_id', $submission->id)
                    ->where('id', '!=', $currentApproval->id)
                    ->where('step_name', 'like', '%BOD%')
                    ->whereIn('status', [FormApproval::STATUS_PENDING, FormApproval::STATUS_IN_REVIEW])
                    ->update([
                        'status' => FormApproval::STATUS_SKIPPED,
                        'decided_at' => now(),
                        'notes' => "Diselesaikan melalui persetujuan {$verifier->name} (perwakilan BOD).",
                    ]);

                $nextApproval = FormApproval::where('form_submission_id', $submission->id)
                    ->where('id', '!=', $currentApproval->id)
                    ->where('step_order', '>', $currentApproval->step_order)
                    ->where('status', FormApproval::STATUS_PENDING)
                    ->orderBy('step_order')
                    ->lockForUpdate()
                    ->first();
            } else {
                // Check if there are subsequent steps
                $nextApproval = FormApproval::where('form_submission_id', $submission->id)
                    ->where('step_order', $submission->current_step_order + 1)
                    ->lockForUpdate()
                    ->first();
            }

            $previousStatus = $submission->status;

            if (!$nextApproval && $isHrRealisasiStep) {
                // HR completed Realisasi: route to optional chosen BOD(s) first (e.g., if realisasi > pengajuan), then Finance Manager
                $financeManager = app(WorkflowResolutionService::class)->findFinanceManager();
                if (!$financeManager) {
                    throw new Exception("Pejabat Finance Manager belum ditentukan dalam sistem untuk menerima Realisasi Dana.");
                }

                $nextOrder = $currentApproval->step_order + 1;
                $createdNextSteps = [];

                $realisasiUseBod = strtolower(trim((string) ($submission->getValue('realisasi_use_bod') ?? 'tidak'))) === 'ya';
                if ($realisasiUseBod) {
                    $rawBodIds = $submission->getValue('realisasi_bod_user_ids');
                    $decodedBodIds = is_string($rawBodIds) ? json_decode($rawBodIds, true) : $rawBodIds;
                    $bodIds = collect(is_array($decodedBodIds) ? $decodedBodIds : [])
                        ->map(fn ($id): int => (int) $id)
                        ->filter(fn (int $id): bool => $id > 0)
                        ->unique()
                        ->values();

                    if ($bodIds->isNotEmpty()) {
                        $bodUsersById = User::with(['position', 'division'])
                            ->whereIn('id', $bodIds->all())
                            ->where('is_active', true)
                            ->get()
                            ->keyBy('id');

                        foreach ($bodIds as $bodId) {
                            $bodUser = $bodUsersById->get($bodId);
                            if (!$bodUser || !$bodUser->isBod()) {
                                continue;
                            }

                            $createdNextSteps[] = FormApproval::create([
                                'form_submission_id' => $submission->id,
                                'step_order' => $nextOrder++,
                                'step_name' => 'Persetujuan Realisasi - BOD (' . $bodUser->name . ')',
                                'user_id' => $bodUser->id,
                                'verifier_name' => $bodUser->name,
                                'verifier_employee_id' => $bodUser->employee_id ?? 'N/A',
                                'verifier_position' => $bodUser->position?->name ?? 'Direksi',
                                'verifier_division' => $bodUser->division?->name ?? 'Direksi & Dewan Komisaris',
                                'status' => FormApproval::STATUS_PENDING,
                            ]);
                        }
                    }
                }

                $createdNextSteps[] = FormApproval::create([
                    'form_submission_id' => $submission->id,
                    'step_order' => $nextOrder,
                    'step_name' => 'Persetujuan Realisasi - Finance Manager',
                    'user_id' => $financeManager->id,
                    'verifier_name' => $financeManager->name,
                    'verifier_employee_id' => $financeManager->employee_id ?? 'N/A',
                    'verifier_position' => $financeManager->position?->name ?? 'FAT Manager',
                    'verifier_division' => $financeManager->division?->name ?? 'Divisi Keuangan & Akuntansi (FAT)',
                    'status' => FormApproval::STATUS_PENDING,
                ]);

                $nextApproval = $createdNextSteps[0];
                $submission->total_steps = max((int) $submission->total_steps, $nextOrder);
            } elseif (!$nextApproval && $this->shouldTriggerFprdHrRealisasiPhase($submission, $currentApproval)) {
                // Finance approved Pengajuan-only FPRD -> return document to HR for Realisasi entry
                $hcm = app(WorkflowResolutionService::class)->findHumanCapitalManager();
                if ($hcm) {
                    $nextOrder = $currentApproval->step_order + 1;
                    $nextApproval = FormApproval::create([
                        'form_submission_id' => $submission->id,
                        'step_order' => $nextOrder,
                        'step_name' => 'Pengisian Realisasi Dana (HR)',
                        'user_id' => $hcm->id,
                        'verifier_name' => $hcm->name,
                        'verifier_employee_id' => $hcm->employee_id ?? 'N/A',
                        'verifier_position' => $hcm->position?->name ?? 'Human Capital Manager',
                        'verifier_division' => $hcm->division?->name ?? 'Divisi Human Capital & Umum',
                        'status' => FormApproval::STATUS_PENDING,
                    ]);
                    $submission->total_steps = max((int) $submission->total_steps, $nextOrder);
                }
            }

            if ($nextApproval) {
                // Advance to next step
                $submission->current_step_order = (int) $nextApproval->step_order;
                $submission->status = FormSubmission::STATUS_IN_REVIEW;
                $submission->save();

                // Activate next step (and for FBAP entering BOD stage, activate ALL BOD steps simultaneously)
                $nextApproval->status = FormApproval::STATUS_IN_REVIEW;
                $nextApproval->received_at = now();
                $nextApproval->save();

                $nextVerifier = User::find($nextApproval->user_id);

                // Notifications
                NotificationService::notifyStepApproved($submission, $verifier->name, $currentApproval->step_name, $nextVerifier);
                if ($nextVerifier) {
                    NotificationService::notifyVerifierAssigned($submission, $nextVerifier, $nextApproval->step_name);
                }

                if ($isFbapForm && str_contains(strtolower((string) $nextApproval->step_name), 'bod')) {
                    $siblingBodSteps = FormApproval::where('form_submission_id', $submission->id)
                        ->where('id', '!=', $nextApproval->id)
                        ->where('step_name', 'like', '%BOD%')
                        ->where('status', FormApproval::STATUS_PENDING)
                        ->lockForUpdate()
                        ->get();

                    foreach ($siblingBodSteps as $bodStep) {
                        $bodStep->status = FormApproval::STATUS_IN_REVIEW;
                        $bodStep->received_at = now();
                        $bodStep->save();

                        $bodUser = User::find($bodStep->user_id);
                        if ($bodUser) {
                            NotificationService::notifyVerifierAssigned($submission, $bodUser, $bodStep->step_name);
                        }
                    }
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
            $submission = FormSubmission::with(['formType', 'approvals'])->where('id', $submission->id)->lockForUpdate()->firstOrFail();

            if (!in_array($submission->status, [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW])) {
                throw new Exception("Dokumen ini tidak dalam status menunggu persetujuan.");
            }

            if (FormApproval::canUserBypassStep1AsFbapGm($submission, $verifier)) {
                $bypassedStep1 = FormApproval::where('form_submission_id', $submission->id)
                    ->where('step_order', 1)
                    ->lockForUpdate()
                    ->firstOrFail();

                $bypassedStep1->status = FormApproval::STATUS_SKIPPED;
                $bypassedStep1->decided_at = now();
                $bypassedStep1->notes = 'Dilewati karena penolakan langsung oleh General Manager.';
                $bypassedStep1->save();

                $submission->current_step_order = 2;
                $submission->save();
            }

            $parallelFbapBod = FormApproval::canUserActOnFbapBodStage($submission, $verifier);
            $currentApproval = $parallelFbapBod
                ? FormApproval::where('id', $parallelFbapBod->id)->lockForUpdate()->firstOrFail()
                : FormApproval::where('form_submission_id', $submission->id)
                    ->where('step_order', $submission->current_step_order)
                    ->lockForUpdate()
                    ->firstOrFail();

            if ($currentApproval->user_id !== $verifier->id && !$verifier->hasRole('Super Administrator') && !$parallelFbapBod) {
                throw new Exception("Anda tidak memiliki kewenangan untuk menolak dokumen pada tahapan ini.");
            }

            $previousStatus = $submission->status;

            // Update current step to rejected
            $currentApproval->status = FormApproval::STATUS_REJECTED;
            $currentApproval->decided_at = now();
            $currentApproval->rejection_reason = $rejectionReason;
            $currentApproval->ip_address = request()->ip();
            $currentApproval->save();

            // Set all other pending/in-review steps (subsequent or parallel BOD siblings) to skipped
            FormApproval::where('form_submission_id', $submission->id)
                ->where('id', '!=', $currentApproval->id)
                ->whereIn('status', [FormApproval::STATUS_PENDING, FormApproval::STATUS_IN_REVIEW])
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
     * Resolve reassignment eligibility and allowed replacement candidates for a single FormApproval step.
     *
     * @return array{
     *     can_reassign: bool,
     *     reason_blocked: ?string,
     *     target_role_label: string,
     *     candidates: \Illuminate\Support\Collection<int, User>
     * }
     */
    public function getReassignmentContext(FormApproval $approval): array
    {
        $approval->loadMissing(['user.position', 'user.division', 'submission']);
        $submission = $approval->submission;

        if (!$submission || in_array($submission->status, [
            FormSubmission::STATUS_DRAFT,
            FormSubmission::STATUS_COMPLETED,
            FormSubmission::STATUS_REJECTED,
            FormSubmission::STATUS_VOID,
        ], true)) {
            return [
                'can_reassign' => false,
                'reason_blocked' => 'Dokumen sudah selesai, ditolak, atau dibatalkan.',
                'target_role_label' => '-',
                'candidates' => collect(),
            ];
        }

        if (in_array($approval->status, [
            FormApproval::STATUS_APPROVED,
            FormApproval::STATUS_REJECTED,
            FormApproval::STATUS_SKIPPED,
        ], true)) {
            return [
                'can_reassign' => false,
                'reason_blocked' => 'Tahapan approval sudah selesai diproses.',
                'target_role_label' => '-',
                'candidates' => collect(),
            ];
        }

        $currentUser = $approval->user;
        $stepLower = strtolower((string) $approval->step_name);
        $posLower = strtolower((string) ($approval->verifier_position ?: ($currentUser?->position?->name ?? '')));

        // Pemohon, Pegawai Pengganti, and HR & Regulatory cannot be reassigned
        $isBlockedRole = str_contains($stepLower, 'pemohon')
            || str_contains($stepLower, 'pengganti')
            || str_contains($stepLower, 'serah terima')
            || str_contains($stepLower, 'hr')
            || str_contains($stepLower, 'human capital')
            || str_contains($stepLower, 'hcm')
            || str_contains($posLower, 'hr')
            || str_contains($posLower, 'human capital')
            || ($currentUser?->isHr() ?? false);

        if ($isBlockedRole) {
            return [
                'can_reassign' => false,
                'reason_blocked' => 'Pemohon, Pegawai Pengganti, dan HR & Regulatory tidak dapat dialihkan.',
                'target_role_label' => '-',
                'candidates' => collect(),
            ];
        }

        $isBod = ($currentUser?->isBod() ?? false)
            || (!str_contains($posLower, 'sekretaris') && (
                str_contains($posLower, 'direktur')
                || str_contains($posLower, 'komisaris')
                || str_contains($stepLower, 'bod')
                || str_contains($stepLower, 'direksi')
            ));

        $isGm = !$isBod && (
            ($currentUser?->isGeneralManager() ?? false)
            || str_contains($posLower, 'general manager')
            || preg_match('/\bgm\b/i', $stepLower) === 1
        );

        $isManager = !$isBod && !$isGm && (
            str_contains($posLower, 'manager')
            || str_contains($stepLower, 'manager')
        );

        if (!$isBod && !$isGm && !$isManager) {
            return [
                'can_reassign' => false,
                'reason_blocked' => 'Jabatan pada tahapan ini tidak termasuk kategori pengalihan (BOD/GM/Manager).',
                'target_role_label' => '-',
                'candidates' => collect(),
            ];
        }

        $divisionId = $currentUser?->division_id;
        if (!$divisionId && !empty($approval->verifier_division)) {
            $divisionId = \App\Models\Division::where('name', $approval->verifier_division)->value('id');
        }

        $activeUsers = User::with(['position', 'division'])
            ->where('is_active', true)
            ->where('id', '!=', (int) $approval->user_id)
            ->where('id', '!=', (int) $submission->user_id)
            ->orderBy('name')
            ->get();

        if ($isBod) {
            $targetRoleLabel = 'BOD / Direksi';
            $candidates = $activeUsers->filter(fn (User $u): bool => $u->isBod())->values();
        } elseif ($isManager) {
            $targetRoleLabel = 'General Manager (Divisi yang sama)';
            $candidates = $activeUsers->filter(function (User $u) use ($divisionId): bool {
                return $divisionId !== null
                    && (int) $u->division_id === (int) $divisionId
                    && $u->isGeneralManager();
            })->values();
        } else {
            // Current approver is GM -> replaced by Manager from the same division
            $targetRoleLabel = 'Manager (Divisi yang sama)';
            $candidates = $activeUsers->filter(function (User $u) use ($divisionId): bool {
                $pName = strtolower((string) ($u->position?->name ?? ''));
                return $divisionId !== null
                    && (int) $u->division_id === (int) $divisionId
                    && str_contains($pName, 'manager')
                    && !$u->isGeneralManager()
                    && !$u->isHr()
                    && !$u->isBod();
            })->values();
        }

        return [
            'can_reassign' => true,
            'reason_blocked' => null,
            'target_role_label' => $targetRoleLabel,
            'candidates' => $candidates,
        ];
    }

    /**
     * Reassign verifier (Admin-only feature with strict role & division validation).
     */
    public function reassignVerifier(FormApproval $approval, User $newVerifier, User $admin, string $reason): void
    {
        if (!$admin->isAdmin()) {
            throw new \Illuminate\Auth\Access\AuthorizationException('Hanya Administrator yang berwenang mengalihkan approval.');
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '') {
            throw new Exception('Alasan pengalihan wajib diisi.');
        }

        if (!$newVerifier->is_active) {
            throw new Exception('Akun pejabat pengganti tidak aktif.');
        }

        DB::transaction(function () use ($approval, $newVerifier, $admin, $cleanReason) {
            $lockedApproval = FormApproval::with(['submission', 'user.position', 'user.division'])
                ->lockForUpdate()
                ->findOrFail($approval->id);

            $context = $this->getReassignmentContext($lockedApproval);
            if (!$context['can_reassign']) {
                throw new Exception($context['reason_blocked'] ?? 'Tahapan approval ini tidak dapat dialihkan.');
            }

            $isEligible = $context['candidates']->contains(
                fn (User $candidate): bool => (int) $candidate->id === (int) $newVerifier->id
            );
            if (!$isEligible) {
                throw new Exception("Pejabat pengganti tidak sesuai dengan ketentuan ({$context['target_role_label']}).");
            }

            $newVerifier->loadMissing(['position', 'division']);

            $oldVerifierName = $lockedApproval->verifier_name;
            $oldVerifierPosition = $lockedApproval->verifier_position ?: ($lockedApproval->user?->position?->name ?? 'Pejabat Terkait');
            $oldVerifierDivision = $lockedApproval->verifier_division ?: ($lockedApproval->user?->division?->name ?? 'Kantor Pusat');

            $newPosition = $newVerifier->position?->name ?? 'Pejabat Terkait';
            $newDivision = $newVerifier->division?->name ?? 'Kantor Pusat';

            $lockedApproval->user_id = $newVerifier->id;
            $lockedApproval->verifier_name = $newVerifier->name;
            $lockedApproval->verifier_employee_id = $newVerifier->employee_id ?? 'N/A';
            $lockedApproval->verifier_position = $newPosition;
            $lockedApproval->verifier_division = $newDivision;
            $lockedApproval->save();

            $timelineComment = "Approval dialihkan dari {$oldVerifierName} ({$oldVerifierPosition}) kepada {$newVerifier->name} ({$newPosition}).";
            $documentNoteText = "Approval diganti dari {$oldVerifierName} ({$oldVerifierPosition}) menjadi {$newVerifier->name} ({$newPosition}) dengan persetujuan atasan.\n\nAlasan Pengalihan: {$cleanReason}";

            ApprovalHistory::create([
                'form_submission_id' => $lockedApproval->form_submission_id,
                'form_approval_id' => $lockedApproval->id,
                'user_id' => $admin->id,
                'action' => 'REASSIGN',
                'step_order' => $lockedApproval->step_order,
                'step_name' => $lockedApproval->step_name,
                'previous_status' => $lockedApproval->status,
                'new_status' => $lockedApproval->status,
                'comments' => $timelineComment,
                'metadata' => [
                    'old_name' => $oldVerifierName,
                    'old_position' => $oldVerifierPosition,
                    'old_division' => $oldVerifierDivision,
                    'new_name' => $newVerifier->name,
                    'new_position' => $newPosition,
                    'new_division' => $newDivision,
                    'admin_name' => $admin->name,
                    'reason' => $cleanReason,
                    'document_note' => $documentNoteText,
                ],
                'ip_address' => request()->ip(),
                'action_at' => now(),
            ]);

            // Notify immediately only if this step is currently active waiting for approval;
            // pending future steps will be notified automatically when their turn becomes active.
            if (
                $lockedApproval->status === FormApproval::STATUS_IN_REVIEW
                || (int) $lockedApproval->step_order === (int) $lockedApproval->submission->current_step_order
            ) {
                NotificationService::notifyVerifierAssigned(
                    $lockedApproval->submission,
                    $newVerifier,
                    $lockedApproval->step_name
                );
            }

            AuditLog::log(
                action: 'REASSIGN_VERIFIER',
                notes: "Admin {$admin->name} mengalihkan approval dokumen #{$lockedApproval->submission->document_number} tahap {$lockedApproval->step_name} dari {$oldVerifierName} ({$oldVerifierPosition}) kepada {$newVerifier->name} ({$newPosition}). Alasan: {$cleanReason}",
                auditable: $lockedApproval->submission,
                oldValues: [
                    'verifier_name' => $oldVerifierName,
                    'verifier_position' => $oldVerifierPosition,
                ],
                newValues: [
                    'verifier_name' => $newVerifier->name,
                    'verifier_position' => $newPosition,
                    'reason' => $cleanReason,
                ],
                documentNumber: $lockedApproval->submission->document_number
            );
        });
    }

    /**
     * Determine whether Finance approval of an FPRD Pengajuan should route back to HR for Realisasi entry.
     */
    protected function shouldTriggerFprdHrRealisasiPhase(FormSubmission $submission, FormApproval $justApprovedStep): bool
    {
        if (strtoupper((string) ($submission->formType?->code ?? '')) !== 'FPRD') {
            return false;
        }

        $stepLower = strtolower((string) ($justApprovedStep->step_name ?? ''));
        $posLower = strtolower((string) ($justApprovedStep->verifier_position ?? ''));

        if (str_contains($stepLower, 'realisasi')) {
            return false;
        }

        $isFinanceStep = str_contains($stepLower, 'finance')
            || str_contains($stepLower, 'fat manager')
            || str_contains($posLower, 'fat manager')
            || str_contains($posLower, 'finance manager');

        if (!$isFinanceStep) {
            return false;
        }

        $alreadyHasRealisasiPhase = $submission->approvals->contains(function (FormApproval $appr): bool {
            return str_contains(strtolower((string) ($appr->step_name ?? '')), 'realisasi');
        });
        if ($alreadyHasRealisasiPhase) {
            return false;
        }

        if (str_contains($stepLower, 'persetujuan pengajuan')) {
            return true;
        }

        $tahapRaw = $submission->getValue('tahap_dana');
        $tahapList = [];
        if (is_array($tahapRaw)) {
            $tahapList = array_map(static fn ($v): string => strtoupper(trim((string) $v)), $tahapRaw);
        } elseif (is_string($tahapRaw) && $tahapRaw !== '') {
            $decoded = json_decode($tahapRaw, true);
            $tahapList = is_array($decoded)
                ? array_map(static fn ($v): string => strtoupper(trim((string) $v)), $decoded)
                : [strtoupper(trim($tahapRaw))];
        }

        $hasRealisasiData = in_array('REALISASI', $tahapList, true)
            || trim((string) ($submission->getValue('realisasi_nominal') ?? '')) !== ''
            || trim((string) ($submission->getValue('realisasi_tanggal') ?? '')) !== '';

        return !$hasRealisasiData;
    }
}
