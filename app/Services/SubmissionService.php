<?php

namespace App\Services;

use App\Models\ApprovalHistory;
use App\Models\AuditLog;
use App\Models\FormApproval;
use App\Models\FormAttachment;
use App\Models\FormField;
use App\Models\FormMenu;
use App\Models\FormSubmission;
use App\Models\FormSubmissionValue;
use App\Models\FormType;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SubmissionService
{
    public function __construct(
        protected WorkflowResolutionService $workflowService,
        protected ?WorkCalendarService $calendarService = null,
        protected ?FormDelegationService $delegationService = null
    ) {
        $this->calendarService = $calendarService ?? app(WorkCalendarService::class);
        $this->delegationService = $delegationService ?? app(FormDelegationService::class);
    }

    /**
     * Generate unique sequential document number
     */
    public function generateDocumentNumber(FormType $formType): string
    {
        $prefix = trim((string)($formType->document_number_prefix ?: 'SLI/DOC'));
        $period = now()->timezone('Asia/Jakarta')->format('Ym'); // e.g. 202611

        $existingNumbers = FormSubmission::where('document_number', 'like', "{$prefix}/{$period}/%")
            ->pluck('document_number');

        $maxSequence = 0;
        foreach ($existingNumbers as $docNumber) {
            if (preg_match('/\/(\d+)$/', (string)$docNumber, $matches)) {
                $seqNum = (int)$matches[1];
                if ($seqNum > $maxSequence) {
                    $maxSequence = $seqNum;
                }
            }
        }

        $nextSequence = max($existingNumbers->count(), $maxSequence) + 1;
        $sequence = str_pad((string)$nextSequence, 4, '0', STR_PAD_LEFT);

        return "{$prefix}/{$period}/{$sequence}";
    }

    /**
     * Save submission as DRAFT
     */
    public function saveDraft(
        User $user,
        FormType $formType,
        array $formData,
        ?int $submissionId = null,
        ?string $title = null,
        array $uploadedFiles = [],
        array $removeAttachmentIds = []
    ): FormSubmission {
        return DB::transaction(function () use ($user, $formType, $formData, $submissionId, $title, $uploadedFiles, $removeAttachmentIds) {
            $submission = null;
            $isNew = false;

            if ($submissionId) {
                $submission = FormSubmission::where('id', $submissionId)
                    ->where(function ($q) use ($user): void {
                        $q->where('user_id', $user->id)
                            ->orWhere('created_by_user_id', $user->id);
                    })
                    ->where('status', FormSubmission::STATUS_DRAFT)
                    ->lockForUpdate()
                    ->firstOrFail();
            } else {
                $isNew = true;
                $submission = new FormSubmission();
                $submission->form_type_id = $formType->id;
                $submission->form_version = $formType->version;
                $submission->status = FormSubmission::STATUS_DRAFT;
                $submission->created_by_user_id = $user->id;
            }

            $oldRepId = $submission->exists ? $submission->represented_employee_id : null;
            $resolved = $this->applyRepresentedEmployeeSnapshot($submission, $user, $formType, $formData);
            $representedUser = $resolved['represented_user'];

            $submission->title = $title ?: ($formType->name . ' - ' . date('d/m/Y H:i'));
            $submission->save();

            // Save field values
            $this->saveFieldValues($submission, $formType, $formData);

            // Save attachments
            $this->saveAttachments($submission, $user, $uploadedFiles, $removeAttachmentIds);

            if (!$isNew && $oldRepId !== null && (int) $oldRepId !== (int) $representedUser->id) {
                $oldRepUser = User::find($oldRepId);
                ApprovalHistory::create([
                    'form_submission_id' => $submission->id,
                    'user_id' => $user->id,
                    'action' => 'UPDATE_REPRESENTED_EMPLOYEE',
                    'step_order' => 0,
                    'step_name' => 'Perubahan Identitas Atas Nama',
                    'previous_status' => 'draft',
                    'new_status' => 'draft',
                    'comments' => 'Perubahan identitas Atas Nama dari ' . ($oldRepUser?->name ?? ('User #' . $oldRepId)) . ' menjadi ' . $representedUser->name . '.',
                    'ip_address' => request()->ip(),
                    'action_at' => now(),
                ]);

                AuditLog::log(
                    action: 'UPDATE_REPRESENTED_EMPLOYEE',
                    notes: "Mengubah Atas Nama draft #{$submission->id} ({$formType->code}).",
                    auditable: $submission,
                    oldValues: ['represented_employee_id' => $oldRepId, 'represented_employee_name' => $oldRepUser?->name],
                    newValues: ['represented_employee_id' => $representedUser->id, 'represented_employee_name' => $representedUser->name]
                );
            }

            AuditLog::log(
                action: $isNew ? 'CREATE_DRAFT' : 'UPDATE_DRAFT',
                notes: ($isNew ? 'Menyimpan draft baru ' : 'Memperbarui draft ') . "formulir {$formType->name} atas nama {$representedUser->name}",
                auditable: $submission,
                newValues: [
                    'created_by_user_id' => $submission->created_by_user_id ?? $user->id,
                    'created_by_name' => $user->name,
                    'represented_employee_id' => $representedUser->id,
                    'represented_employee_name' => $representedUser->name,
                    'delegation_id' => $resolved['delegation_id'],
                    'form_menu' => $formType->code,
                ]
            );

            return $submission;
        });
    }

    /**
     * Submit form for approval
     */
    public function submit(
        User $user,
        FormType $formType,
        array $formData,
        ?int $submissionId = null,
        ?string $title = null,
        array $uploadedFiles = [],
        array $removeAttachmentIds = []
    ): FormSubmission {
        return DB::transaction(function () use ($user, $formType, $formData, $submissionId, $title, $uploadedFiles, $removeAttachmentIds) {
            $submission = null;

            if ($submissionId) {
                $submission = FormSubmission::where('id', $submissionId)
                    ->where(function ($q) use ($user): void {
                        $q->where('user_id', $user->id)
                            ->orWhere('created_by_user_id', $user->id);
                    })
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($submission->status !== FormSubmission::STATUS_DRAFT) {
                    throw new Exception("Dokumen ini sudah pernah disubmit dan tidak dapat disubmit ulang.");
                }
            } else {
                $submission = new FormSubmission();
                $submission->form_type_id = $formType->id;
                $submission->form_version = $formType->version;
                $submission->created_by_user_id = $user->id;
            }

            $oldRepId = $submission->exists ? $submission->represented_employee_id : null;
            $resolved = $this->applyRepresentedEmployeeSnapshot($submission, $user, $formType, $formData);
            $representedUser = $resolved['represented_user'];

            $this->validateFormTypeSpecificRules($formType, $formData, $representedUser);

            // Generate unique official document number
            $documentNumber = $this->generateDocumentNumber($formType);

            // Represented employee snapshot was already resolved above; attach submission metadata cleanly
            $submission->document_number = $documentNumber;
            $submission->status = FormSubmission::STATUS_WAITING_APPROVAL;
            $submission->submitted_by = $user->id;
            $submission->submitted_at = now();
            $submission->title = $title ?: ($formType->name . ' - ' . date('d/m/Y'));
            $submission->current_step_order = 1;
            $submission->approved_steps_count = 0;

            $submission->save();

            // Save values
            $this->saveFieldValues($submission, $formType, $formData);

            // Save attachments
            $this->saveAttachments($submission, $user, $uploadedFiles, $removeAttachmentIds);

            // Resolve approval steps (always resolves based on represented employee on document)
            $steps = $this->workflowService->resolveWorkflowForSubmission($submission);

            if (empty($steps)) {
                if ($representedUser->skip_level2_approval && $representedUser->skip_level3_approval) {
                    $submission->total_steps = 0;
                    $submission->current_step_order = 0;
                    $submission->approved_steps_count = 0;
                    $submission->status = FormSubmission::STATUS_COMPLETED;
                    $submission->completed_at = now();
                    $submission->save();

                    ApprovalHistory::create([
                        'form_submission_id' => $submission->id,
                        'user_id' => $user->id,
                        'action' => 'SUBMIT',
                        'step_order' => 0,
                        'step_name' => 'Pengajuan Dokumen (Tanpa Tahapan Lanjutan)',
                        'previous_status' => 'draft',
                        'new_status' => FormSubmission::STATUS_COMPLETED,
                        'comments' => 'Dokumen berhasil diajukan dan selesai otomatis karena Approval Level 2 dan Level 3 dilewati (opsional).',
                        'ip_address' => request()->ip(),
                        'action_at' => now(),
                    ]);

                    NotificationService::notifySubmissionCreated($submission);
                    NotificationService::notifyDocumentFullyApproved($submission);

                    AuditLog::log(
                        action: 'SUBMIT_DOCUMENT',
                        notes: "Pengajuan dokumen #{$documentNumber} berhasil disubmit atas nama {$representedUser->name} dan selesai otomatis (Approval Level 2 & 3 dilewati).",
                        auditable: $submission,
                        newValues: [
                            'created_by_user_id' => $submission->created_by_user_id ?? $user->id,
                            'created_by_name' => $user->name,
                            'represented_employee_id' => $representedUser->id,
                            'represented_employee_name' => $representedUser->name,
                            'delegation_id' => $resolved['delegation_id'],
                            'form_menu' => $formType->code,
                        ]
                    );

                    return $submission;
                }

                throw new Exception("Tidak dapat menentukan alur persetujuan untuk pengajuan ini. Hubungi Administrator.");
            }

            $submission->total_steps = count($steps);
            $submission->save();

            // Create approval records
            $firstVerifierUser = null;
            $firstStepName = '';
            $isFbapDirectBodStage = strtoupper((string) $formType->code) === 'FBAP'
                && !empty($steps)
                && str_contains(strtolower((string) ($steps[0]['step_name'] ?? '')), 'bod');
            $additionalInitialVerifiers = [];

            foreach ($steps as $index => $stepData) {
                $isActiveAtSubmit = $index === 0
                    || ($isFbapDirectBodStage && str_contains(strtolower((string) ($stepData['step_name'] ?? '')), 'bod'));

                $approval = FormApproval::create([
                    'form_submission_id' => $submission->id,
                    'step_order' => $stepData['step_order'],
                    'step_name' => $stepData['step_name'],
                    'user_id' => $stepData['user_id'],
                    'verifier_name' => $stepData['verifier_name'],
                    'verifier_employee_id' => $stepData['verifier_employee_id'],
                    'verifier_position' => $stepData['verifier_position'],
                    'verifier_division' => $stepData['verifier_division'],
                    'status' => $isActiveAtSubmit ? FormApproval::STATUS_IN_REVIEW : FormApproval::STATUS_PENDING,
                    'received_at' => $isActiveAtSubmit ? now() : null,
                ]);

                if ($index === 0) {
                    $firstVerifierUser = User::find($stepData['user_id']);
                    $firstStepName = $stepData['step_name'];
                } elseif ($isActiveAtSubmit) {
                    $additionalInitialVerifiers[] = [
                        'user' => User::find($stepData['user_id']),
                        'step_name' => $stepData['step_name'],
                    ];
                }
            }

            // Record initial history
            ApprovalHistory::create([
                'form_submission_id' => $submission->id,
                'user_id' => $user->id,
                'action' => 'SUBMIT',
                'step_order' => 1,
                'step_name' => 'Pengajuan Dokumen',
                'previous_status' => 'draft',
                'new_status' => FormSubmission::STATUS_WAITING_APPROVAL,
                'comments' => 'Dokumen berhasil diajukan dan dikirimkan ke verifier pertama.',
                'ip_address' => request()->ip(),
                'action_at' => now(),
            ]);

            // Notifications
            NotificationService::notifySubmissionCreated($submission);
            if ($firstVerifierUser) {
                NotificationService::notifyVerifierAssigned($submission, $firstVerifierUser, $firstStepName);
            }
            foreach ($additionalInitialVerifiers as $extra) {
                if ($extra['user']) {
                    NotificationService::notifyVerifierAssigned($submission, $extra['user'], (string) $extra['step_name']);
                }
            }

            // For FBAP with Manager (Step 1) + GM (Step 2), also notify GM so GM can bypass if Manager is unavailable
            if (strtoupper((string) $formType->code) === 'FBAP' && count($steps) >= 2) {
                $step1NameLower = strtolower((string) ($steps[0]['step_name'] ?? ''));
                $step2UserId = (int) ($steps[1]['user_id'] ?? 0);
                if (
                    str_contains($step1NameLower, 'manager')
                    && !str_contains($step1NameLower, 'general manager')
                    && $step2UserId > 0
                    && $step2UserId !== (int) ($firstVerifierUser?->id ?? 0)
                ) {
                    $gmUser = User::find($step2UserId);
                    if ($gmUser) {
                        NotificationService::notifyVerifierAssigned($submission, $gmUser, (string) ($steps[1]['step_name'] ?? 'Mengetahui Atasan (Bypass GM)'));
                    }
                }
            }

            // Audit Log
            if ($oldRepId !== null && (int) $oldRepId !== (int) $representedUser->id) {
                $oldRepUser = User::find($oldRepId);
                AuditLog::log(
                    action: 'UPDATE_REPRESENTED_EMPLOYEE',
                    notes: "Mengubah Atas Nama saat submit #{$documentNumber}.",
                    auditable: $submission,
                    oldValues: ['represented_employee_id' => $oldRepId, 'represented_employee_name' => $oldRepUser?->name],
                    newValues: ['represented_employee_id' => $representedUser->id, 'represented_employee_name' => $representedUser->name],
                    documentNumber: $documentNumber
                );
            }

            AuditLog::log(
                action: 'SUBMIT_DOCUMENT',
                notes: "Pengajuan dokumen #{$documentNumber} berhasil disubmit atas nama {$representedUser->name} dengan total {$submission->total_steps} tahapan persetujuan.",
                auditable: $submission,
                newValues: [
                    'created_by_user_id' => $submission->created_by_user_id ?? $user->id,
                    'created_by_name' => $user->name,
                    'represented_employee_id' => $representedUser->id,
                    'represented_employee_name' => $representedUser->name,
                    'delegation_id' => $resolved['delegation_id'],
                    'form_menu' => $formType->code,
                ],
                documentNumber: $documentNumber
            );

            return $submission;
        });
    }

    /**
     * Resolve authorized Represented Employee ("Atas Nama") and populate snapshot + audit fields cleanly.
     *
     * @return array{represented_user: User, delegation_id: ?int, is_delegated: bool}
     */
    protected function applyRepresentedEmployeeSnapshot(FormSubmission $submission, User $actor, FormType $formType, array $formData): array
    {
        $menu = FormMenu::resolveForFormType($formType);
        $requestedRepId = $formData['represented_employee_id'] ?? ($submission->exists ? $submission->represented_employee_id : null);

        $resolved = $this->delegationService->resolveRepresentedEmployee(
            actor: $actor,
            menu: $menu,
            requestedEmployeeId: $requestedRepId,
            existingSubmission: $submission->exists ? $submission : null
        );

        /** @var User $representedUser */
        $representedUser = $resolved['represented_user'];

        if (!$submission->created_by_user_id) {
            $submission->created_by_user_id = $actor->id;
        }

        $submission->updated_by_user_id = $actor->id;
        $submission->user_id = $representedUser->id;
        $submission->represented_employee_id = $representedUser->id;
        $submission->delegation_id = $resolved['delegation_id'];
        $submission->setRelation('user', $representedUser);

        $submission->submitter_name = $representedUser->name;
        $submission->submitter_employee_id = $representedUser->employee_id ?? 'SLI-EMP-' . $representedUser->id;
        $submission->submitter_division_name = $representedUser->division?->name;
        $submission->submitter_division_id = $representedUser->division_id;
        $submission->submitter_department_name = $representedUser->department?->name;
        $submission->submitter_department_id = $representedUser->department_id;
        $submission->submitter_position_name = $representedUser->position?->name;
        $submission->submitter_position_id = $representedUser->position_id;
        $submission->submitter_email = $representedUser->email;

        return [
            'represented_user' => $representedUser,
            'delegation_id' => $resolved['delegation_id'],
            'is_delegated' => $resolved['is_delegated'],
        ];
    }

    /**
     * Save dynamic form field values
     */
    protected function saveFieldValues(FormSubmission $submission, FormType $formType, array $formData): void
    {
        $fields = $formType->fields;

        $isoTglMulai = isset($formData['tanggal_mulai']) && is_scalar($formData['tanggal_mulai'])
            ? FormSubmission::normalizeDateIso((string) $formData['tanggal_mulai'])
            : null;
        $isoTglSelesai = isset($formData['tanggal_selesai']) && is_scalar($formData['tanggal_selesai'])
            ? FormSubmission::normalizeDateIso((string) $formData['tanggal_selesai'])
            : null;
        $normalizedTglMulai = $isoTglMulai ?? (isset($formData['tanggal_mulai']) && is_scalar($formData['tanggal_mulai']) ? (string) $formData['tanggal_mulai'] : null);
        $normalizedTglSelesai = $isoTglSelesai ?? (isset($formData['tanggal_selesai']) && is_scalar($formData['tanggal_selesai']) ? (string) $formData['tanggal_selesai'] : null);

        $calculatedFpcDays = null;
        if ($normalizedTglMulai && $normalizedTglSelesai && in_array($formType->code, ['FPC', 'FPI'], true)) {
            try {
                $calc = $this->calendarService->calculateLeaveDays($normalizedTglMulai, $normalizedTglSelesai);
                $calculatedFpcDays = (int) $calc['counted_days'];
            } catch (\Exception $e) {
                $calculatedFpcDays = null;
            }
        }

        foreach ($fields as $field) {
            // Check scope restrictions for employee selector
            if ($field->type === 'employee_selector' && ($field->scope_division || $field->scope_department)) {
                $selectedUserId = $formData[$field->name] ?? null;
                if ($selectedUserId) {
                    $selectedUser = User::find($selectedUserId);
                    if ($selectedUser && $field->scope_division && $selectedUser->division_id !== $submission->user->division_id) {
                        throw new Exception("Pemilihan pegawai pada field '{$field->label}' harus dari divisi yang sama ({$submission->user->division?->name}).");
                    }
                }
            }

            $rawVal = $formData[$field->name] ?? null;

            // Clear conditional "Lain-lain" transport text when "lainnya" is not selected
            if ($field->name === 'moda_transportasi_lainnya' && ($formData['moda_transportasi'] ?? '') !== 'lainnya') {
                $rawVal = '';
            }
            if ($field->name === 'transportasi_lainnya') {
                $selectedTrans = is_array($formData['transportasi'] ?? null) ? $formData['transportasi'] : [];
                if (!in_array('lainnya', $selectedTrans, true)) {
                    $rawVal = '';
                }
            }

            // Normalize date inputs (accepts dd/mm/yyyy or Y-m-d and stores canonical Y-m-d)
            if ($field->type === 'date' && is_scalar($rawVal)) {
                $isoDate = FormSubmission::normalizeDateIso((string) $rawVal);
                if ($isoDate !== null) {
                    $rawVal = $isoDate;
                }
            }

            if ($field->type === 'date_range' && is_array($rawVal)) {
                if (isset($rawVal['start']) && is_scalar($rawVal['start'])) {
                    $rawVal['start'] = FormSubmission::normalizeDateIso((string) $rawVal['start']) ?? $rawVal['start'];
                }
                if (isset($rawVal['end']) && is_scalar($rawVal['end'])) {
                    $rawVal['end'] = FormSubmission::normalizeDateIso((string) $rawVal['end']) ?? $rawVal['end'];
                }
            }

            // Normalize time inputs into 24-hour HH:mm format
            if ($field->type === 'time' && is_scalar($rawVal)) {
                $normalizedTime = FormSubmission::normalizeTime24h((string) $rawVal);
                if ($normalizedTime !== null) {
                    $rawVal = $normalizedTime;
                }
            }

            // Normalize scalar currency inputs into canonical numeric string
            if ($field->type === 'currency' && $rawVal !== null && $rawVal !== '' && is_scalar($rawVal)) {
                $rawVal = (string) FormSubmission::parseNumericValue($rawVal);
            }

            // Auto-calculate jumlah_hari if tanggal_mulai & tanggal_selesai are present
            if ($field->name === 'jumlah_hari') {
                if ($calculatedFpcDays !== null) {
                    $rawVal = (string) $calculatedFpcDays;
                } elseif ($normalizedTglMulai && $normalizedTglSelesai) {
                    try {
                        $start = \Carbon\Carbon::parse($normalizedTglMulai)->startOfDay();
                        $end = \Carbon\Carbon::parse($normalizedTglSelesai)->startOfDay();
                        if ($end->gte($start)) {
                            $rawVal = (string) ($start->diffInDays($end) + 1);
                        } else {
                            $rawVal = '0';
                        }
                    } catch (\Exception $e) {
                        // ignore and use rawVal
                    }
                }
            }

            // Auto-calculate sisa_cuti for Form Cuti (FPC)
            if ($field->name === 'sisa_cuti') {
                $leaveYear = $isoTglMulai ? (int) substr($isoTglMulai, 0, 4) : (int) date('Y');
                $user = $submission->user ?: User::find($submission->user_id);
                if ($user) {
                    $priorUsed = $user->getUsedAnnualLeaveDays($leaveYear, $submission->id);
                    $reqDays = $calculatedFpcDays ?? (int) ($formData['jumlah_hari'] ?? 0);
                    $jenisCuti = isset($formData['jenis_cuti']) && is_scalar($formData['jenis_cuti'])
                        ? strtolower(trim((string) $formData['jenis_cuti']))
                        : 'tahunan';
                    $deductsAnnual = ($jenisCuti === '' || $jenisCuti === 'tahunan');
                    $quota = $user->getAnnualLeaveQuota($leaveYear);
                    $rawVal = (string) ($quota - $priorUsed - ($deductsAnnual ? $reqDays : 0));
                }
            }

            // Auto-calculate total_jam_lembur for FLH
            if ($field->name === 'total_jam_lembur') {
                $jm = FormSubmission::normalizeTime24h(isset($formData['jam_mulai']) && is_scalar($formData['jam_mulai']) ? (string) $formData['jam_mulai'] : null);
                $js = FormSubmission::normalizeTime24h(isset($formData['jam_selesai']) && is_scalar($formData['jam_selesai']) ? (string) $formData['jam_selesai'] : null);
                if ($jm && $js) {
                    try {
                        [$sh, $sm] = array_map('intval', explode(':', $jm));
                        [$eh, $em] = array_map('intval', explode(':', $js));
                        $diffMin = ($eh * 60 + $em) - ($sh * 60 + $sm);
                        if ($diffMin < 0) {
                            $diffMin += 24 * 60;
                        }
                        $hours = intdiv($diffMin, 60);
                        $mins = $diffMin % 60;
                        $rawVal = $mins > 0 ? "{$hours} Jam {$mins} Menit" : "{$hours} Jam";
                    } catch (\Exception $e) {}
                }
            }

            // Auto-calculate travel allowance fields for FBPD
            if ($field->name === 'total_uang_makan') {
                $hm = FormSubmission::parseNumericValue($formData['hari_uang_makan'] ?? 0);
                $tm = FormSubmission::parseNumericValue($formData['tarif_uang_makan'] ?? 0);
                $rawVal = (string)($hm * $tm);
            }
            if ($field->name === 'total_uang_transport') {
                $ht = FormSubmission::parseNumericValue($formData['hari_uang_transport'] ?? 0);
                $tt = FormSubmission::parseNumericValue($formData['tarif_uang_transport'] ?? 0);
                $rawVal = (string)($ht * $tt);
            }
            if ($field->name === 'total_biaya_dinas') {
                $hm = FormSubmission::parseNumericValue($formData['hari_uang_makan'] ?? 0);
                $tm = FormSubmission::parseNumericValue($formData['tarif_uang_makan'] ?? 0);
                $ht = FormSubmission::parseNumericValue($formData['hari_uang_transport'] ?? 0);
                $tt = FormSubmission::parseNumericValue($formData['tarif_uang_transport'] ?? 0);
                $dimukaExtra = FormSubmission::parseNumericValue($formData['nominal_pembayaran_dimuka'] ?? 0);
                $lain = FormSubmission::sumRepeaterNominal($formData['biaya_lain_lain'] ?? 0);
                $reimburse = FormSubmission::parseNumericValue($formData['nominal_reimbursement'] ?? 0);
                $rawVal = (string) (($hm * $tm) + ($ht * $tt) + $dimukaExtra + $lain + $reimburse);
            }

            // Auto-sum total_biaya from rincian_biaya repeater for FPP
            if ($field->name === 'total_biaya' && isset($formData['rincian_biaya'])) {
                $rawVal = (string) FormSubmission::sumRepeaterNominal($formData['rincian_biaya']);
            }

            // Clean completely empty rows and normalize repeater date/time/currency cells in table_repeater
            if ($field->type === 'table_repeater' && is_array($rawVal)) {
                $repDateCols = [];
                $repTimeCols = [];
                $repCurrencyCols = [];
                if (is_array($field->repeater_columns)) {
                    foreach ($field->repeater_columns as $rc) {
                        if (empty($rc['name'])) {
                            continue;
                        }
                        $rcName = (string) $rc['name'];
                        $rcType = (string) ($rc['type'] ?? 'text');
                        if ($rcType === 'date') {
                            $repDateCols[] = $rcName;
                        } elseif ($rcType === 'time') {
                            $repTimeCols[] = $rcName;
                        } elseif ($rcType === 'currency') {
                            $repCurrencyCols[] = $rcName;
                        }
                    }
                }

                $cleaned = [];
                foreach ($rawVal as $row) {
                    if (is_array($row)) {
                        $hasValue = false;
                        foreach ($row as $colKey => $cellVal) {
                            if ($cellVal !== null && $cellVal !== '') {
                                $hasValue = true;
                                $colStr = (string) $colKey;
                                if (in_array($colStr, $repDateCols, true) || FormSubmission::isDateFieldOrName(null, $colStr)) {
                                    $isoCell = FormSubmission::normalizeDateIso((string) $cellVal);
                                    if ($isoCell !== null) {
                                        $row[$colKey] = $isoCell;
                                    }
                                } elseif (in_array($colStr, $repTimeCols, true) || FormSubmission::isTimeFieldOrName(null, $colStr)) {
                                    $normTime = FormSubmission::normalizeTime24h((string) $cellVal);
                                    if ($normTime !== null) {
                                        $row[$colKey] = $normTime;
                                    }
                                } elseif (in_array($colStr, $repCurrencyCols, true) || in_array($colStr, ['nominal', 'biaya', 'subtotal'], true)) {
                                    $row[$colKey] = (string) FormSubmission::parseNumericValue($cellVal);
                                }
                            }
                        }
                        if ($hasValue) {
                            $cleaned[] = $row;
                        }
                    }
                }
                $rawVal = $cleaned;
            }

            $storedValue = is_array($rawVal) ? json_encode($rawVal) : (string)$rawVal;

            FormSubmissionValue::updateOrCreate(
                [
                    'form_submission_id' => $submission->id,
                    'field_name' => $field->name,
                ],
                [
                    'form_field_id' => $field->id,
                    'field_label' => $field->label,
                    'value' => $storedValue,
                ]
            );
        }

        // Ensure sisa_cuti is saved for FPC even if not explicitly in dynamic fields
        if ($formType->code === 'FPC' && !$fields->contains('name', 'sisa_cuti')) {
            $leaveYear = $isoTglMulai ? (int) substr($isoTglMulai, 0, 4) : (int) date('Y');
            $user = $submission->user ?: User::find($submission->user_id);
            if ($user) {
                $priorUsed = $user->getUsedAnnualLeaveDays($leaveYear, $submission->id);
                $reqDays = 0;
                if ($normalizedTglMulai && $normalizedTglSelesai) {
                    try {
                        $start = \Carbon\Carbon::parse($normalizedTglMulai)->startOfDay();
                        $end = \Carbon\Carbon::parse($normalizedTglSelesai)->startOfDay();
                        if ($end->gte($start)) {
                            $reqDays = $start->diffInDays($end) + 1;
                        }
                    } catch (\Exception $e) {}
                }
                $quota = $user->getAnnualLeaveQuota($leaveYear);
                $sisa = $quota - $priorUsed - $reqDays;
                FormSubmissionValue::updateOrCreate(
                    [
                        'form_submission_id' => $submission->id,
                        'field_name' => 'sisa_cuti',
                    ],
                    [
                        'form_field_id' => null,
                        'field_label' => 'Sisa Cuti Pada Tahun Berjalan',
                        'value' => (string)$sisa,
                    ]
                );
            }
        }

        // Persist optional multi-BOD selection for Form Pengajuan dan Realisasi Dana (FPRD)
        if ($formType->code === 'FPRD' && (array_key_exists('fprd_use_bod', $formData) || array_key_exists('fprd_bod_user_ids', $formData))) {
            $useBod = strtolower(trim((string) ($formData['fprd_use_bod'] ?? 'tidak')));
            $useBod = in_array($useBod, ['ya', 'tidak'], true) ? $useBod : 'tidak';

            $rawBodIds = $useBod === 'ya' && is_array($formData['fprd_bod_user_ids'] ?? null)
                ? $formData['fprd_bod_user_ids']
                : [];
            $cleanBodIds = collect($rawBodIds)
                ->map(fn ($id): int => (int) $id)
                ->filter(fn (int $id): bool => $id > 0)
                ->unique()
                ->values()
                ->all();

            FormSubmissionValue::updateOrCreate(
                [
                    'form_submission_id' => $submission->id,
                    'field_name' => 'fprd_use_bod',
                ],
                [
                    'form_field_id' => null,
                    'field_label' => 'Gunakan Persetujuan BOD (Direksi)',
                    'value' => $useBod,
                ]
            );

            FormSubmissionValue::updateOrCreate(
                [
                    'form_submission_id' => $submission->id,
                    'field_name' => 'fprd_bod_user_ids',
                ],
                [
                    'form_field_id' => null,
                    'field_label' => 'BOD (Direksi) Penyetuju',
                    'value' => json_encode($cleanBodIds),
                ]
            );
        }
    }

    /**
     * Save uploaded file attachments and remove requested ones
     */
    public function saveAttachments(FormSubmission $submission, User $user, array $uploadedFiles = [], array $removeAttachmentIds = []): void
    {
        // 1. Remove deleted attachments if any
        if (!empty($removeAttachmentIds)) {
            $toRemove = FormAttachment::where('form_submission_id', $submission->id)
                ->whereIn('id', $removeAttachmentIds)
                ->get();

            foreach ($toRemove as $att) {
                if ($att->file_path && Storage::disk('public')->exists($att->file_path)) {
                    Storage::disk('public')->delete($att->file_path);
                }
                $att->delete();
            }
        }

        // 2. Save newly uploaded files (max 2MB verified in validation)
        foreach ($uploadedFiles as $file) {
            if ($file && $file->isValid()) {
                $path = $file->store('attachments/' . date('Ym'), 'public');
                FormAttachment::create([
                    'form_submission_id' => $submission->id,
                    'form_field_id' => null,
                    'file_name' => $file->getClientOriginalName(),
                    'file_path' => $path,
                    'file_size' => $file->getSize(),
                    'file_type' => $file->getClientMimeType() ?: $file->getClientOriginalExtension(),
                    'uploaded_by' => $user->id,
                ]);
            }
        }
    }

    /**
     * Delete document following strict business formula:
     * - approved_steps_count == 0: Allowed by creator / Super Admin
     * - approved_steps_count >= 1: STRICTLY FORBIDDEN
     */
    public function deleteDocument(FormSubmission $submission, User $user): bool
    {
        if (!$submission->canBeDeletedBy($user)) {
            $isFbap = strtoupper((string) ($submission->formType?->code ?? '')) === 'FBAP';
            $message = $isFbap
                ? 'DOKUMEN TERKUNCI: Anda tidak memiliki hak akses hapus dokumen atau tahapan persetujuan saat ini tidak mengizinkan penghapusan.'
                : 'DOKUMEN TERKUNCI: Pengajuan yang telah mendapatkan minimal satu persetujuan tidak dapat dihapus oleh siapapun sesuai kebijakan kepatuhan SLI.';
            throw new Exception($message);
        }

        return DB::transaction(function () use ($submission, $user) {
            $docNum = $submission->document_number ?? 'DRAFT-' . $submission->id;
            $formName = $submission->formType?->name;

            AuditLog::log(
                action: 'DELETE_DOCUMENT',
                notes: "Dokumen {$formName} (#{$docNum}) dihapus oleh {$user->name}. Kondisi: disetujui = {$submission->approved_steps_count} langkah.",
                auditable: $submission,
                oldValues: [
                    'id' => $submission->id,
                    'document_number' => $docNum,
                    'status' => $submission->status,
                    'approved_steps_count' => $submission->approved_steps_count,
                ]
            );

            // Clean attachments files
            foreach ($submission->attachments as $att) {
                if ($att->file_path && Storage::disk('public')->exists($att->file_path)) {
                    Storage::disk('public')->delete($att->file_path);
                }
            }

            $submission->delete();
            return true;
        });
    }

    /**
     * Void / Cancel document with permission check and mandatory reason
     */
    public function voidDocument(FormSubmission $submission, User $user, string $reason): FormSubmission
    {
        if (!$submission->canBeVoidedBy($user)) {
            throw new Exception("Anda tidak memiliki kewenangan untuk membatalkan (Void) dokumen ini.");
        }

        if (empty(trim($reason))) {
            throw new Exception("Alasan pembatalan (Void) wajib diisi secara lengkap.");
        }

        return DB::transaction(function () use ($submission, $user, $reason) {
            $oldStatus = $submission->status;
            $submission->status = FormSubmission::STATUS_VOID;
            $submission->voided_by = $user->id;
            $submission->voided_at = now();
            $submission->void_reason = $reason;
            $submission->save();

            // Cancel any pending approvals
            $submission->approvals()
                ->whereIn('status', ['pending', 'in_review'])
                ->update(['status' => 'skipped']);

            ApprovalHistory::create([
                'form_submission_id' => $submission->id,
                'user_id' => $user->id,
                'action' => 'VOID',
                'step_order' => $submission->current_step_order,
                'step_name' => 'Pembatalan Dokumen (Void)',
                'previous_status' => $oldStatus,
                'new_status' => FormSubmission::STATUS_VOID,
                'comments' => "Dokumen dibatalkan oleh {$user->name}. Alasan: {$reason}",
                'ip_address' => request()->ip(),
                'action_at' => now(),
            ]);

            NotificationService::notifyDocumentVoided($submission, $user->name, $reason);

            AuditLog::log(
                action: 'VOID_DOCUMENT',
                notes: "Dokumen #{$submission->document_number} dibatalkan (VOID) oleh {$user->name}. Alasan: {$reason}",
                auditable: $submission,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => FormSubmission::STATUS_VOID, 'void_reason' => $reason]
            );

            return $submission;
        });
    }

    /**
     * Allow HR to update all editable fields of a submitted form once it has entered the HR review stage,
     * while preserving the original submitter identity, approval workflow, and approval history.
     */
    public function updateByHr(
        User $actor,
        FormSubmission $submission,
        array $formData,
        ?string $title = null,
        array $uploadedFiles = [],
        array $removeAttachmentIds = []
    ): FormSubmission {
        return DB::transaction(function () use ($actor, $submission, $formData, $title, $uploadedFiles, $removeAttachmentIds) {
            $lockedSubmission = FormSubmission::with(['formType.fields', 'values', 'approvals', 'user'])
                ->lockForUpdate()
                ->findOrFail($submission->id);

            if (!$lockedSubmission->canBeEditedByHrAtHrStage($actor)) {
                throw new \Illuminate\Auth\Access\AuthorizationException(
                    'Hanya HR pada tahap pemeriksaan HR yang berwenang mengedit dokumen ini.'
                );
            }

            $formType = $lockedSubmission->formType;
            $representedUser = $lockedSubmission->user ?: User::findOrFail($lockedSubmission->user_id);

            $this->validateFormTypeSpecificRules($formType, $formData, $representedUser);

            $oldSnapshot = $lockedSubmission->values->pluck('value', 'field_name')->all();
            $oldTitle = $lockedSubmission->title;

            if ($title !== null && trim($title) !== '') {
                $lockedSubmission->title = trim($title);
            }
            $lockedSubmission->updated_by_user_id = $actor->id;
            $lockedSubmission->save();

            $this->saveFieldValues($lockedSubmission, $formType, $formData);
            $this->saveAttachments($lockedSubmission, $actor, $uploadedFiles, $removeAttachmentIds);

            $newSnapshot = $lockedSubmission->values()->pluck('value', 'field_name')->all();

            ApprovalHistory::create([
                'form_submission_id' => $lockedSubmission->id,
                'user_id' => $actor->id,
                'action' => 'HR_EDIT_SUBMISSION',
                'step_order' => (int) ($lockedSubmission->current_step_order ?? 1),
                'step_name' => 'Perubahan Data Formulir oleh HR',
                'previous_status' => $lockedSubmission->status,
                'new_status' => $lockedSubmission->status,
                'comments' => "Seluruh / sebagian data formulir diperbarui oleh HR ({$actor->name}) pada tahap HR.",
                'ip_address' => request()->ip(),
                'action_at' => now(),
            ]);

            AuditLog::log(
                action: 'HR_EDIT_SUBMISSION',
                notes: "HR ({$actor->name}) mengedit isi formulir #{$lockedSubmission->document_number} ({$formType->code}) pada tahap HR.",
                auditable: $lockedSubmission,
                oldValues: array_merge(['title' => $oldTitle], $oldSnapshot),
                newValues: array_merge(['title' => $lockedSubmission->title], $newSnapshot),
                documentNumber: $lockedSubmission->document_number
            );

            return $lockedSubmission->fresh(['formType.fields', 'values', 'attachments', 'approvals']);
        });
    }

    /**
     * Allow the original owner/creator of a submitted form to edit all fields and attachments
     * as long as no other approver has approved yet, preserving document number, owner, and workflow.
     */
    public function updateSubmittedByOwner(
        User $actor,
        FormSubmission $submission,
        array $formData,
        ?string $title = null,
        array $uploadedFiles = [],
        array $removeAttachmentIds = []
    ): FormSubmission {
        return DB::transaction(function () use ($actor, $submission, $formData, $title, $uploadedFiles, $removeAttachmentIds) {
            $lockedSubmission = FormSubmission::with(['formType.fields', 'values', 'approvals.user', 'user'])
                ->lockForUpdate()
                ->findOrFail($submission->id);

            if (
                $lockedSubmission->status === FormSubmission::STATUS_DRAFT
                || !$lockedSubmission->canBeEditedByOwnerBeforeApproval($actor)
            ) {
                throw new \Illuminate\Auth\Access\AuthorizationException(
                    'Pengajuan tidak dapat diubah karena sudah mendapatkan persetujuan dari approver atau bukan milik Anda.'
                );
            }

            $formType = $lockedSubmission->formType;
            $representedUser = $lockedSubmission->user ?: User::findOrFail($lockedSubmission->user_id);

            $this->validateFormTypeSpecificRules($formType, $formData, $representedUser);

            $oldSnapshot = $lockedSubmission->values->pluck('value', 'field_name')->all();
            $oldTitle = $lockedSubmission->title;

            if ($title !== null && trim($title) !== '') {
                $lockedSubmission->title = trim($title);
            }
            $lockedSubmission->updated_by_user_id = $actor->id;
            $lockedSubmission->save();

            $this->saveFieldValues($lockedSubmission, $formType, $formData);
            $this->saveAttachments($lockedSubmission, $actor, $uploadedFiles, $removeAttachmentIds);

            $newSnapshot = $lockedSubmission->values()->pluck('value', 'field_name')->all();

            ApprovalHistory::create([
                'form_submission_id' => $lockedSubmission->id,
                'user_id' => $actor->id,
                'action' => 'OWNER_EDIT_SUBMISSION',
                'step_order' => (int) ($lockedSubmission->current_step_order ?? 1),
                'step_name' => 'Perubahan Data Pengajuan oleh Pemohon',
                'previous_status' => $lockedSubmission->status,
                'new_status' => $lockedSubmission->status,
                'comments' => "Data atau lampiran pengajuan diperbarui oleh pemohon ({$actor->name}) sebelum adanya persetujuan.",
                'ip_address' => request()->ip(),
                'action_at' => now(),
            ]);

            $currentApproval = $lockedSubmission->approvals
                ->firstWhere('step_order', $lockedSubmission->current_step_order);
            if ($currentApproval && $currentApproval->user && (int) $currentApproval->user->id !== (int) $actor->id) {
                NotificationService::send(
                    recipient: $currentApproval->user,
                    title: "Pembaruan Data Pengajuan #{$lockedSubmission->document_number}",
                    message: "{$actor->name} memperbarui data atau lampiran pengajuan yang sedang menunggu persetujuan Anda.",
                    type: 'submission_updated',
                    submission: $lockedSubmission,
                    actionUrl: route('verifier.review', $lockedSubmission->id)
                );
            }

            AuditLog::log(
                action: 'OWNER_EDIT_SUBMISSION',
                notes: "Pemohon ({$actor->name}) mengedit isi/lampiran formulir #{$lockedSubmission->document_number} ({$formType->code}) sebelum adanya persetujuan.",
                auditable: $lockedSubmission,
                oldValues: array_merge(['title' => $oldTitle], $oldSnapshot),
                newValues: array_merge(['title' => $lockedSubmission->title], $newSnapshot),
                documentNumber: $lockedSubmission->document_number
            );

            return $lockedSubmission->fresh(['formType.fields', 'values', 'attachments', 'approvals']);
        });
    }

    /**
     * Validate form-type-specific field rules shared across submission and HR stage edits.
     */
    protected function validateFormTypeSpecificRules(FormType $formType, array $formData, User $representedUser): void
    {
        if (in_array($formType->code, ['FPC', 'FPI'], true)) {
            $isoMulai = isset($formData['tanggal_mulai']) && is_scalar($formData['tanggal_mulai'])
                ? FormSubmission::normalizeDateIso((string) $formData['tanggal_mulai'])
                : null;
            $isoSelesai = isset($formData['tanggal_selesai']) && is_scalar($formData['tanggal_selesai'])
                ? FormSubmission::normalizeDateIso((string) $formData['tanggal_selesai'])
                : null;

            if ($isoMulai !== null && $isoSelesai !== null) {
                $mulaiCarbon = \Carbon\Carbon::parse($isoMulai)->startOfDay();
                $selesaiCarbon = \Carbon\Carbon::parse($isoSelesai)->startOfDay();
                if ($selesaiCarbon->lt($mulaiCarbon)) {
                    $mulaiFmt = FormSubmission::formatDateDisplay($isoMulai);
                    $selesaiFmt = FormSubmission::formatDateDisplay($isoSelesai);
                    $noun = $formType->code === 'FPI' ? 'Izin' : 'Cuti';
                    throw new Exception("Tanggal Selesai {$noun} ({$selesaiFmt}) tidak boleh lebih awal dari Tanggal Mulai {$noun} ({$mulaiFmt}).");
                }
            }
        }

        if ($formType->code === 'FPD' && ($formData['moda_transportasi'] ?? '') === 'lainnya') {
            if (trim((string) ($formData['moda_transportasi_lainnya'] ?? '')) === '') {
                throw new Exception('Harap sebutkan keterangan moda transportasi lainnya.');
            }
        }

        if ($formType->code === 'FBPD') {
            $selectedTrans = is_array($formData['transportasi'] ?? null) ? $formData['transportasi'] : [];
            if (in_array('lainnya', $selectedTrans, true) && trim((string) ($formData['transportasi_lainnya'] ?? '')) === '') {
                throw new Exception('Harap sebutkan keterangan transportasi lain-lain.');
            }

            $selectedPenginapan = is_array($formData['penginapan'] ?? null) ? $formData['penginapan'] : [];
            if (in_array('lainnya', $selectedPenginapan, true) && trim((string) ($formData['penginapan_lainnya'] ?? '')) === '') {
                throw new Exception('Harap sebutkan keterangan penginapan lain-lain.');
            }

            if (!empty($formData['persetujuan_ketentuan_fbpd_required'])) {
                $agreed = is_array($formData['persetujuan_ketentuan_fbpd'] ?? null)
                    ? $formData['persetujuan_ketentuan_fbpd']
                    : [];
                if (!in_array('setuju', $agreed, true)) {
                    throw new Exception('Harap centang persetujuan Ketentuan dan Kewajiban Perjalanan Dinas sebelum mengajukan.');
                }
            }
        }

        if ($formType->code === 'FPRD' && strtolower(trim((string) ($formData['fprd_use_bod'] ?? ''))) === 'ya') {
            $rawBodIds = is_array($formData['fprd_bod_user_ids'] ?? null) ? $formData['fprd_bod_user_ids'] : [];
            $validBodIds = collect($rawBodIds)
                ->map(fn ($id): int => (int) $id)
                ->filter(fn (int $id): bool => $id > 0 && $id !== $representedUser->id)
                ->unique()
                ->values();

            if ($validBodIds->isEmpty()) {
                throw new Exception('Pilih minimal satu BOD (Direksi) yang menyetujui jika menggunakan persetujuan BOD.');
            }
        }
    }
}
