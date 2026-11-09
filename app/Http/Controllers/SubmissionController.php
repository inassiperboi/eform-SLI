<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Division;
use App\Models\FormSubmission;
use App\Models\FormType;
use App\Models\User;
use App\Services\PdfService;
use App\Services\SubmissionService;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class SubmissionController extends Controller
{
    public function __construct(
        protected SubmissionService $submissionService,
        protected PdfService $pdfService
    ) {}

    public function index(Request $request): View
    {
        $user = Auth::user();
        $status = $request->query('status');
        $search = $request->query('search');
        $formTypeId = $request->query('form_type_id');

        $query = FormSubmission::with(['formType', 'currentApproval'])
            ->where('user_id', $user->id);

        if ($status === 'draft') {
            $query->where('status', FormSubmission::STATUS_DRAFT);
        } elseif ($status === 'waiting') {
            $query->whereIn('status', [FormSubmission::STATUS_SUBMITTED, FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW]);
        } elseif ($status === 'approved') {
            $query->whereIn('status', [FormSubmission::STATUS_APPROVED, FormSubmission::STATUS_COMPLETED]);
        } elseif ($status === 'rejected') {
            $query->where('status', FormSubmission::STATUS_REJECTED);
        } elseif ($status === 'void') {
            $query->where('status', FormSubmission::STATUS_VOID);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('document_number', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhereHas('formType', function ($ft) use ($search) {
                        $ft->where('name', 'like', "%{$search}%");
                    });
            });
        }

        if ($formTypeId) {
            $query->where('form_type_id', $formTypeId);
        }

        $submissions = $query->latest()->paginate(10)->withQueryString();
        $formTypes = FormType::where('is_active', true)->get();

        return view('submissions.index', compact('submissions', 'formTypes', 'status', 'search'));
    }

    public function create(): View
    {
        $formTypes = FormType::where('is_active', true)
            ->withCount('fields')
            ->orderBy('category')
            ->get();

        return view('submissions.create', compact('formTypes'));
    }

    public function form(FormType $formType, ?FormSubmission $submission = null): View
    {
        if ($submission) {
            if (!$submission->canBeEditedBy(Auth::user())) {
                abort(403, 'Dokumen yang telah disubmit atau bukan milik Anda tidak dapat diubah.');
            }
        }

        $user = Auth::user();

        // Load fields ordered
        $fields = $formType->fields()->where('is_visible', true)->orderBy('order_index')->get();

        // Scope employee selector users to user's division
        $divisionEmployees = User::where('division_id', $user->division_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $allDepartments = Department::where('is_active', true)->orderBy('name')->get();
        $allDivisions = Division::where('is_active', true)->orderBy('name')->get();

        // Existing values if editing draft
        $existingValues = [];
        if ($submission) {
            foreach ($submission->values as $val) {
                $decoded = json_decode($val->value, true);
                $existingValues[$val->field_name] = json_last_error() === JSON_ERROR_NONE ? $decoded : $val->value;
            }
        }

        return view('submissions.form', compact(
            'formType',
            'submission',
            'fields',
            'divisionEmployees',
            'allDepartments',
            'allDivisions',
            'existingValues',
            'user'
        ));
    }

    public function store(Request $request, FormType $formType): RedirectResponse
    {
        $action = $request->input('action', 'submit'); // 'draft' or 'submit'
        $submissionId = $request->input('submission_id');
        $title = $request->input('submission_title');
        $formData = $request->except(['_token', 'action', 'submission_id', 'submission_title']);

        try {
            if ($action === 'draft') {
                $submission = $this->submissionService->saveDraft(
                    user: Auth::user(),
                    formType: $formType,
                    formData: $formData,
                    submissionId: $submissionId ? (int)$submissionId : null,
                    title: $title
                );

                return redirect()->route('submissions.show', $submission->id)
                    ->with('success', 'Draft pengajuan berhasil disimpan.');
            }

            // Submit action
            $submission = $this->submissionService->submit(
                user: Auth::user(),
                formType: $formType,
                formData: $formData,
                submissionId: $submissionId ? (int)$submissionId : null,
                title: $title
            );

            return redirect()->route('submissions.show', $submission->id)
                ->with('success', "Pengajuan berhasil disubmit dengan nomor dokumen: {$submission->document_number}. Proses persetujuan telah dimulai.");
        } catch (Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function edit(FormSubmission $submission): View|RedirectResponse
    {
        if (!$submission->canBeEditedBy(Auth::user())) {
            return redirect()->route('submissions.show', $submission->id)
                ->with('error', 'Dokumen yang telah disubmit terkunci dari pengeditan.');
        }

        return $this->form($submission->formType, $submission);
    }

    public function show(FormSubmission $submission): View
    {
        $user = Auth::user();

        // Authorization check: User can view own submission, or verifiers/admins can view
        if ($submission->user_id !== $user->id && !$user->isAdmin() && !$user->isVerifier()) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat dokumen ini.');
        }

        $submission->load([
            'formType.fields',
            'values.field',
            'attachments',
            'approvals.user',
            'histories.user',
            'currentApproval'
        ]);

        return view('submissions.show', compact('submission', 'user'));
    }

    public function destroy(FormSubmission $submission): RedirectResponse
    {
        $user = Auth::user();

        try {
            $this->submissionService->deleteDocument($submission, $user);
            return redirect()->route('submissions.index')
                ->with('success', 'Dokumen berhasil dihapus dari sistem.');
        } catch (Exception $e) {
            return redirect()->route('submissions.show', $submission->id)
                ->with('error', $e->getMessage());
        }
    }

    public function downloadPdf(FormSubmission $submission)
    {
        try {
            return $this->pdfService->downloadPdf($submission);
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function streamPdf(FormSubmission $submission)
    {
        try {
            return $this->pdfService->streamPdf($submission);
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function void(Request $request, FormSubmission $submission): RedirectResponse
    {
        $request->validate([
            'void_reason' => ['required', 'string', 'min:5'],
        ], [
            'void_reason.required' => 'Alasan pembatalan (Void) wajib diisi.',
            'void_reason.min' => 'Alasan pembatalan minimal 5 karakter.',
        ]);

        try {
            $this->submissionService->voidDocument(
                $submission,
                Auth::user(),
                $request->input('void_reason')
            );

            return redirect()->route('submissions.show', $submission->id)
                ->with('success', 'Dokumen berhasil dibatalkan (VOID).');
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }
}
