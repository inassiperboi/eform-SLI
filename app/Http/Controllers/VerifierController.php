<?php

namespace App\Http\Controllers;

use App\Models\ApprovalHistory;
use App\Models\AuditLog;
use App\Models\FormApproval;
use App\Models\FormSubmission;
use App\Models\FormSubmissionValue;
use App\Models\User;
use App\Services\ApprovalService;
use App\Services\PdfService;
use App\Services\SubmissionService;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
        $search = trim((string) $request->query('search', ''));
        $selectedFormTypeId = $request->filled('form_type_id') ? (int) $request->query('form_type_id') : null;

        // Pending verifications actively waiting for current user's decision (or FBAP GM bypass turn)
        $baseQuery = FormApproval::with(['submission.formType', 'submission.user'])
            ->pendingQueueFor($user->id);

        if ($search !== '') {
            $baseQuery->whereHas('submission', function ($q) use ($search) {
                $q->where('document_number', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhere('submitter_name', 'like', "%{$search}%");
            });
        }

        $allPendingForFolders = (clone $baseQuery)->get();
        $folderGroups = $this->buildFormTypeFolders($allPendingForFolders, 'received_at');

        if ($selectedFormTypeId !== null && !$folderGroups->contains(fn (array $folder): bool => $folder['form_type_id'] === $selectedFormTypeId)) {
            $selectedFormTypeId = null;
        }

        $listQuery = clone $baseQuery;
        if ($selectedFormTypeId !== null) {
            $listQuery->whereHas('submission', function ($q) use ($selectedFormTypeId) {
                $q->where('form_type_id', $selectedFormTypeId);
            });
        }

        $pendingApprovals = $listQuery->latest('received_at')->paginate(10)->withQueryString();
        $totalPendingCount = $allPendingForFolders->count();

        return view('verifier.index', compact(
            'pendingApprovals',
            'search',
            'folderGroups',
            'selectedFormTypeId',
            'totalPendingCount'
        ));
    }

    public function history(Request $request): View
    {
        $user = Auth::user();
        $search = trim((string) $request->query('search', ''));
        $selectedFormTypeId = $request->filled('form_type_id') ? (int) $request->query('form_type_id') : null;

        // History of verifications decided by current user
        $baseQuery = FormApproval::with(['submission.formType', 'submission.user.division'])
            ->where('user_id', $user->id)
            ->whereIn('status', [FormApproval::STATUS_APPROVED, FormApproval::STATUS_REJECTED]);

        if ($search !== '') {
            $baseQuery->whereHas('submission', function ($q) use ($search) {
                $q->where('document_number', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhere('submitter_name', 'like', "%{$search}%");
            });
        }

        $allHistoryForFolders = (clone $baseQuery)->get();
        $folderGroups = $this->buildFormTypeFolders($allHistoryForFolders, 'decided_at');

        if ($selectedFormTypeId !== null && !$folderGroups->contains(fn (array $folder): bool => $folder['form_type_id'] === $selectedFormTypeId)) {
            $selectedFormTypeId = null;
        }

        $listQuery = clone $baseQuery;
        if ($selectedFormTypeId !== null) {
            $listQuery->whereHas('submission', function ($q) use ($selectedFormTypeId) {
                $q->where('form_type_id', $selectedFormTypeId);
            });
        }

        $reviewedApprovals = $listQuery->latest('decided_at')->paginate(10)->withQueryString();
        $totalHistoryCount = $allHistoryForFolders->count();

        return view('verifier.history', compact(
            'reviewedApprovals',
            'search',
            'folderGroups',
            'selectedFormTypeId',
            'totalHistoryCount'
        ));
    }

    /**
     * Group a collection of FormApproval records into non-empty FormType folder cards.
     *
     * @param Collection<int, FormApproval> $approvals
     * @return Collection<int, array<string, mixed>>
     */
    protected function buildFormTypeFolders(Collection $approvals, string $timestampColumn = 'received_at'): Collection
    {
        return $approvals
            ->groupBy(fn (FormApproval $approval): int => (int) ($approval->submission?->form_type_id ?? 0))
            ->filter(fn (Collection $items, int $formTypeId): bool => $formTypeId > 0 && $items->isNotEmpty())
            ->map(function (Collection $items, int $formTypeId) use ($timestampColumn): array {
                $formType = $items->first()?->submission?->formType;

                return [
                    'form_type_id' => $formTypeId,
                    'code' => (string) ($formType?->code ?? 'DOC'),
                    'name' => (string) ($formType?->name ?? 'Dokumen'),
                    'count' => $items->count(),
                    'latest_at' => $items->max($timestampColumn),
                ];
            })
            ->sortByDesc('count')
            ->values();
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

        // Approval assigned to current user for this submission (prioritize active / pending step)
        $userApproval = FormApproval::where('form_submission_id', $submission->id)
            ->where('user_id', $user->id)
            ->orderByRaw('CASE WHEN step_order = ? THEN 0 WHEN status IN (\'pending\', \'in_review\') THEN 1 ELSE 2 END', [(int) $submission->current_step_order])
            ->orderByDesc('step_order')
            ->first();

        $submission->load([
            'formType.fields',
            'values.field',
            'attachments',
            'approvals.user',
            'histories.user'
        ]);

        $isHrRealisasiStep = $currentApproval !== null
            && strtoupper((string) ($submission->formType?->code ?? '')) === 'FPRD'
            && str_contains(strtolower((string) $currentApproval->step_name), 'pengisian realisasi');
        $isFbapGmBypass = FormApproval::canUserBypassStep1AsFbapGm($submission, $user);
        $parallelFbapBod = FormApproval::canUserActOnFbapBodStage($submission, $user);
        if ($parallelFbapBod) {
            $currentApproval = $parallelFbapBod;
        }

        $isCurrentVerifier = ($currentApproval && ($currentApproval->user_id === $user->id || ($isHrRealisasiStep && $user->isHr())))
            || $isFbapGmBypass
            || $parallelFbapBod !== null;
        $isSuperAdmin = $user->hasRole('Super Administrator');

        // Strictly verify that it is the user's turn to decide (or FBAP GM bypass)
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
            'isFbapGmBypass',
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

    public function updateFprdRealisasi(Request $request, FormSubmission $submission): RedirectResponse
    {
        $user = Auth::user();
        $submission->loadMissing(['formType.fields', 'values', 'approvals']);

        abort_unless(
            $submission->canEditFprdRealisasiDetails($user),
            403,
            'Hanya HR yang berwenang mengisi atau mengubah Realisasi Dana pada dokumen ini.'
        );

        $actionMode = (string) $request->input('action_mode', 'save');
        $sendToFinance = $actionMode === 'send_to_finance';

        if ($request->hasFile('lampiran') && !is_array($request->file('lampiran'))) {
            $request->merge(['lampiran' => [$request->file('lampiran')]]);
        }

        $validated = $request->validate([
            'action_mode' => ['nullable', 'in:save,send_to_finance'],
            'realisasi_tanggal' => [$sendToFinance ? 'required' : 'nullable', 'string', 'max:50'],
            'realisasi_nominal' => [$sendToFinance ? 'required' : 'nullable', 'string', 'max:50'],
            'realisasi_rincian' => [$sendToFinance ? 'required' : 'nullable', 'string', 'max:2000'],
            'hr_realisasi_notes' => ['nullable', 'string', 'max:1000'],
            'realisasi_use_bod' => ['nullable', 'in:ya,tidak'],
            'realisasi_bod_user_ids' => ['nullable', 'array'],
            'realisasi_bod_user_ids.*' => ['integer', 'exists:users,id'],
            'realisasi_bod_reason' => ['nullable', 'string', 'max:1000'],
            'lampiran' => ['nullable'],
            'lampiran.*' => ['nullable', 'file', 'max:2048', 'mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png'],
        ], [
            'realisasi_tanggal.required' => 'Tanggal Realisasi wajib diisi sebelum mengirim ke Finance.',
            'realisasi_nominal.required' => 'Nominal Realisasi wajib diisi sebelum mengirim ke Finance.',
            'realisasi_rincian.required' => 'Rincian Realisasi wajib diisi sebelum mengirim ke Finance.',
            'lampiran.*.max' => 'Ukuran setiap berkas lampiran tidak boleh melebihi 2MB.',
            'lampiran.*.mimes' => 'Format berkas lampiran harus berupa PDF, DOC, DOCX, XLS, XLSX, JPG, JPEG, atau PNG.',
        ]);

        $rawNominalInput = trim((string) ($validated['realisasi_nominal'] ?? ''));
        $parsedNominal = $rawNominalInput !== '' ? FormSubmission::parseNumericValue($rawNominalInput) : null;
        $pengajuanNominal = (float) FormSubmission::parseNumericValue($submission->getValue('pengajuan_nominal') ?? 0);
        $isExcessRealisasi = $parsedNominal !== null && $pengajuanNominal > 0 && $parsedNominal > $pengajuanNominal;

        $useRealisasiBod = strtolower(trim((string) ($validated['realisasi_use_bod'] ?? 'tidak'))) === 'ya';
        $realisasiBodReason = trim((string) ($validated['realisasi_bod_reason'] ?? ''));
        $validRealisasiBodIds = collect($validated['realisasi_bod_user_ids'] ?? [])
            ->map(fn ($id): int => (int) $id)
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->values();

        if ($sendToFinance && $isExcessRealisasi && !$useRealisasiBod) {
            return back()->withInput()->withErrors([
                'realisasi_use_bod' => 'Nominal Realisasi melebihi Nominal Pengajuan. Wajib serahkan ke BOD yang dipilih beserta alasannya terlebih dahulu sebelum ke Finance.',
            ]);
        }

        if ($useRealisasiBod) {
            $validRealisasiBodIds = User::with(['position', 'division'])
                ->whereIn('id', $validRealisasiBodIds->all())
                ->where('is_active', true)
                ->get()
                ->filter(fn (User $candidate): bool => $candidate->isBod())
                ->pluck('id')
                ->values();

            if ($sendToFinance && $validRealisasiBodIds->isEmpty()) {
                return back()->withInput()->withErrors([
                    'realisasi_bod_user_ids' => 'Pilih minimal satu BOD (Direksi) jika memerlukan persetujuan BOD atas Realisasi Dana.',
                ]);
            }

            if ($sendToFinance && $realisasiBodReason === '') {
                return back()->withInput()->withErrors([
                    'realisasi_bod_reason' => 'Alasan penyerahan Realisasi Dana ke BOD wajib diisi.',
                ]);
            }
        } else {
            $validRealisasiBodIds = collect();
            $realisasiBodReason = '';
        }

        $rawTanggal = trim((string) ($validated['realisasi_tanggal'] ?? ''));
        $isoTanggal = $rawTanggal !== '' ? FormSubmission::normalizeDateIso($rawTanggal) : null;
        if ($rawTanggal !== '' && $isoTanggal === null) {
            return back()->withInput()->withErrors([
                'realisasi_tanggal' => 'Format Tanggal Realisasi tidak valid. Gunakan format dd/mm/yyyy atau yyyy-mm-dd.',
            ]);
        }

        if ($sendToFinance && ($parsedNominal === null || $parsedNominal <= 0)) {
            return back()->withInput()->withErrors([
                'realisasi_nominal' => 'Nominal Realisasi harus lebih besar dari 0.',
            ]);
        }

        $realisasiRincian = trim((string) ($validated['realisasi_rincian'] ?? ''));
        $storedTanggal = $isoTanggal ?? '';
        $storedNominal = $parsedNominal !== null ? (string) $parsedNominal : '';

        $realisasiFieldLabels = [
            'realisasi_tanggal' => 'Tanggal Realisasi',
            'realisasi_nominal' => 'Nominal Realisasi (Rp)',
            'realisasi_rincian' => 'Rincian Realisasi',
        ];
        $newMap = [
            'realisasi_tanggal' => $storedTanggal,
            'realisasi_nominal' => $storedNominal,
            'realisasi_rincian' => $realisasiRincian,
        ];

        $fieldsByName = $submission->formType?->fields?->keyBy('name') ?? collect();
        $oldValues = [];

        foreach ($realisasiFieldLabels as $fieldName => $defaultLabel) {
            $oldValues[$fieldName] = (string) ($submission->getValue($fieldName) ?? '');
            $fieldDef = $fieldsByName->get($fieldName);

            FormSubmissionValue::updateOrCreate(
                [
                    'form_submission_id' => $submission->id,
                    'field_name' => $fieldName,
                ],
                [
                    'form_field_id' => $fieldDef?->id,
                    'field_label' => $fieldDef?->label ?? $defaultLabel,
                    'value' => $newMap[$fieldName],
                ]
            );
        }

        // Ensure REALISASI is marked in tahap_dana whenever HR fills realisasi
        if ($storedTanggal !== '' || $storedNominal !== '' || $realisasiRincian !== '') {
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
            if (!in_array('REALISASI', $tahapList, true)) {
                $tahapList[] = 'REALISASI';
            }
            $tahapDef = $fieldsByName->get('tahap_dana');
            FormSubmissionValue::updateOrCreate(
                [
                    'form_submission_id' => $submission->id,
                    'field_name' => 'tahap_dana',
                ],
                [
                    'form_field_id' => $tahapDef?->id,
                    'field_label' => $tahapDef?->label ?? 'Tahap Dana',
                    'value' => json_encode(array_values(array_unique($tahapList))),
                ]
            );
        }

        FormSubmissionValue::updateOrCreate(
            [
                'form_submission_id' => $submission->id,
                'field_name' => 'realisasi_use_bod',
            ],
            [
                'form_field_id' => null,
                'field_label' => 'Persetujuan BOD pada Realisasi',
                'value' => $useRealisasiBod ? 'ya' : 'tidak',
            ]
        );
        FormSubmissionValue::updateOrCreate(
            [
                'form_submission_id' => $submission->id,
                'field_name' => 'realisasi_bod_user_ids',
            ],
            [
                'form_field_id' => null,
                'field_label' => 'BOD Penyetuju Realisasi',
                'value' => json_encode($validRealisasiBodIds->all()),
            ]
        );
        FormSubmissionValue::updateOrCreate(
            [
                'form_submission_id' => $submission->id,
                'field_name' => 'realisasi_bod_reason',
            ],
            [
                'form_field_id' => null,
                'field_label' => 'Alasan Penyerahan ke BOD (Realisasi)',
                'value' => $realisasiBodReason,
            ]
        );

        $uploadedFiles = $request->file('lampiran');
        if ($uploadedFiles && !is_array($uploadedFiles)) {
            $uploadedFiles = [$uploadedFiles];
        }
        $uploadedFiles = array_values(array_filter($uploadedFiles ?: []));
        if (!empty($uploadedFiles)) {
            app(SubmissionService::class)->saveAttachments($submission, $user, $uploadedFiles, []);
        }

        $uploadedCount = count($uploadedFiles);
        $attachmentNote = $uploadedCount > 0 ? " Disertai {$uploadedCount} berkas lampiran." : '';

        ApprovalHistory::create([
            'form_submission_id' => $submission->id,
            'user_id' => $user->id,
            'action' => 'UPDATE_FPRD_REALISASI',
            'step_order' => (int) ($submission->current_step_order ?? 1),
            'step_name' => 'Pengisian / Pembaruan Realisasi Dana (HR)',
            'previous_status' => $submission->status,
            'new_status' => $submission->status,
            'comments' => "Rincian Realisasi Dana diperbarui oleh HR ({$user->name}).{$attachmentNote}",
            'action_at' => now(),
        ]);

        AuditLog::log(
            action: 'UPDATE_FPRD_REALISASI',
            notes: "HR ({$user->name}) mengisi/memperbarui Realisasi Dana pada {$submission->document_number}.",
            auditable: $submission,
            oldValues: $oldValues,
            newValues: $newMap,
            documentNumber: $submission->document_number
        );

        if ($sendToFinance) {
            if (!$submission->fresh()->isFprdAwaitingHrRealisasi()) {
                return back()->with('error', 'Dokumen ini belum berada pada tahap pengisian Realisasi HR.');
            }

            try {
                $extraHrNote = trim((string) ($validated['hr_realisasi_notes'] ?? ''));
                if ($useRealisasiBod) {
                    $notes = "Realisasi Dana diserahkan ke BOD. Alasan: {$realisasiBodReason}"
                        . ($extraHrNote !== '' ? " ({$extraHrNote})" : '');
                } else {
                    $notes = $extraHrNote !== '' ? $extraHrNote : 'Realisasi Dana telah diisi oleh HR dan dikirim ke Finance.';
                }
                $this->approvalService->approve($submission->fresh(), $user, $notes);

                $successTarget = $useRealisasiBod ? 'BOD (Direksi) terlebih dahulu sebelum Finance Manager' : 'Finance Manager';
                return redirect()->route('verifier.index')
                    ->with('success', "Realisasi Dana untuk dokumen #{$submission->document_number} berhasil disimpan dan dikirim ke {$successTarget}.");
            } catch (Exception $e) {
                return back()->withInput()->with('error', $e->getMessage());
            }
        }

        return back()->with('success', 'Data Realisasi Dana berhasil disimpan dan diperbarui di dokumen.');
    }

    /**
     * Allow HR to update FBPD (Formulir Biaya Perjalanan Dinas) data & cost breakdowns at the HR review stage.
     */
    public function updateFbpdDetails(Request $request, FormSubmission $submission): RedirectResponse
    {
        $user = Auth::user();
        $submission->loadMissing(['formType.fields', 'values', 'approvals']);

        abort_unless(
            $submission->canEditFbpdByHr($user),
            403,
            'Hanya HR pada tahap pemeriksaan HR yang berwenang mengubah data Formulir Biaya Perjalanan Dinas.'
        );

        $validated = $request->validate([
            'tempat_tujuan' => ['required', 'string', 'max:255'],
            'uraian_tugas' => ['required', 'string', 'max:2000'],
            'hari_uang_makan' => ['nullable', 'numeric', 'min:0'],
            'tarif_uang_makan' => ['nullable', 'string', 'max:50'],
            'hari_uang_transport' => ['nullable', 'numeric', 'min:0'],
            'tarif_uang_transport' => ['nullable', 'string', 'max:50'],
            'nominal_pembayaran_dimuka' => ['nullable', 'string', 'max:50'],
            'keterangan_pembayaran_dimuka' => ['nullable', 'string', 'max:500'],
            'biaya_lain_lain' => ['nullable', 'array'],
            'biaya_lain_lain.*.nama_biaya' => ['nullable', 'string', 'max:255'],
            'biaya_lain_lain.*.nominal' => ['nullable', 'string', 'max:50'],
            'biaya_lain_lain.*.keterangan' => ['nullable', 'string', 'max:500'],
            'nominal_reimbursement' => ['nullable', 'string', 'max:50'],
            'keterangan_reimbursement' => ['nullable', 'string', 'max:2000'],
            'hr_edit_notes' => ['nullable', 'string', 'max:1000'],
            'action_mode' => ['nullable', 'in:save,save_and_approve'],
        ]);

        $hm = FormSubmission::parseNumericValue($validated['hari_uang_makan'] ?? 0);
        $tm = FormSubmission::parseNumericValue($validated['tarif_uang_makan'] ?? 0);
        $totalMakan = $hm * $tm;

        $ht = FormSubmission::parseNumericValue($validated['hari_uang_transport'] ?? 0);
        $tt = FormSubmission::parseNumericValue($validated['tarif_uang_transport'] ?? 0);
        $totalTransport = $ht * $tt;

        $dimukaExtra = FormSubmission::parseNumericValue($validated['nominal_pembayaran_dimuka'] ?? 0);
        $reimburseExtra = FormSubmission::parseNumericValue($validated['nominal_reimbursement'] ?? 0);

        $cleanedRows = [];
        $biayaLainSum = 0.0;
        foreach ((array) ($validated['biaya_lain_lain'] ?? []) as $row) {
            $nama = trim((string) ($row['nama_biaya'] ?? ''));
            $nom = FormSubmission::parseNumericValue($row['nominal'] ?? 0);
            $ket = trim((string) ($row['keterangan'] ?? ''));
            if ($nama === '' && $nom <= 0 && $ket === '') {
                continue;
            }
            $biayaLainSum += $nom;
            $cleanedRows[] = [
                'nama_biaya' => $nama,
                'nominal' => (string) $nom,
                'keterangan' => $ket,
            ];
        }

        $totalDinas = $totalMakan + $totalTransport + $dimukaExtra + $biayaLainSum + $reimburseExtra;

        $updates = [
            'tempat_tujuan' => trim((string) $validated['tempat_tujuan']),
            'uraian_tugas' => trim((string) $validated['uraian_tugas']),
            'hari_uang_makan' => (string) $hm,
            'tarif_uang_makan' => (string) $tm,
            'total_uang_makan' => (string) $totalMakan,
            'hari_uang_transport' => (string) $ht,
            'tarif_uang_transport' => (string) $tt,
            'total_uang_transport' => (string) $totalTransport,
            'nominal_pembayaran_dimuka' => (string) $dimukaExtra,
            'keterangan_pembayaran_dimuka' => trim((string) ($validated['keterangan_pembayaran_dimuka'] ?? '')),
            'biaya_lain_lain' => json_encode($cleanedRows),
            'nominal_reimbursement' => (string) $reimburseExtra,
            'keterangan_reimbursement' => trim((string) ($validated['keterangan_reimbursement'] ?? '')),
            'total_biaya_dinas' => (string) $totalDinas,
        ];

        $fieldsByName = $submission->formType?->fields?->keyBy('name') ?? collect();
        $oldValues = [];

        foreach ($updates as $fieldName => $newVal) {
            $oldValues[$fieldName] = $submission->getValue($fieldName);
            $field = $fieldsByName->get($fieldName);
            $submission->values()->updateOrCreate(
                ['field_name' => $fieldName],
                [
                    'form_field_id' => $field?->id,
                    'field_label' => $field?->label ?? ucwords(str_replace('_', ' ', $fieldName)),
                    'value' => $newVal,
                ]
            );
        }

        $hrNote = trim((string) ($validated['hr_edit_notes'] ?? ''));
        ApprovalHistory::create([
            'form_submission_id' => $submission->id,
            'user_id' => $user->id,
            'action' => 'HR_EDIT_FBPD',
            'step_order' => (int) ($submission->current_step_order ?? 1),
            'step_name' => 'Pemeriksaan & Koreksi Biaya oleh HR',
            'previous_status' => $submission->status,
            'new_status' => $submission->status,
            'comments' => "Data & rincian biaya perjalanan dinas diperbarui oleh HR ({$user->name})." . ($hrNote !== '' ? " Catatan: {$hrNote}" : ''),
            'ip_address' => request()->ip(),
            'action_at' => now(),
        ]);

        AuditLog::log(
            action: 'HR_EDIT_FBPD',
            notes: "HR ({$user->name}) mengubah data/nominal FBPD pada {$submission->document_number}.",
            auditable: $submission,
            oldValues: $oldValues,
            newValues: $updates,
            documentNumber: $submission->document_number
        );

        if (($validated['action_mode'] ?? 'save') === 'save_and_approve') {
            try {
                $this->approvalService->approve(
                    $submission->fresh(),
                    $user,
                    $hrNote !== '' ? $hrNote : 'Pemeriksaan & penyesuaian biaya perjalanan dinas selesai oleh HR.'
                );

                return redirect()->route('verifier.index')
                    ->with('success', "Perubahan HR pada dokumen #{$submission->document_number} berhasil disimpan dan dokumen diselesaikan.");
            } catch (Exception $e) {
                return back()->withInput()->with('error', $e->getMessage());
            }
        }

        return back()->with('success', 'Perubahan data & rincian biaya perjalanan dinas oleh HR berhasil disimpan.');
    }

    /**
     * Allow HR to add or update HR notes on Form Pengajuan Izin (FPI) at any active or completed stage.
     */
    public function updateFpiHrNotes(Request $request, FormSubmission $submission): RedirectResponse
    {
        $user = Auth::user();
        $submission->loadMissing(['formType', 'approvals']);

        abort_unless(
            $submission->canEditFpiHrNotes($user),
            403,
            'Hanya HR yang berwenang menambahkan atau mengubah catatan HR pada Form Pengajuan Izin.'
        );

        $validated = $request->validate([
            'hr_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $notes = trim((string) ($validated['hr_notes'] ?? ''));

        $hrApproval = $submission->approvals()
            ->orderByDesc('step_order')
            ->get()
            ->first(function (FormApproval $appr): bool {
                $txt = strtolower((string) ($appr->step_name . ' ' . $appr->verifier_position));

                return str_contains($txt, 'hr')
                    || str_contains($txt, 'human capital')
                    || str_contains($txt, 'hcm');
            });

        $oldNote = $hrApproval ? $hrApproval->notes : $submission->getValue('catatan_hr');

        if ($hrApproval) {
            $hrApproval->notes = $notes !== '' ? $notes : null;
            $hrApproval->save();
        } else {
            $submission->values()->updateOrCreate(
                ['field_name' => 'catatan_hr'],
                [
                    'form_field_id' => null,
                    'field_label' => 'Catatan HR',
                    'value' => $notes,
                ]
            );
        }

        ApprovalHistory::create([
            'form_submission_id' => $submission->id,
            'user_id' => $user->id,
            'action' => 'HR_NOTE_FPI',
            'step_order' => (int) ($hrApproval?->step_order ?? $submission->current_step_order ?? 1),
            'step_name' => 'Catatan HR (Form Pengajuan Izin)',
            'previous_status' => $submission->status,
            'new_status' => $submission->status,
            'comments' => $notes !== ''
                ? "Catatan HR ditambahkan/diperbarui oleh {$user->name}: {$notes}"
                : "Catatan HR dihapus oleh {$user->name}.",
            'ip_address' => request()->ip(),
            'action_at' => now(),
        ]);

        AuditLog::log(
            action: 'HR_NOTE_FPI',
            notes: "HR ({$user->name}) memperbarui catatan pada {$submission->document_number}.",
            auditable: $submission,
            oldValues: ['hr_notes' => $oldNote],
            newValues: ['hr_notes' => $notes],
            documentNumber: $submission->document_number
        );

        return back()->with('success', 'Catatan HR pada Form Pengajuan Izin berhasil disimpan.');
    }

    public function approve(Request $request, FormSubmission $submission): RedirectResponse
    {
        $user = Auth::user();

        $currentApproval = FormApproval::where('form_submission_id', $submission->id)
            ->where('step_order', $submission->current_step_order)
            ->first();

        $userApproval = FormApproval::where('form_submission_id', $submission->id)
            ->where('user_id', $user->id)
            ->orderByRaw('CASE WHEN step_order = ? THEN 0 WHEN status IN (\'pending\', \'in_review\') THEN 1 ELSE 2 END', [(int) $submission->current_step_order])
            ->orderByDesc('step_order')
            ->first();

        $isFbapGmBypass = FormApproval::canUserBypassStep1AsFbapGm($submission, $user);
        $parallelFbapBod = FormApproval::canUserActOnFbapBodStage($submission, $user);

        // Enforce sequential check: cannot approve if assigned to a future step (unless FBAP GM bypass or FBAP parallel BOD)
        if ($userApproval && $userApproval->step_order > $submission->current_step_order && !$isFbapGmBypass && !$parallelFbapBod) {
            return back()->with('error', "Dokumen #{$submission->document_number} belum dapat diproses oleh Anda. Saat ini dokumen masih menunggu persetujuan pada Tahap {$submission->current_step_order}: {$currentApproval?->step_name} ({$currentApproval?->verifier_name}).");
        }

        $isHrRealisasiStep = $currentApproval !== null
            && strtoupper((string) ($submission->formType?->code ?? '')) === 'FPRD'
            && str_contains(strtolower((string) $currentApproval->step_name), 'pengisian realisasi');

        if (
            !$currentApproval
            || ($currentApproval->user_id !== $user->id && !$user->hasRole('Super Administrator') && !($isHrRealisasiStep && $user->isHr()) && !$isFbapGmBypass && !$parallelFbapBod)
        ) {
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

        $isFbapGmBypass = FormApproval::canUserBypassStep1AsFbapGm($submission, $user);
        $parallelFbapBod = FormApproval::canUserActOnFbapBodStage($submission, $user);

        // Enforce sequential check: cannot reject if assigned to a future step (unless FBAP GM bypass or FBAP parallel BOD)
        if ($userApproval && $userApproval->step_order > $submission->current_step_order && !$isFbapGmBypass && !$parallelFbapBod) {
            return back()->with('error', "Dokumen #{$submission->document_number} belum dapat ditolak oleh Anda karena saat ini masih berada pada Tahap {$submission->current_step_order}: {$currentApproval?->step_name}.");
        }

        if (!$currentApproval || ($currentApproval->user_id !== $user->id && !$user->hasRole('Super Administrator') && !$isFbapGmBypass && !$parallelFbapBod)) {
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
