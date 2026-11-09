<?php

namespace App\Services;

use App\Models\ApprovalHistory;
use App\Models\AuditLog;
use App\Models\FormApproval;
use App\Models\FormAttachment;
use App\Models\FormField;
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
        protected WorkflowResolutionService $workflowService
    ) {}

    /**
     * Generate unique sequential document number
     */
    public function generateDocumentNumber(FormType $formType): string
    {
        $prefix = $formType->document_number_prefix ?: 'SLI/DOC';
        $period = date('Ym'); // e.g. 202611

        // Count existing submissions with this prefix in this period to get sequential number
        $count = FormSubmission::where('document_number', 'like', "{$prefix}/{$period}/%")
            ->count();

        $sequence = str_pad((string)($count + 1), 4, '0', STR_PAD_LEFT);

        return "{$prefix}/{$period}/{$sequence}";
    }

    /**
     * Save submission as DRAFT
     */
    public function saveDraft(User $user, FormType $formType, array $formData, ?int $submissionId = null, ?string $title = null): FormSubmission
    {
        return DB::transaction(function () use ($user, $formType, $formData, $submissionId, $title) {
            $submission = null;
            $isNew = false;

            if ($submissionId) {
                $submission = FormSubmission::where('id', $submissionId)
                    ->where('user_id', $user->id)
                    ->where('status', FormSubmission::STATUS_DRAFT)
                    ->lockForUpdate()
                    ->firstOrFail();
            } else {
                $isNew = true;
                $submission = new FormSubmission();
                $submission->user_id = $user->id;
                $submission->form_type_id = $formType->id;
                $submission->form_version = $formType->version;
                $submission->status = FormSubmission::STATUS_DRAFT;
            }

            // Always snapshot submitter identity from active logged in user
            $submission->submitter_name = $user->name;
            $submission->submitter_employee_id = $user->employee_id ?? 'SLI-EMP-' . $user->id;
            $submission->submitter_division_name = $user->division?->name;
            $submission->submitter_division_id = $user->division_id;
            $submission->submitter_department_name = $user->department?->name;
            $submission->submitter_department_id = $user->department_id;
            $submission->submitter_position_name = $user->position?->name;
            $submission->submitter_position_id = $user->position_id;
            $submission->submitter_email = $user->email;
            $submission->title = $title ?: ($formType->name . ' - ' . date('d/m/Y H:i'));

            $submission->save();

            // Save field values
            $this->saveFieldValues($submission, $formType, $formData);

            AuditLog::log(
                action: $isNew ? 'CREATE_DRAFT' : 'UPDATE_DRAFT',
                notes: "Pengguna menyimpan draft dokumen formulir {$formType->name}",
                auditable: $submission
            );

            return $submission;
        });
    }

    /**
     * Submit form for approval
     */
    public function submit(User $user, FormType $formType, array $formData, ?int $submissionId = null, ?string $title = null): FormSubmission
    {
        return DB::transaction(function () use ($user, $formType, $formData, $submissionId, $title) {
            $submission = null;

            if ($submissionId) {
                $submission = FormSubmission::where('id', $submissionId)
                    ->where('user_id', $user->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($submission->status !== FormSubmission::STATUS_DRAFT) {
                    throw new Exception("Dokumen ini sudah pernah disubmit dan tidak dapat disubmit ulang.");
                }
            } else {
                $submission = new FormSubmission();
                $submission->user_id = $user->id;
                $submission->form_type_id = $formType->id;
                $submission->form_version = $formType->version;
            }

            // Generate unique official document number
            $documentNumber = $this->generateDocumentNumber($formType);

            // Submitter snapshot
            $submission->document_number = $documentNumber;
            $submission->status = FormSubmission::STATUS_WAITING_APPROVAL;
            $submission->submitted_by = $user->id;
            $submission->submitted_at = now();
            $submission->submitter_name = $user->name;
            $submission->submitter_employee_id = $user->employee_id ?? 'SLI-EMP-' . $user->id;
            $submission->submitter_division_name = $user->division?->name;
            $submission->submitter_division_id = $user->division_id;
            $submission->submitter_department_name = $user->department?->name;
            $submission->submitter_department_id = $user->department_id;
            $submission->submitter_position_name = $user->position?->name;
            $submission->submitter_position_id = $user->position_id;
            $submission->submitter_email = $user->email;
            $submission->title = $title ?: ($formType->name . ' - ' . date('d/m/Y'));
            $submission->current_step_order = 1;
            $submission->approved_steps_count = 0;

            $submission->save();

            // Save values
            $this->saveFieldValues($submission, $formType, $formData);

            // Resolve approval steps
            $steps = $this->workflowService->resolveWorkflowForSubmission($submission);

            if (empty($steps)) {
                throw new Exception("Tidak dapat menentukan alur persetujuan untuk pengajuan ini. Hubungi Administrator.");
            }

            $submission->total_steps = count($steps);
            $submission->save();

            // Create approval records
            $firstVerifierUser = null;
            $firstStepName = '';

            foreach ($steps as $index => $stepData) {
                $approval = FormApproval::create([
                    'form_submission_id' => $submission->id,
                    'step_order' => $stepData['step_order'],
                    'step_name' => $stepData['step_name'],
                    'user_id' => $stepData['user_id'],
                    'verifier_name' => $stepData['verifier_name'],
                    'verifier_employee_id' => $stepData['verifier_employee_id'],
                    'verifier_position' => $stepData['verifier_position'],
                    'verifier_division' => $stepData['verifier_division'],
                    'status' => $index === 0 ? FormApproval::STATUS_IN_REVIEW : FormApproval::STATUS_PENDING,
                    'received_at' => $index === 0 ? now() : null,
                ]);

                if ($index === 0) {
                    $firstVerifierUser = User::find($stepData['user_id']);
                    $firstStepName = $stepData['step_name'];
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

            // Audit Log
            AuditLog::log(
                action: 'SUBMIT_DOCUMENT',
                notes: "Pengajuan dokumen #{$documentNumber} berhasil disubmit dengan total {$submission->total_steps} tahapan persetujuan.",
                auditable: $submission
            );

            return $submission;
        });
    }

    /**
     * Save dynamic form field values
     */
    protected function saveFieldValues(FormSubmission $submission, FormType $formType, array $formData): void
    {
        $fields = $formType->fields;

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

            // Auto-calculate jumlah_hari if tanggal_mulai & tanggal_selesai are present
            if ($field->name === 'jumlah_hari') {
                $tglMulai = $formData['tanggal_mulai'] ?? null;
                $tglSelesai = $formData['tanggal_selesai'] ?? null;
                if ($tglMulai && $tglSelesai) {
                    try {
                        $start = \Carbon\Carbon::parse($tglMulai)->startOfDay();
                        $end = \Carbon\Carbon::parse($tglSelesai)->startOfDay();
                        if ($end->gte($start)) {
                            // Inclusive day count: diff + 1
                            $rawVal = (string)($start->diffInDays($end) + 1);
                        }
                    } catch (\Exception $e) {
                        // ignore and use rawVal
                    }
                }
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
    }

    /**
     * Delete document following strict business formula:
     * - approved_steps_count == 0: Allowed by creator / Super Admin
     * - approved_steps_count >= 1: STRICTLY FORBIDDEN
     */
    public function deleteDocument(FormSubmission $submission, User $user): bool
    {
        if (!$submission->canBeDeletedBy($user)) {
            throw new Exception("DOKUMEN TERKUNCI: Pengajuan yang telah mendapatkan minimal satu persetujuan tidak dapat dihapus oleh siapapun sesuai kebijakan kepatuhan SLI.");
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
                if ($att->file_path && Storage::exists($att->file_path)) {
                    Storage::delete($att->file_path);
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
}
