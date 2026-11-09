<?php

namespace App\Http\Controllers;

use App\Models\FormApproval;
use App\Models\FormSubmission;
use App\Services\ApprovalService;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class VerifierController extends Controller
{
    public function __construct(
        protected ApprovalService $approvalService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();
        $search = $request->query('search');

        // Pending verifications assigned to current user where submission is actively in waiting/in_review
        $query = FormApproval::with(['submission.formType', 'submission.user'])
            ->where('user_id', $user->id)
            ->whereIn('status', [FormApproval::STATUS_PENDING, FormApproval::STATUS_IN_REVIEW])
            ->whereHas('submission', function ($q) {
                $q->whereIn('status', [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW]);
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

    public function review(FormSubmission $submission): View
    {
        $user = Auth::user();

        // Check if user is the assigned verifier for the active step or super admin
        $currentApproval = FormApproval::where('form_submission_id', $submission->id)
            ->where('step_order', $submission->current_step_order)
            ->first();

        $submission->load([
            'formType.fields',
            'values.field',
            'attachments',
            'approvals.user',
            'histories.user'
        ]);

        $canDecide = $currentApproval && ($currentApproval->user_id === $user->id || $user->hasRole('Super Administrator'))
            && in_array($submission->status, [FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW]);

        return view('verifier.review', compact('submission', 'currentApproval', 'canDecide', 'user'));
    }

    public function approve(Request $request, FormSubmission $submission): RedirectResponse
    {
        $notes = $request->input('notes');

        try {
            $approval = $this->approvalService->approve($submission, Auth::user(), $notes);
            return redirect()->route('verifier.index')
                ->with('success', "Persetujuan untuk dokumen #{$submission->document_number} pada tahapan '{$approval->step_name}' berhasil diproses.");
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function reject(Request $request, FormSubmission $submission): RedirectResponse
    {
        $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5'],
        ], [
            'rejection_reason.required' => 'Alasan penolakan wajib diisi.',
            'rejection_reason.min' => 'Alasan penolakan minimal 5 karakter.',
        ]);

        try {
            $reason = $request->input('rejection_reason');
            $this->approvalService->reject($submission, Auth::user(), $reason);

            return redirect()->route('verifier.index')
                ->with('warning', "Dokumen #{$submission->document_number} telah ditolak. Alasan penolakan telah dicatat dan diberitahukan ke pengaju.");
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
