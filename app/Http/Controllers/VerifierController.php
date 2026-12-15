<?php

namespace App\Http\Controllers;

use App\Models\ApprovalHistory;
use App\Models\AuditLog;
use App\Models\FormApproval;
use App\Models\FormSubmission;
use App\Models\FormSubmissionValue;
use App\Services\ApprovalService;
use App\Services\PdfService;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class VerifierController extends Controller
{
    public function __construct(
        protected ApprovalService $approvalService,
        protected ?PdfService $pdfService = null
    ) {
        $this->pdfService = $this->pdfService ?? app(PdfService::class);
    }

    public function index(Request $request): View
    {
        $user = Auth::user();
        $search = $request->query('search');

        // Pending verifications actively waiting for current user's decision (strictly their active step)
        $query = FormApproval::with(['submission.formType', 'submission.user'])
            ->where('user_id', $user->id)
            ->where('status', FormApproval::STATUS_IN_REVIEW)
            ->whereHas('submission', function ($q) {
                $q->whereIn('status', [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW])
                    ->whereColumn('form_submissions.current_step_order', 'form_approvals.step_order');
            });

        if ($search) {
            $query->whereHas('submission', function ($q) use ($search) {
                $q->where('document_number', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhere('submitter_name', 'like', "%{$search}%");
            });
        }

        $pendingApprovals = $query->latest('received_at')->paginate(10)->withQueryString();

        return view('verifier.index', compact('pendingApprovals', 'search'));
    }

    public function history(Request $request): View
    {
        $user = Auth::user();
        $search = $request->query('search');

        // History of verifications decided by current user
        $query = FormApproval::with(['submission.formType', 'submission.user'])
            ->where('user_id', $user->id)
            ->whereIn('status', [FormApproval::STATUS_APPROVED, FormApproval::STATUS_REJECTED]);

        if ($search) {
            $query->whereHas('submission', function ($q) use ($search) {
                $q->where('document_number', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%");
            });
        }

        $reviewedApprovals = $query->latest('decided_at')->paginate(10)->withQueryString();

        return view('verifier.history', compact('reviewedApprovals', 'search'));
    }

    public function handover(Request $request): View
    {
        $user = Auth::user();
        $tab = $request->query('tab', 'pending');
        $search = $request->query('search');

        // Base query for approvals where user acts as replacement employee (Handover Cuti)
        $baseQuery = FormApproval::with(['submission.formType', 'submission.user', 'submission.values'])
            ->where('user_id', $user->id)
            ->where(function ($q) {
                $q->where('step_name', 'like', '%pengganti%')
                    ->orWhere('step_name', 'like', '%handover%')
                    ->orWhere('step_name', 'like', '%serah terima%')
                    ->orWhere(function ($sq) {
                        $sq->where('step_order', 1)
                            ->whereHas('submission.formType', function ($ftq) {
                                $ftq->whereIn('code', ['FPC', 'FPI']);
                            });
                    });
            });

        $pendingCount = (clone $baseQuery)
            ->where('status', FormApproval::STATUS_IN_REVIEW)
            ->whereHas('submission', function ($q) {
                $q->whereIn('status', [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW])
                    ->whereColumn('form_submissions.current_step_order', 'form_approvals.step_order');
            })
            ->count();

        $historyCount = (clone $baseQuery)
            ->whereIn('status', [FormApproval::STATUS_APPROVED, FormApproval::STATUS_REJECTED])
            ->count();

        $query = clone $baseQuery;

        if ($tab === 'history') {
            $query->whereIn('status', [FormApproval::STATUS_APPROVED, FormApproval::STATUS_REJECTED])
                ->latest('decided_at');
        } else {
            $query->where('status', FormApproval::STATUS_IN_REVIEW)
                ->whereHas('submission', function ($q) {
                    $q->whereIn('status', [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW])
                        ->whereColumn('form_submissions.current_step_order', 'form_approvals.step_order');
                })
                ->latest('received_at');
        }

        if ($search) {
            $query->whereHas('submission', function ($q) use ($search) {
                $q->where('document_number', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhere('submitter_name', 'like', "%{$search}%");
            });
        }

        $handoverApprovals = $query->paginate(10)->withQueryString();

        return view('verifier.handover', compact('handoverApprovals', 'tab', 'search', 'pendingCount', 'historyCount'));
    }

    public function review(FormSubmission $submission): View
    {
        $user = Auth::user();

        // Active approval step in the submission workflow
        $currentApproval = FormApproval::where('form_submission_id', $submission->id)
            ->where('step_order', $submission->current_step_order)
            ->first();

        // Approval assigned to current user for this submission (if any)
        $userApproval = FormApproval::where('form_submission_id', $submission->id)
            ->where('user_id', $user->id)
            ->first();

        $submission->load([
            'formType.fields',
            'values.field',
            'attachments',
            'approvals.user',
            'histories.user'
        ]);

        $isCurrentVerifier = $currentApproval && $currentApproval->user_id === $user->id;
        $isSuperAdmin = $user->hasRole('Super Administrator');

        // Strictly verify that it is the user's turn to decide
        $canDecide = false;
        if (in_array($submission->status, [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW])) {
            if ($isCurrentVerifier) {
                $canDecide = true;
            } elseif ($isSuperAdmin && (!$userApproval || $userApproval->step_order === $submission->current_step_order)) {
                $canDecide = true;
            }
        }

        $pdfPreviewHtml = '';
        try {
            $pdfPreviewHtml = $this->pdfService->renderHtml($submission);
        } catch (Exception $e) {
            $pdfPreviewHtml = '';
        }

        return view('verifier.review', compact(
            'submission',
            'currentApproval',
            'userApproval',
            'canDecide',
            'user',
            'pdfPreviewHtml'
        ));
    }

    public function updateFprdBank(Request $request, FormSubmission $submission): RedirectResponse
    {
        $user = Auth::user();
        $submission->loadMissing(['formType.fields', 'values']);

        abort_unless(
            $submission->canEditFprdBankDetails($user),
            403,
            'Anda tidak berwenang melengkapi atau mengubah Rekening Tujuan Transfer pada dokumen ini.'
        );

        $validated = $request->validate([
            'dibayarkan_kepada' => ['nullable', 'string', 'max:255'],
            'transfer_bank' => ['nullable', 'string', 'max:255'],
            'transfer_atas_nama' => ['nullable', 'string', 'max:255'],
            'transfer_no_rekening' => ['nullable', 'string', 'max:255'],
        ]);

        $bankFieldLabels = [
            'dibayarkan_kepada' => 'Dibayarkan Kepada',
            'transfer_bank' => 'Bank',
            'transfer_atas_nama' => 'Nama Pemilik Rekening',
            'transfer_no_rekening' => 'No. Rekening',
        ];

        $fieldsByName = $submission->formType?->fields?->keyBy('name') ?? collect();
        $oldValues = [];
        $newValues = [];

        foreach ($bankFieldLabels as $fieldName => $defaultLabel) {
            $oldVal = (string) ($submission->getValue($fieldName) ?? '');
            $newVal = trim((string) ($validated[$fieldName] ?? ''));
            $oldValues[$fieldName] = $oldVal;
            $newValues[$fieldName] = $newVal;

            $fieldDef = $fieldsByName->get($fieldName);
            FormSubmissionValue::updateOrCreate(
                [
                    'form_submission_id' => $submission->id,
                    'field_name' => $fieldName,
                ],
                [
                    'form_field_id' => $fieldDef?->id,
                    'field_label' => $fieldDef?->label ?? $defaultLabel,
                    'value' => $newVal,
                ]
            );
        }

        ApprovalHistory::create([
            'form_submission_id' => $submission->id,
            'user_id' => $user->id,
            'action' => 'UPDATE_FPRD_BANK',
            'step_order' => (int) ($submission->current_step_order ?? 1),
            'step_name' => 'Pembaruan Rekening Tujuan Transfer (HR)',
            'previous_status' => $submission->status,
            'new_status' => $submission->status,
            'comments' => "Informasi Rekening Tujuan Transfer diperbarui oleh {$user->name}.",
            'action_at' => now(),
        ]);

        AuditLog::log(
            action: 'UPDATE_FPRD_BANK',
            notes: "HR ({$user->name}) memperbarui Rekening Tujuan Transfer pada {$submission->document_number}.",
            auditable: $submission,
            oldValues: $oldValues,
            newValues: $newValues,
            documentNumber: $submission->document_number
        );

        return back()->with('success', 'Informasi Rekening Tujuan Transfer berhasil disimpan dan diperbarui di dokumen.');
    }

    public function approve(Request $request, FormSubmission $submission): RedirectResponse
    {
        $user = Auth::user();

        $currentApproval = FormApproval::where('form_submission_id', $submission->id)
            ->where('step_order', $submission->current_step_order)
            ->first();

        $userApproval = FormApproval::where('form_submission_id', $submission->id)
            ->where('user_id', $user->id)
            ->first();

        // Enforce sequential check: cannot approve if assigned to a future step
        if ($userApproval && $userApproval->step_order > $submission->current_step_order) {
            return back()->with('error', "Dokumen #{$submission->document_number} belum dapat diproses oleh Anda. Saat ini dokumen masih menunggu persetujuan pada Tahap {$submission->current_step_order}: {$currentApproval?->step_name} ({$currentApproval?->verifier_name}).");
        }

        if (!$currentApproval || ($currentApproval->user_id !== $user->id && !$user->hasRole('Super Administrator'))) {
            return back()->with('error', "Anda tidak memiliki kewenangan untuk melakukan persetujuan pada tahapan ini.");
        }

        $notes = $request->input('notes');

        try {
            $approval = $this->approvalService->approve($submission, $user, $notes);

            $isHandover = str_contains(strtolower($approval->step_name), 'pengganti')
                || str_contains(strtolower($approval->step_name), 'handover')
                || str_contains(strtolower($approval->step_name), 'serah terima')
                || $request->input('from_source') === 'handover';

            if ($isHandover) {
                return redirect()->route('verifier.handover')
                    ->with('success', "Persetujuan serah terima tugas (Pegawai Pengganti) untuk permohonan #{$submission->document_number} berhasil dikonfirmasi. Dokumen telah diteruskan ke tahap berikutnya.");
            }

            return redirect()->route('verifier.index')
                ->with('success', "Persetujuan untuk dokumen #{$submission->document_number} pada tahapan '{$approval->step_name}' berhasil diproses.");
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function reject(Request $request, FormSubmission $submission): RedirectResponse
    {
        $user = Auth::user();

        $currentApproval = FormApproval::where('form_submission_id', $submission->id)
            ->where('step_order', $submission->current_step_order)
            ->first();

        $userApproval = FormApproval::where('form_submission_id', $submission->id)
            ->where('user_id', $user->id)
            ->first();

        // Enforce sequential check: cannot reject if assigned to a future step
        if ($userApproval && $userApproval->step_order > $submission->current_step_order) {
            return back()->with('error', "Dokumen #{$submission->document_number} belum dapat ditolak oleh Anda karena saat ini masih berada pada Tahap {$submission->current_step_order}: {$currentApproval?->step_name}.");
        }

        if (!$currentApproval || ($currentApproval->user_id !== $user->id && !$user->hasRole('Super Administrator'))) {
            return back()->with('error', "Anda tidak memiliki kewenangan untuk memproses penolakan pada tahapan ini.");
        }

        $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5'],
        ], [
            'rejection_reason.required' => 'Alasan penolakan wajib diisi.',
            'rejection_reason.min' => 'Alasan penolakan minimal 5 karakter.',
        ]);

        try {
            $reason = $request->input('rejection_reason');
            $this->approvalService->reject($submission, $user, $reason);

            if ($request->input('from_source') === 'handover') {
                return redirect()->route('verifier.handover')
                    ->with('warning', "Pengajuan cuti #{$submission->document_number} telah ditolak sebagai pegawai pengganti.");
            }

            return redirect()->route('verifier.index')
                ->with('warning', "Dokumen #{$submission->document_number} telah ditolak. Alasan penolakan telah dicatat dan diberitahukan ke pengaju.");
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
