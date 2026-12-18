<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Division;
use App\Models\FormAttachment;
use App\Models\FormMenu;
use App\Models\FormSubmission;
use App\Models\FormType;
use App\Models\User;
use App\Services\FormDelegationService;
use App\Services\PdfService;
use App\Services\SubmissionService;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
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

        $query = FormSubmission::with(['formType', 'currentApproval', 'representedEmployee', 'approvals'])
            ->where(function ($q) use ($user): void {
                $q->where('user_id', $user->id)
                    ->orWhere('created_by_user_id', $user->id);
            });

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

    /**
     * Dedicated Berita Acara Penyimpangan (FBAP) menu for all employees.
     * Regular employees see submitted FBAP documents from their own division (plus their own drafts).
     * HR, BOD, and Admin see all FBAP documents across divisions grouped into Division/Department folders.
     */
    public function deviations(Request $request): View
    {
        $user = Auth::user()->loadMissing('division');
        $status = $request->query('status');
        $search = trim((string) $request->query('search', ''));
        $rawDivisionId = $request->query('division_id');
        $selectedDivisionId = ($rawDivisionId !== null && $rawDivisionId !== '') ? (string) $rawDivisionId : null;
        $fbapForm = FormType::where('code', 'FBAP')->first();
        $canViewAllDivisions = $user->isAdmin() || $user->isBod() || $user->isHr();

        $query = FormSubmission::with(['formType', 'currentApproval', 'user.division', 'user.department', 'representedEmployee'])
            ->whereHas('formType', fn ($ft) => $ft->where('code', 'FBAP'));

        if ($canViewAllDivisions) {
            $query->where(function ($q) use ($user): void {
                $q->where('status', '!=', FormSubmission::STATUS_DRAFT)
                    ->orWhere('user_id', $user->id)
                    ->orWhere('created_by_user_id', $user->id);
            });
        } else {
            $query->where(function ($q) use ($user): void {
                $q->where('user_id', $user->id)
                    ->orWhere('created_by_user_id', $user->id);

                if ($user->division_id !== null) {
                    $q->orWhere(function ($divQ) use ($user): void {
                        $divQ->where('status', '!=', FormSubmission::STATUS_DRAFT)
                            ->whereHas('user', fn ($uq) => $uq->where('division_id', (int) $user->division_id));
                    });
                }

                $q->orWhere(function ($appQ) use ($user): void {
                    $appQ->where('status', '!=', FormSubmission::STATUS_DRAFT)
                        ->whereHas('approvals', fn ($aq) => $aq->where('user_id', $user->id));
                });
            });
        }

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

        if ($search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('document_number', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%"));
            });
        }

        $divisionFolders = collect();
        if ($canViewAllDivisions) {
            $allForFolders = (clone $query)
                ->with(['user.division', 'user.department'])
                ->get(['id', 'status', 'user_id']);

            $divisionFolders = $allForFolders
                ->groupBy(fn (FormSubmission $sub): string => $sub->user?->division_id ? (string) $sub->user->division_id : 'unassigned')
                ->map(function ($items, string $key): array {
                    $firstDiv = $items->first()?->user?->division;
                    $departments = $items
                        ->map(fn (FormSubmission $s): ?string => $s->user?->department?->name)
                        ->filter()
                        ->unique()
                        ->sort()
                        ->values()
                        ->implode(', ');

                    $waitingCount = $items->whereIn('status', [
                        FormSubmission::STATUS_SUBMITTED,
                        FormSubmission::STATUS_WAITING_APPROVAL,
                        FormSubmission::STATUS_IN_REVIEW,
                    ])->count();

                    return [
                        'division_id' => $key,
                        'code' => $firstDiv?->code ?? 'UMUM',
                        'name' => $firstDiv?->name ?? 'Divisi Belum Diatur',
                        'departments' => $departments,
                        'count' => $items->count(),
                        'waiting_count' => $waitingCount,
                    ];
                })
                ->sortBy(fn (array $f): string => ($f['division_id'] === 'unassigned' ? 'zzz' : 'aaa') . $f['name'])
                ->values();

            if ($selectedDivisionId !== null) {
                if ($selectedDivisionId === 'unassigned') {
                    $query->whereHas('user', fn ($uq) => $uq->whereNull('division_id'));
                } else {
                    $query->whereHas('user', fn ($uq) => $uq->where('division_id', (int) $selectedDivisionId));
                }
            }
        }

        $submissions = $query->latest()->paginate(12)->withQueryString();
        $showTable = !$canViewAllDivisions || $selectedDivisionId !== null || $search !== '' || !empty($status);

        return view('submissions.deviations', compact(
            'submissions',
            'fbapForm',
            'status',
            'search',
            'divisionFolders',
            'selectedDivisionId',
            'canViewAllDivisions',
            'showTable',
            'user'
        ));
    }

    public function create(): View
    {
        $priorityCodes = ['FPC' => 1, 'FPI' => 2, 'FIMP' => 3];

        $formTypes = FormType::where('is_active', true)
            ->withCount('fields')
            ->orderBy('category')
            ->orderBy('id')
            ->get()
            ->sortBy(function (FormType $form) use ($priorityCodes): array {
                $code = strtoupper((string) $form->code);
                return [
                    (string) $form->category,
                    $priorityCodes[$code] ?? 99,
                    (int) $form->id,
                ];
            })
            ->values();

        return view('submissions.create', compact('formTypes'));
    }

    public function form(FormType $formType, ?FormSubmission $submission = null): View|RedirectResponse
    {
        if (!$submission && !$formType->is_active) {
            return redirect()->route('submissions.create')
                ->with('error', "Formulir '{$formType->name}' sedang dinonaktifkan dan tidak menerima pengajuan baru.");
        }

        if ($submission) {
            if (!$submission->canBeEditedBy(Auth::user())) {
                abort(403, 'Dokumen yang telah disubmit atau bukan milik Anda tidak dapat diubah.');
            }
        }

        $user = Auth::user();
        $isSubmittedOwnerEdit = $submission !== null
            && $submission->status !== FormSubmission::STATUS_DRAFT
            && $submission->canBeEditedByOwnerBeforeApproval($user);
        $isHrStageEdit = $submission !== null
            && $submission->canBeEditedByHrAtHrStage($user)
            && !$isSubmittedOwnerEdit;

        if ($isHrStageEdit || $isSubmittedOwnerEdit) {
            $representedUser = $submission->user ?: User::with(['position', 'division', 'department'])->findOrFail($submission->user_id);
            $representedUser->loadMissing(['position', 'division', 'department']);
            $selectableEmployees = collect([$representedUser]);
            $hasDelegationAccess = false;
        } else {
            $formMenu = FormMenu::resolveForFormType($formType);
            $delegationService = app(FormDelegationService::class);
            $selectableEmployees = $delegationService->getSelectableEmployeesForMenu($user, $formMenu);

            // Preserve unchanged represented employee when opening an existing draft even if grant changed later
            if ($submission && $submission->represented_employee_id) {
                $alreadyInList = $selectableEmployees->contains(fn (User $u): bool => (int) $u->id === (int) $submission->represented_employee_id);
                if (!$alreadyInList) {
                    $existingRep = User::with(['position', 'division', 'department'])->find($submission->represented_employee_id);
                    if ($existingRep) {
                        $selectableEmployees = $selectableEmployees->push($existingRep)->values();
                    }
                }
            }

            $requestedRepId = request()->input('represented_employee_id', old('represented_employee_id', $submission?->represented_employee_id ?? $user->id));
            $representedUser = $selectableEmployees->first(fn (User $u): bool => (int) $u->id === (int) $requestedRepId) ?? $user;
            $representedUser->loadMissing(['position', 'division', 'department']);
            $hasDelegationAccess = $selectableEmployees->count() > 1;
        }

        // Load fields ordered
        $fields = $formType->fields()->where('is_visible', true)->orderBy('order_index')->get();

        // Scope employee selector users to represented employee's division
        $divisionEmployees = User::with(['position', 'division', 'department'])
            ->where('division_id', $representedUser->division_id)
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

        // Automatic Leave Quota Calculation for Form Pengajuan Cuti (FPC)
        $leaveStats = null;
        if ($formType->code === 'FPC') {
            $currentYear = (int) date('Y');
            $calendarService = app(\App\Services\WorkCalendarService::class);
            $breakdown = $representedUser->getAnnualLeaveBreakdown($currentYear, $submission?->id);
            $nextYearBreakdown = $representedUser->getAnnualLeaveBreakdown($currentYear + 1, $submission?->id);

            $remainingByYear = [
                (string) $currentYear => $breakdown['remaining'],
                (string) ($currentYear + 1) => $nextYearBreakdown['remaining'],
            ];

            $calendarYears = [
                (string) $currentYear => $calendarService->getClientCalculationPayload($currentYear),
                (string) ($currentYear + 1) => $calendarService->getClientCalculationPayload($currentYear + 1),
            ];

            if (!empty($existingValues['tanggal_mulai']) && is_scalar($existingValues['tanggal_mulai'])) {
                $isoExistingStart = FormSubmission::normalizeDateIso((string) $existingValues['tanggal_mulai']);
                if ($isoExistingStart !== null) {
                    $existingYear = (int) substr($isoExistingStart, 0, 4);
                    if (!isset($remainingByYear[(string) $existingYear])) {
                        $remainingByYear[(string) $existingYear] = $representedUser->getRemainingAnnualLeaveDays($existingYear, $submission?->id);
                    }
                    if (!isset($calendarYears[(string) $existingYear])) {
                        $calendarYears[(string) $existingYear] = $calendarService->getClientCalculationPayload($existingYear);
                    }
                }
            }

            $leaveStats = [
                'year' => $currentYear,
                'default_quota' => $breakdown['default_quota'],
                'joint_leave_deduct' => $breakdown['joint_leave_deduct'],
                'individual_adjustment' => $breakdown['individual_adjustment'],
                'quota' => $breakdown['quota'],
                'used' => $breakdown['used'],
                'used_approved' => $breakdown['used_approved'],
                'used_pending' => $breakdown['used_pending'],
                'remaining' => $breakdown['remaining'],
                'remainingByYear' => $remainingByYear,
                'calendarYears' => $calendarYears,
            ];

            if (!isset($existingValues['sisa_cuti'])) {
                $existingValues['sisa_cuti'] = $breakdown['remaining'];
            }
        }

        // Prefill Work Calendar payload for Form Pengajuan Izin (FPI) without calculating/deducting leave quota
        $izinCalendarYears = null;
        if ($formType->code === 'FPI') {
            $currentYear = (int) date('Y');
            $calendarService = app(\App\Services\WorkCalendarService::class);
            $izinCalendarYears = [
                (string) $currentYear => $calendarService->getClientCalculationPayload($currentYear),
                (string) ($currentYear + 1) => $calendarService->getClientCalculationPayload($currentYear + 1),
            ];
            if (!empty($existingValues['tanggal_mulai']) && is_scalar($existingValues['tanggal_mulai'])) {
                $isoExistingStart = FormSubmission::normalizeDateIso((string) $existingValues['tanggal_mulai']);
                if ($isoExistingStart !== null) {
                    $existingYear = (int) substr($isoExistingStart, 0, 4);
                    if (!isset($izinCalendarYears[(string) $existingYear])) {
                        $izinCalendarYears[(string) $existingYear] = $calendarService->getClientCalculationPayload($existingYear);
                    }
                }
            }
        }

        // For FSPPD, keep penerima_tugas_nama selectable from same-division employees (do not force-fill submitter)
        if ($formType->code === 'FSPPD' && !empty($existingValues['penerima_tugas_nama']) && is_numeric($existingValues['penerima_tugas_nama'])) {
            $selectedRecipient = $divisionEmployees->firstWhere('id', (int) $existingValues['penerima_tugas_nama'])
                ?? User::with(['position', 'division', 'department'])->find((int) $existingValues['penerima_tugas_nama']);
            if ($selectedRecipient) {
                $existingValues['penerima_tugas_nip'] = $existingValues['penerima_tugas_nip'] ?? $selectedRecipient->employee_id;
                $existingValues['penerima_tugas_jabatan'] = $existingValues['penerima_tugas_jabatan'] ?? ($selectedRecipient->position?->name ?? '');
            }
        }

        // Prefill department radio for FPRD based on represented user's division/department
        if ($formType->code === 'FPRD' && !isset($existingValues['departemen'])) {
            $divDept = strtolower((string) (($representedUser->division?->name ?? '') . ' ' . ($representedUser->department?->name ?? '')));
            if (str_contains($divDept, 'pemasaran') || str_contains($divDept, 'marketing')) {
                $existingValues['departemen'] = 'MKT';
            } elseif (str_contains($divDept, 'keuangan') || str_contains($divDept, 'fat') || str_contains($divDept, 'accounting')) {
                $existingValues['departemen'] = 'FAT';
            } elseif (str_contains($divDept, 'human capital') || str_contains($divDept, 'hr')) {
                $existingValues['departemen'] = 'HRD';
            } else {
                $existingValues['departemen'] = 'BIS';
            }
        }

        // Prefill today's date for Berita Acara Penyimpangan (FBAP)
        if ($formType->code === 'FBAP' && !isset($existingValues['tanggal_berita_acara'])) {
            $existingValues['tanggal_berita_acara'] = now()->timezone('Asia/Jakarta')->format('Y-m-d');
        }

        // Load active BOD (Direksi) options for Form Pengajuan dan Realisasi Dana (FPRD)
        $bodUsers = collect();
        if ($formType->code === 'FPRD') {
            $bodUsers = User::where('is_active', true)
                ->with(['position', 'division'])
                ->orderBy('name')
                ->get()
                ->filter(fn (User $candidate): bool => $candidate->isBod() && $candidate->id !== $representedUser->id)
                ->values();
        }

        return view('submissions.form', compact(
            'formType',
            'submission',
            'fields',
            'divisionEmployees',
            'allDepartments',
            'allDivisions',
            'existingValues',
            'leaveStats',
            'izinCalendarYears',
            'bodUsers',
            'selectableEmployees',
            'hasDelegationAccess',
            'representedUser',
            'user',
            'isHrStageEdit',
            'isSubmittedOwnerEdit'
        ));
    }

    public function store(Request $request, FormType $formType): RedirectResponse
    {
        $action = $request->input('action', 'submit'); // 'draft' or 'submit'
        $submissionId = $request->input('submission_id');
        $title = $request->input('submission_title');

        // Normalize single file to array if needed for validation
        if ($request->hasFile('lampiran') && !is_array($request->file('lampiran'))) {
            $request->merge(['lampiran' => [$request->file('lampiran')]]);
        }

        $formMenu = FormMenu::resolveForFormType($formType);
        $hasDelegationAccess = app(FormDelegationService::class)->hasActiveDelegationForMenu(Auth::user(), $formMenu);

        $rules = [
            'submission_title' => $action === 'draft' ? ['nullable', 'string', 'max:255'] : ['required', 'string', 'max:255'],
            'represented_employee_id' => $hasDelegationAccess ? ['required', 'integer', 'exists:users,id'] : ['nullable', 'integer', 'exists:users,id'],
            'lampiran' => ['nullable'],
            'lampiran.*' => ['nullable', 'file', 'max:2048', 'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png'],
            'remove_attachments' => ['nullable', 'array'],
            'remove_attachments.*' => ['integer'],
        ];

        $messages = [
            'submission_title.required' => 'Judul / Perihal pengajuan wajib diisi.',
            'represented_employee_id.required' => 'Field Atas Nama wajib dipilih sebelum menyimpan atau mengajukan dokumen.',
            'lampiran.*.max' => 'Ukuran setiap berkas lampiran tidak boleh melebihi 2MB.',
            'lampiran.*.mimes' => 'Format berkas lampiran harus berupa PDF, DOC, DOCX, XLS, XLSX, JPG, JPEG, atau PNG.',
        ];

        if ($formType->code === 'FPRD') {
            $rules['fprd_use_bod'] = ['nullable', 'in:ya,tidak'];
            $rules['fprd_bod_user_ids'] = ($action !== 'draft' && $request->input('fprd_use_bod') === 'ya')
                ? ['required', 'array', 'min:1']
                : ['nullable', 'array'];
            $rules['fprd_bod_user_ids.*'] = ['integer', 'exists:users,id'];

            $messages['fprd_bod_user_ids.required'] = 'Pilih minimal satu BOD (Direksi) yang menyetujui.';
            $messages['fprd_bod_user_ids.min'] = 'Pilih minimal satu BOD (Direksi) yang menyetujui.';
        }

        $request->validate($rules, $messages);

        $formData = $request->except(['_token', 'action', 'submission_id', 'submission_title', 'lampiran', 'remove_attachments']);

        $uploadedFiles = $request->file('lampiran');
        if ($uploadedFiles && !is_array($uploadedFiles)) {
            $uploadedFiles = [$uploadedFiles];
        }
        $uploadedFiles = $uploadedFiles ?: [];
        $removeAttachmentIds = $request->input('remove_attachments', []);

        try {
            if ($action === 'draft') {
                $submission = $this->submissionService->saveDraft(
                    user: Auth::user(),
                    formType: $formType,
                    formData: $formData,
                    submissionId: $submissionId ? (int)$submissionId : null,
                    title: $title,
                    uploadedFiles: $uploadedFiles,
                    removeAttachmentIds: $removeAttachmentIds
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
                title: $title,
                uploadedFiles: $uploadedFiles,
                removeAttachmentIds: $removeAttachmentIds
            );

            $redirect = redirect()->route('submissions.show', $submission->id)
                ->with('success', "Pengajuan berhasil disubmit dengan nomor dokumen: {$submission->document_number}. Proses persetujuan telah dimulai.");

            if (strtoupper((string) ($formType->code ?? '')) === 'FPRD') {
                $redirect->with('fprd_submitted_notice', true);
            }

            return $redirect;
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['represented_employee_id' => $e->getMessage()])->with('error', $e->getMessage());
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

    /**
     * Save changes made by HR to any form submission currently at the HR review stage.
     */
    public function hrUpdate(Request $request, FormSubmission $submission): RedirectResponse
    {
        $user = Auth::user();
        $submission->loadMissing(['formType.fields', 'approvals']);

        if (!$submission->canBeEditedByHrAtHrStage($user)) {
            abort(403, 'Hanya HR pada tahap pemeriksaan HR yang berwenang mengedit dokumen ini.');
        }

        $formType = $submission->formType;
        $title = $request->input('submission_title');

        if ($request->hasFile('lampiran') && !is_array($request->file('lampiran'))) {
            $request->merge(['lampiran' => [$request->file('lampiran')]]);
        }

        $rules = [
            'submission_title' => ['required', 'string', 'max:255'],
            'lampiran' => ['nullable'],
            'lampiran.*' => ['nullable', 'file', 'max:2048', 'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png'],
            'remove_attachments' => ['nullable', 'array'],
            'remove_attachments.*' => ['integer'],
        ];

        $messages = [
            'submission_title.required' => 'Judul / Perihal pengajuan wajib diisi.',
            'lampiran.*.max' => 'Ukuran setiap berkas lampiran tidak boleh melebihi 2MB.',
            'lampiran.*.mimes' => 'Format berkas lampiran harus berupa PDF, DOC, DOCX, XLS, XLSX, JPG, JPEG, atau PNG.',
        ];

        if ($formType->code === 'FPRD') {
            $rules['fprd_use_bod'] = ['nullable', 'in:ya,tidak'];
            $rules['fprd_bod_user_ids'] = ($request->input('fprd_use_bod') === 'ya')
                ? ['required', 'array', 'min:1']
                : ['nullable', 'array'];
            $rules['fprd_bod_user_ids.*'] = ['integer', 'exists:users,id'];
        }

        $request->validate($rules, $messages);

        $formData = $request->except([
            '_token',
            '_method',
            'action',
            'submission_id',
            'submission_title',
            'represented_employee_id',
            'lampiran',
            'remove_attachments',
            'return_to',
        ]);

        $uploadedFiles = $request->file('lampiran');
        if ($uploadedFiles && !is_array($uploadedFiles)) {
            $uploadedFiles = [$uploadedFiles];
        }
        $uploadedFiles = $uploadedFiles ?: [];
        $removeAttachmentIds = $request->input('remove_attachments', []);

        try {
            $this->submissionService->updateByHr(
                actor: $user,
                submission: $submission,
                formData: $formData,
                title: $title,
                uploadedFiles: $uploadedFiles,
                removeAttachmentIds: $removeAttachmentIds
            );

            $returnTo = (string) $request->input('return_to', '');
            $targetRoute = $returnTo === 'show'
                ? route('submissions.show', $submission->id)
                : route('verifier.review', $submission->id);

            return redirect($targetRoute)
                ->with('success', "Perubahan data oleh HR pada dokumen #{$submission->document_number} berhasil disimpan.");
        } catch (Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    /**
     * Save changes made by the original owner/creator on a submitted form
     * while no other approver has approved yet.
     */
    public function ownerUpdate(Request $request, FormSubmission $submission): RedirectResponse
    {
        $user = Auth::user();
        $submission->loadMissing(['formType.fields', 'approvals']);

        if (
            $submission->status === FormSubmission::STATUS_DRAFT
            || !$submission->canBeEditedByOwnerBeforeApproval($user)
        ) {
            abort(403, 'Pengajuan tidak dapat diubah karena sudah mendapatkan persetujuan atau bukan milik Anda.');
        }

        $formType = $submission->formType;
        $title = $request->input('submission_title');

        if ($request->hasFile('lampiran') && !is_array($request->file('lampiran'))) {
            $request->merge(['lampiran' => [$request->file('lampiran')]]);
        }

        $rules = [
            'submission_title' => ['required', 'string', 'max:255'],
            'lampiran' => ['nullable'],
            'lampiran.*' => ['nullable', 'file', 'max:2048', 'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png'],
            'remove_attachments' => ['nullable', 'array'],
            'remove_attachments.*' => ['integer'],
        ];

        $messages = [
            'submission_title.required' => 'Judul / Perihal pengajuan wajib diisi.',
            'lampiran.*.max' => 'Ukuran setiap berkas lampiran tidak boleh melebihi 2MB.',
            'lampiran.*.mimes' => 'Format berkas lampiran harus berupa PDF, DOC, DOCX, XLS, XLSX, JPG, JPEG, atau PNG.',
        ];

        if ($formType->code === 'FPRD') {
            $rules['fprd_use_bod'] = ['nullable', 'in:ya,tidak'];
            $rules['fprd_bod_user_ids'] = ($request->input('fprd_use_bod') === 'ya')
                ? ['required', 'array', 'min:1']
                : ['nullable', 'array'];
            $rules['fprd_bod_user_ids.*'] = ['integer', 'exists:users,id'];
        }

        $request->validate($rules, $messages);

        $formData = $request->except([
            '_token',
            '_method',
            'action',
            'submission_id',
            'submission_title',
            'represented_employee_id',
            'lampiran',
            'remove_attachments',
            'return_to',
        ]);

        $uploadedFiles = $request->file('lampiran');
        if ($uploadedFiles && !is_array($uploadedFiles)) {
            $uploadedFiles = [$uploadedFiles];
        }
        $uploadedFiles = $uploadedFiles ?: [];
        $removeAttachmentIds = $request->input('remove_attachments', []);

        try {
            $this->submissionService->updateSubmittedByOwner(
                actor: $user,
                submission: $submission,
                formData: $formData,
                title: $title,
                uploadedFiles: $uploadedFiles,
                removeAttachmentIds: $removeAttachmentIds
            );

            return redirect()->route('submissions.show', $submission->id)
                ->with('success', "Perubahan pada dokumen #{$submission->document_number} berhasil disimpan.");
        } catch (Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function show(FormSubmission $submission): View
    {
        $user = Auth::user();
        $submission->loadMissing('formType');

        // Authorization check: Represented owner, delegated creator, verifiers, admins, HC recap viewers, or Business team on FBAP
        if (!$this->canUserViewSubmission($user, $submission)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat dokumen ini.');
        }

        $submission->load([
            'formType.fields',
            'values.field',
            'attachments',
            'approvals.user',
            'histories.user',
            'currentApproval',
            'createdByUser',
            'representedEmployee.position',
            'updatedByUser',
            'delegation',
        ]);

        $auditLogs = $user->canViewDocumentAudit()
            ? AuditLog::with('user')
                ->where('auditable_type', FormSubmission::class)
                ->where('auditable_id', $submission->id)
                ->latest()
                ->limit(50)
                ->get()
            : collect();

        $pdfPreviewHtml = '';
        try {
            $pdfPreviewHtml = $this->pdfService->renderHtml($submission);
        } catch (Exception $e) {
            $pdfPreviewHtml = '';
        }

        $reassignmentContexts = [];
        if ($user->isAdmin()) {
            $approvalService = app(\App\Services\ApprovalService::class);
            foreach ($submission->approvals as $appr) {
                $ctx = $approvalService->getReassignmentContext($appr);
                $reassignmentContexts[$appr->id] = [
                    'can_reassign' => $ctx['can_reassign'],
                    'reason_blocked' => $ctx['reason_blocked'],
                    'target_role_label' => $ctx['target_role_label'],
                    'candidates' => $ctx['candidates']->map(static fn (User $c): array => [
                        'id' => $c->id,
                        'name' => $c->name,
                        'employee_id' => $c->employee_id ?? 'N/A',
                        'position' => $c->position?->name ?? 'Pejabat Terkait',
                        'division' => $c->division?->name ?? 'Kantor Pusat',
                    ])->values()->all(),
                ];
            }
        }

        return view('submissions.show', compact('submission', 'user', 'auditLogs', 'pdfPreviewHtml', 'reassignmentContexts'));
    }

    /**
     * Reassign a pending/in_review approval step to an eligible replacement official (Admin only).
     */
    public function reassignApproval(Request $request, \App\Models\FormApproval $approval): RedirectResponse
    {
        $user = Auth::user();
        if (!$user || !$user->isAdmin()) {
            abort(403, 'Hanya Administrator yang berwenang mengalihkan approval.');
        }

        $validated = $request->validate([
            'new_verifier_id' => ['required', 'integer', 'exists:users,id'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
        ], [
            'new_verifier_id.required' => 'Pejabat pengganti wajib dipilih.',
            'new_verifier_id.exists' => 'Pejabat pengganti tidak ditemukan.',
            'reason.required' => 'Alasan pengalihan wajib diisi.',
            'reason.min' => 'Alasan pengalihan minimal 3 karakter.',
        ]);

        $newVerifier = User::with(['position', 'division'])->findOrFail((int) $validated['new_verifier_id']);

        try {
            app(\App\Services\ApprovalService::class)->reassignVerifier(
                $approval,
                $newVerifier,
                $user,
                $validated['reason']
            );

            return redirect()->route('submissions.show', $approval->form_submission_id)
                ->with('success', "Approval tahap '{$approval->step_name}' berhasil dialihkan kepada {$newVerifier->name}.");
        } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
            abort(403, $e->getMessage());
        } catch (Exception $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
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
        $submission->loadMissing(['formType', 'user', 'representedEmployee']);
        if (!$this->canUserViewSubmission(Auth::user(), $submission)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengunduh PDF dokumen ini.');
        }

        try {
            return $this->pdfService->downloadPdf($submission, Auth::user());
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function streamPdf(FormSubmission $submission)
    {
        $submission->loadMissing(['formType', 'user', 'representedEmployee']);
        if (!$this->canUserViewSubmission(Auth::user(), $submission)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat PDF dokumen ini.');
        }

        try {
            return $this->pdfService->streamPdf($submission);
        } catch (Exception $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function downloadAttachment(FormSubmission $submission, FormAttachment $attachment)
    {
        $user = Auth::user();

        if ($attachment->form_submission_id !== $submission->id) {
            abort(404, 'Berkas lampiran tidak ditemukan pada dokumen ini.');
        }

        $submission->loadMissing('formType');

        // Authorization check
        if (!$this->canUserViewSubmission($user, $submission)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengunduh lampiran dokumen ini.');
        }

        $disk = $this->resolveAttachmentDisk($attachment->file_path);
        if ($disk === null) {
            abort(404, 'File lampiran fisik tidak ditemukan di server.');
        }

        $content = Storage::disk($disk)->get($attachment->file_path);
        $mime = $this->resolveAttachmentMime($attachment, $disk);
        $safeFilename = str_replace(['"', "\r", "\n"], '', $attachment->file_name);

        return response($content, 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) strlen($content),
            'Content-Disposition' => 'attachment; filename="' . $safeFilename . '"',
        ]);
    }

    public function previewAttachment(FormSubmission $submission, FormAttachment $attachment)
    {
        $user = Auth::user();

        if ($attachment->form_submission_id !== $submission->id) {
            abort(404, 'Berkas lampiran tidak ditemukan pada dokumen ini.');
        }

        $submission->loadMissing('formType');

        $isHcRecipient = $user->canAccessHcDocumentConfirmation();
        if (!$this->canUserViewSubmission($user, $submission) && !$isHcRecipient) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat lampiran dokumen ini.');
        }

        $disk = $this->resolveAttachmentDisk($attachment->file_path);
        if ($disk === null) {
            abort(404, 'File lampiran fisik tidak ditemukan di server.');
        }

        $content = Storage::disk($disk)->get($attachment->file_path);
        $mime = $this->resolveAttachmentMime($attachment, $disk);
        $safeFilename = str_replace(['"', "\r", "\n"], '', $attachment->file_name);

        return response($content, 200, [
            'Content-Type' => $mime,
            'Content-Length' => (string) strlen($content),
            'Content-Disposition' => 'inline; filename="' . $safeFilename . '"',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /**
     * Check whether a user may view a submission, its PDF preview, or its attachments.
     * Submitted BA Penyimpangan (FBAP) documents are viewable by all colleagues in the same division.
     */
    protected function canUserViewSubmission(User $user, FormSubmission $submission): bool
    {
        $isParticipant = (int) $submission->user_id === (int) $user->id
            || ($submission->created_by_user_id !== null && (int) $submission->created_by_user_id === (int) $user->id);

        if ($isParticipant || $user->isAdmin() || $user->isVerifier() || $user->canAccessEmployeeRecap() || $submission->canBeEditedByHrAtHrStage($user)) {
            return true;
        }

        if ($submission->approvals()->where('user_id', $user->id)->exists()) {
            return true;
        }

        if (strtoupper((string) ($submission->formType?->code ?? '')) === 'FBAP' && $submission->status !== FormSubmission::STATUS_DRAFT) {
            if ($user->isBod() || $user->isHr()) {
                return true;
            }

            $submission->loadMissing(['user', 'representedEmployee']);
            $ownerDivisionId = $submission->user?->division_id ?? $submission->representedEmployee?->division_id;

            return $user->division_id !== null
                && $ownerDivisionId !== null
                && (int) $user->division_id === (int) $ownerDivisionId;
        }

        return false;
    }

    /**
     * Resolve attachment storage disk across public and fallback local disks.
     */
    private function resolveAttachmentDisk(?string $filePath): ?string
    {
        if (!$filePath) {
            return null;
        }

        if (Storage::disk('public')->exists($filePath)) {
            return 'public';
        }

        if (Storage::disk('local')->exists($filePath)) {
            return 'local';
        }

        return null;
    }

    /**
     * Resolve reliable MIME type for inline browser rendering (images and PDFs).
     */
    private function resolveAttachmentMime(FormAttachment $attachment, string $disk): string
    {
        $ext = strtolower(pathinfo((string) ($attachment->file_name ?: $attachment->file_path), PATHINFO_EXTENSION));
        $extMap = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'jpe' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'pdf' => 'application/pdf',
        ];

        if (isset($extMap[$ext])) {
            return $extMap[$ext];
        }

        $storedMime = (string) ($attachment->file_type ?? '');
        if ($storedMime !== '' && str_contains($storedMime, '/') && $storedMime !== 'application/octet-stream') {
            return $storedMime;
        }

        return Storage::disk($disk)->mimeType($attachment->file_path) ?: 'application/octet-stream';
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
