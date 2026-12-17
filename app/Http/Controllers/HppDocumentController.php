<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\FormMenu;
use App\Models\HppCustomer;
use App\Models\HppDocument;
use App\Models\HppDocumentContributor;
use App\Models\HppDocumentVersion;
use App\Models\HppItem;
use App\Models\HppProject;
use App\Models\HppRevision;
use App\Models\HppShippingCondition;
use App\Models\HppSupplier;
use App\Models\HppUnit;
use App\Models\User;
use App\Services\FormDelegationService;
use App\Services\HppCalculationService;
use App\Services\HppEditorLockService;
use App\Services\HppPdfService;
use App\Services\HppVersionHistoryService;
use App\Services\HppWorkflowService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class HppDocumentController extends Controller
{
    public function __construct(
        public HppWorkflowService $workflowService,
        public HppCalculationService $calculationService,
        public HppPdfService $pdfService,
        public ?HppVersionHistoryService $versionService = null,
        public ?HppEditorLockService $lockService = null
    ) {
        $this->versionService = $this->versionService ?? app(HppVersionHistoryService::class);
        $this->lockService = $this->lockService ?? app(HppEditorLockService::class);
    }

    /**
     * List all accessible HPP 1 documents.
     */
    public function index(Request $request): View
    {
        $user = Auth::user();
        abort_unless($user->hasAnyHppVisibility(), 403, 'Anda tidak memiliki hak akses ke modul rahasia FORM HPP 1.');

        $query = HppDocument::with([
            'project',
            'currentRevision',
            'creator',
            'representedEmployee',
            'contributors',
            'activeLock.lockedByUser',
        ]);

        if (!$user->canAccessHpp()) {
            $query->where(function ($q) use ($user): void {
                $q->where('created_by', $user->id)
                    ->orWhere('created_by_user_id', $user->id)
                    ->orWhere('represented_employee_id', $user->id)
                    ->orWhereHas('contributors', function ($cq) use ($user): void {
                        $cq->where('user_id', $user->id);
                    })
                    ->orWhereHas('revisions.signers', function ($sq) use ($user): void {
                        $sq->where('user_id', $user->id)
                            ->orWhere('email', $user->email);
                    });
            });
        }

        if ($request->filled('project_id')) {
            $query->where('hpp_project_id', (int) $request->input('project_id'));
        }

        if ($request->filled('status')) {
            $filterStatus = (string) $request->input('status');
            $statusMap = [
                'Draft' => [HppDocument::STATUS_DRAFT, HppDocument::STATUS_PREVIEW, HppDocument::STATUS_REVISION_REQUESTED],
                'Menunggu Approval' => [HppDocument::STATUS_WAITING_SIGNATURE, HppDocument::STATUS_PARTIALLY_APPROVED],
                'Dibatalkan' => [HppDocument::STATUS_CANCELLED, HppDocument::STATUS_REJECTED],
                'Dokumen Selesai' => [HppDocument::STATUS_APPROVED],
            ];
            if (isset($statusMap[$filterStatus])) {
                $query->whereIn('status', $statusMap[$filterStatus]);
            } else {
                $query->where('status', $filterStatus);
            }
        }

        if ($request->filled('q')) {
            $search = trim((string) $request->input('q'));
            $query->where(function ($q) use ($search): void {
                $q->where('base_document_number', 'like', "%{$search}%")
                    ->orWhereHas('currentRevision', function ($rq) use ($search): void {
                        $rq->where('document_number', 'like', "%{$search}%")
                            ->orWhere('customer_name', 'like', "%{$search}%")
                            ->orWhere('project_name', 'like', "%{$search}%")
                            ->orWhere('item_name', 'like', "%{$search}%");
                    });
            });
        }

        $documents = $query->orderByDesc('updated_at')->paginate(15)->withQueryString();
        $projects = HppProject::where('is_active', true)->orderBy('name')->get();
        $statuses = [
            'Draft',
            'Menunggu Approval',
            'Dibatalkan',
            'Dokumen Selesai',
        ];

        $pendingSignCount = $user->canAccessHpp() || $user->hasAnyHppVisibility()
            ? HppDocument::whereIn('status', [
                HppDocument::STATUS_WAITING_SIGNATURE,
                HppDocument::STATUS_PARTIALLY_APPROVED,
            ])->whereHas('currentRevision.signers', function ($q) use ($user): void {
                $q->where('status', 'pending')
                    ->where(function ($uq) use ($user): void {
                        $uq->where('user_id', $user->id)->orWhere('email', $user->email);
                    });
            })->count()
            : 0;

        return view('hpp.index', compact('documents', 'projects', 'statuses', 'pendingSignCount'));
    }

    /**
     * Show the FORM HPP 1 builder page.
     */
    public function create(Request $request): View
    {
        $user = Auth::user();
        abort_unless($user->canCreateHpp(), 403, 'Hanya pengguna Divisi Bisnis / Admin / pemegang delegasi yang dapat membuat FORM HPP 1.');

        return view('hpp.form', $this->buildFormViewData(null, $request->integer('project_id') ?: null));
    }

    /**
     * Store a new HPP 1 document (Draft or directly Submit for signature from Live PDF Editor).
     */
    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->canCreateHpp(), 403, 'Akses ditolak.');

        $isDraftMode = $request->input('after_save') !== 'submit';
        $payload = $this->validatePayload($request, $user, null, $isDraftMode);

        try {
            $document = $this->workflowService->createDocument($user, $payload);
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['represented_employee_id' => $e->getMessage()])->with('error', $e->getMessage());
        }

        if ($request->input('after_save') === 'submit') {
            try {
                $submitted = $this->workflowService->submitForApproval($document->currentRevision, $user);

                return redirect()
                    ->route('hpp.show', $document->id)
                    ->with('success', "Dokumen {$submitted->document_number} berhasil diajukan untuk proses tanda tangan.");
            } catch (DomainException $e) {
                return redirect()
                    ->route('hpp.edit', $document->id)
                    ->withInput()
                    ->with('error', $e->getMessage());
            }
        }

        if ($request->input('after_save') === 'preview') {
            return redirect()
                ->route('hpp.preview', $document->id)
                ->with('success', "Dokumen {$document->currentRevision->document_number} tersimpan.");
        }

        return redirect()
            ->route('hpp.edit', $document->id)
            ->with('success', "Draft FORM HPP 1 ({$document->currentRevision->document_number}) berhasil disimpan ke database.");
    }

    /**
     * Show editable form for current draft/preview/revision-requested revision.
     */
    public function edit(HppDocument $document): View|RedirectResponse
    {
        $user = Auth::user();
        abort_unless(
            $document->isAccessibleBy($user) && $document->canBeEditedBy($user),
            403,
            'Anda hanya memiliki akses Lihat (Viewer) atau tidak berwenang mengedit dokumen HPP 1 ini.'
        );

        $revision = $document->currentRevision()->with([
            'logisticsItems',
            'materialItems',
            'shippingConditions',
            'shippingAlternatives',
            'documentNotes',
            'signers',
        ])->firstOrFail();

        if ($revision->isLocked() || $document->isCancelled() || $document->isFinalCompleted()) {
            return redirect()
                ->route('hpp.show', $document->id)
                ->with('error', 'Dokumen yang sudah diajukan, selesai, atau dibatalkan tidak dapat diedit secara langsung.');
        }

        try {
            $activeLock = $this->lockService->acquireLock($document, $user);
        } catch (DomainException $e) {
            return redirect()
                ->route('hpp.show', $document->id)
                ->with('error', $e->getMessage());
        }

        $viewData = $this->buildFormViewData($document, $document->hpp_project_id, $revision);
        $viewData['activeLock'] = $activeLock;

        return view('hpp.form', $viewData);
    }

    /**
     * Save changes to current editable revision.
     */
    public function update(Request $request, HppDocument $document): RedirectResponse
    {
        $user = Auth::user();
        abort_unless(
            $document->isAccessibleBy($user) && $document->canBeEditedBy($user),
            403,
            'Anda tidak memiliki izin Editor untuk mengubah dokumen HPP 1 ini.'
        );

        $revision = $document->currentRevision()->firstOrFail();
        $isDraftMode = $request->input('after_save') !== 'submit';
        $payload = $this->validatePayload($request, $user, $document, $isDraftMode);

        try {
            $updated = $this->workflowService->updateRevision($revision, $user, $payload, $isDraftMode ? 'draft_saved' : 'updated');
        } catch (DomainException $e) {
            if (str_contains($e->getMessage(), 'Konflik versi')) {
                return back()->withInput()->with('error', $e->getMessage());
            }
            if (str_contains($e->getMessage(), 'delegasi')) {
                return back()->withInput()->withErrors(['represented_employee_id' => $e->getMessage()])->with('error', $e->getMessage());
            }

            return redirect()->route('hpp.show', $document->id)->with('error', $e->getMessage());
        }

        if ($request->input('after_save') === 'submit') {
            try {
                $submitted = $this->workflowService->submitForApproval($updated, $user);

                return redirect()
                    ->route('hpp.show', $document->id)
                    ->with('success', "Dokumen {$submitted->document_number} berhasil diajukan untuk proses tanda tangan.");
            } catch (DomainException $e) {
                return redirect()
                    ->route('hpp.edit', $document->id)
                    ->withInput()
                    ->with('error', $e->getMessage());
            }
        }

        if ($request->input('after_save') === 'draft_and_exit') {
            $this->lockService->releaseLock($document, $user);

            return redirect()
                ->route('hpp.show', $document->id)
                ->with('success', "Draft perubahan {$updated->document_number} disimpan dan kunci edit telah dilepaskan.");
        }

        if ($request->input('after_save') === 'preview') {
            return redirect()
                ->route('hpp.preview', $document->id)
                ->with('success', "Perubahan {$updated->document_number} disimpan.");
        }

        return redirect()
            ->route('hpp.edit', $document->id)
            ->with('success', "Draft perubahan dokumen {$updated->document_number} berhasil disimpan.");
    }

    /**
     * Persistent database autosave endpoint for draft/editable HPP 1 documents.
     */
    public function autosave(Request $request): JsonResponse
    {
        $user = Auth::user();
        $documentId = $request->integer('document_id') ?: null;

        if ($documentId) {
            $document = HppDocument::findOrFail($documentId);
            if (!$document->isAccessibleBy($user) || !$document->canBeEditedBy($user)) {
                return response()->json(['message' => 'Anda tidak memiliki izin Editor untuk menyimpan dokumen ini.'], 403);
            }
        } else {
            if (!$user->canCreateHpp()) {
                return response()->json(['message' => 'Anda tidak memiliki hak akses membuat dokumen FORM HPP 1.'], 403);
            }
            $document = null;
        }

        $payload = $this->validatePayload($request, $user, $document, true);

        try {
            if ($document === null) {
                $document = $this->workflowService->createDocument($user, $payload);
                $this->lockService->acquireLock($document, $user);
                $revision = $document->currentRevision;
            } else {
                $revision = $document->currentRevision()->firstOrFail();
                $revision = $this->workflowService->updateRevision($revision, $user, $payload, 'autosaved');
                $document = $document->fresh();
            }
        } catch (DomainException $e) {
            $isLockError = str_contains($e->getMessage(), 'sedang diedit');
            $isConflict = str_contains($e->getMessage(), 'Konflik versi');
            $status = $isLockError ? 423 : ($isConflict ? 409 : 422);

            return response()->json([
                'conflict' => $isConflict,
                'locked' => $isLockError,
                'message' => $e->getMessage(),
                'current_version_lock' => $document?->fresh()?->version_lock,
            ], $status);
        }

        return response()->json([
            'document_id' => $document->id,
            'document_number' => $revision->document_number,
            'edit_url' => route('hpp.edit', $document->id),
            'update_url' => route('hpp.update', $document->id),
            'unlock_url' => route('hpp.lock.release', $document->id),
            'heartbeat_url' => route('hpp.heartbeat', $document->id),
            'version_lock' => (int) $document->version_lock,
            'current_version_number' => (int) $document->current_version_number,
            'last_modified_text' => 'Terakhir diubah ' . ($document->last_modified_at?->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i') ?? now()->timezone('Asia/Jakarta')->translatedFormat('d F Y, H:i')) . ' oleh ' . $document->displayLastModifiedByFor($user),
        ]);
    }

    /**
     * Display document overview, calculation ledger, revision history, and diff comparison.
     */
    public function show(Request $request, HppDocument $document): View
    {
        $user = Auth::user();
        abort_unless($document->isAccessibleBy($user), 403, 'Anda tidak berwenang mengakses dokumen HPP 1 ini.');

        $document->load([
            'project',
            'creator',
            'createdByUser',
            'representedEmployee.position',
            'updatedByUser',
            'cancelledByUser',
            'delegation',
            'activeLock.lockedByUser',
            'contributors.user.position',
            'versions' => fn ($q) => $q->with('details')->limit(30),
            'revisions.creator',
            'revisions.createdByUser',
            'revisions.updatedByUser',
            'revisions.representedEmployee',
            'revisions.signers',
            'approvalHistories' => fn ($q) => $q->with('revision')->limit(50),
        ]);

        $selectedRevId = $request->integer('revision_id') ?: $document->current_revision_id;
        $revision = HppRevision::with([
            'logisticsItems',
            'materialItems',
            'shippingConditions',
            'shippingAlternatives',
            'additionalCosts',
            'calculationDetails',
            'documentNotes',
            'signers.user',
            'parentRevision',
        ])->where('hpp_document_id', $document->id)
            ->where('id', $selectedRevId)
            ->first() ?? $document->currentRevision()->firstOrFail();

        $compareDiff = null;
        $compareAgainst = $revision->parentRevision;
        if ($request->filled('compare_with')) {
            $candidate = HppRevision::where('hpp_document_id', $document->id)
                ->where('id', $request->integer('compare_with'))
                ->first();
            if ($candidate && $candidate->id !== $revision->id) {
                $compareAgainst = $candidate;
            }
        }

        if ($compareAgainst) {
            $compareDiff = $this->calculationService->computeRevisionDiff($compareAgainst, $revision);
        }

        $actionableSigner = $this->workflowService->getActionableSignerForUser($revision, $user);

        $auditLogs = $user->canViewDocumentAudit()
            ? AuditLog::with('user')
                ->where('auditable_type', HppDocument::class)
                ->where('auditable_id', $document->id)
                ->latest()
                ->limit(50)
                ->get()
            : collect();

        $collaboratorCandidates = $document->canManageContributors($user)
            ? User::with(['position', 'division'])
                ->where('is_active', true)
                ->where('id', '!=', $document->created_by)
                ->orderBy('name')
                ->get()
                ->filter(fn (User $candidate): bool => $candidate->isBusinessDivisionOrBod())
                ->values()
            : collect();

        $activeLock = $document->getValidActiveLock();

        $groupProgress = [];
        foreach (['membuat' => 'Membuat', 'mengetahui' => 'Mengetahui', 'menyetujui' => 'Menyetujui'] as $grpKey => $grpLabel) {
            $grpSigners = $revision->signers->where('signer_group', $grpKey);
            $groupProgress[$grpKey] = [
                'label' => $grpLabel,
                'total' => $grpSigners->count(),
                'done' => $grpSigners->where('status', 'approved')->count(),
            ];
        }

        $pdfPreviewHtml = $this->pdfService->renderHtml($revision, $revision->status !== HppDocument::STATUS_APPROVED);

        return view('hpp.show', compact(
            'document',
            'revision',
            'compareAgainst',
            'compareDiff',
            'actionableSigner',
            'auditLogs',
            'collaboratorCandidates',
            'activeLock',
            'groupProgress',
            'pdfPreviewHtml'
        ));
    }

    /**
     * Mandatory Preview PDF page before Submit / Pengajuan Tanda Tangan.
     */
    public function preview(HppDocument $document): View
    {
        $user = Auth::user();
        abort_unless($document->isAccessibleBy($user), 403, 'Akses ditolak.');

        $revision = $document->currentRevision()->with(['signers', 'shippingAlternatives'])->firstOrFail();
        $revision = $this->workflowService->markPreviewed($revision, $user);

        return view('hpp.preview', [
            'document' => $document->fresh(['project']),
            'revision' => $revision,
            'pdfStreamUrl' => route('hpp.pdf.preview', [$document->id, 'revision_id' => $revision->id, 'v' => $revision->updated_at?->timestamp ?? time()]),
            'pdfDownloadUrl' => route('hpp.pdf.download', [$document->id, 'revision_id' => $revision->id]),
        ]);
    }

    /**
     * Stream inline PDF binary for the in-app PDF viewer.
     */
    public function streamPreviewPdf(Request $request, HppDocument $document): Response
    {
        $user = Auth::user();
        abort_unless($document->isAccessibleBy($user), 403, 'Akses ditolak.');

        $revision = $this->resolveRequestedRevision($document, $request);
        $bytes = $this->pdfService->renderPdfBytes($revision, $revision->status !== HppDocument::STATUS_APPROVED);
        $filename = preg_replace('/[^A-Za-z0-9\-_]/', '_', $revision->document_number) . '.pdf';

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$filename}\"",
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    /**
     * Download PDF (Draft/In-Progress downloads carry DRAFT watermark; Approved downloads official final archive).
     */
    public function downloadPdf(Request $request, HppDocument $document): Response
    {
        $user = Auth::user();
        abort_unless($document->isAccessibleBy($user), 403, 'Akses ditolak.');

        $revision = $this->resolveRequestedRevision($document, $request);
        abort_if($document->isCancelled(), 403, 'Dokumen yang telah dibatalkan tidak dapat diunduh.');

        $isFinalApproved = $revision->status === HppDocument::STATUS_APPROVED
            || ($revision->archived_pdf_path !== null && $document->isFinalCompleted());

        $bytes = $this->pdfService->renderPdfBytes($revision, !$isFinalApproved);
        $suffix = $isFinalApproved ? '' : '-DRAFT';
        $filename = preg_replace('/[^A-Za-z0-9\-_]/', '_', $revision->document_number) . "{$suffix}.pdf";

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Submit document from Preview PDF step into the approval signature workflow.
     */
    public function submit(HppDocument $document): RedirectResponse
    {
        $user = Auth::user();
        abort_unless(
            $document->isAccessibleBy($user) && $document->canBeEditedBy($user),
            403,
            'Akses ditolak.'
        );

        $revision = $document->currentRevision()->firstOrFail();

        try {
            $submitted = $this->workflowService->submitForApproval($revision, $user);
        } catch (DomainException $e) {
            return redirect()->route('hpp.edit', $document->id)->with('error', $e->getMessage());
        }

        return redirect()
            ->route('hpp.show', $document->id)
            ->with('success', "Dokumen {$submitted->document_number} berhasil diajukan untuk proses tanda tangan dan notifikasi telah dikirim.");
    }

    /**
     * Add or update a contributor (Viewer / Editor) for collaborative work on this HPP 1 document.
     */
    public function storeContributor(Request $request, HppDocument $document): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($document->canManageContributors($user), 403, 'Hanya pembuat dokumen atau Administrator yang dapat mengatur kontributor.');

        $validated = $request->validate([
            'user_id' => ['required'],
            'role' => ['required', 'in:editor,viewer'],
        ], [
            'user_id.required' => 'Pilih pegawai yang akan ditambahkan sebagai kontributor.',
            'role.in' => 'Peran kontributor harus Editor atau Viewer.',
        ]);

        if ((string) $validated['user_id'] === 'all_bisnis_bod') {
            $targets = User::with(['position', 'division'])
                ->where('is_active', true)
                ->where('id', '!=', $document->created_by)
                ->orderBy('name')
                ->get()
                ->filter(fn (User $candidate): bool => $candidate->isBusinessDivisionOrBod())
                ->values();

            foreach ($targets as $targetUser) {
                HppDocumentContributor::updateOrCreate(
                    [
                        'hpp_document_id' => $document->id,
                        'user_id' => $targetUser->id,
                    ],
                    [
                        'role' => $validated['role'],
                        'added_by' => $user->id,
                    ]
                );
            }

            AuditLog::log(
                action: 'HPP1_ADD_CONTRIBUTOR',
                notes: "Membagikan akses {$validated['role']} kepada semua Divisi Bisnis & BOD ({$targets->count()} pegawai) pada {$document->base_document_number}",
                auditable: $document,
                newValues: [
                    'scope' => 'all_bisnis_bod',
                    'count' => $targets->count(),
                    'role' => $validated['role'],
                ],
                documentNumber: $document->base_document_number
            );

            return back()->with('success', "Dokumen berhasil dibagikan kepada semua Divisi Bisnis & BOD ({$targets->count()} pegawai, " . strtoupper($validated['role']) . ').');
        }

        if (!ctype_digit((string) $validated['user_id'])) {
            return back()->with('error', 'Pilihan kontributor tidak valid.');
        }

        $targetUser = User::with(['position', 'division'])->findOrFail((int) $validated['user_id']);
        HppDocumentContributor::updateOrCreate(
            [
                'hpp_document_id' => $document->id,
                'user_id' => $targetUser->id,
            ],
            [
                'role' => $validated['role'],
                'added_by' => $user->id,
            ]
        );

        AuditLog::log(
            action: 'HPP1_ADD_CONTRIBUTOR',
            notes: "Menambahkan {$targetUser->name} sebagai {$validated['role']} pada {$document->base_document_number}",
            auditable: $document,
            newValues: [
                'contributor_user_id' => $targetUser->id,
                'contributor_name' => $targetUser->name,
                'role' => $validated['role'],
            ],
            documentNumber: $document->base_document_number
        );

        return back()->with('success', "{$targetUser->name} berhasil ditambahkan sebagai kontributor (" . strtoupper($validated['role']) . ').');
    }

    /**
     * Remove a contributor's shared access from this HPP 1 document.
     */
    public function destroyContributor(HppDocument $document, HppDocumentContributor $contributor): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($document->canManageContributors($user), 403, 'Akses ditolak.');
        abort_unless((int) $contributor->hpp_document_id === (int) $document->id, 404);

        $removedName = $contributor->user?->name ?? ('User #' . $contributor->user_id);
        $contributor->delete();

        AuditLog::log(
            action: 'HPP1_REMOVE_CONTRIBUTOR',
            notes: "Mencabut akses kontributor {$removedName} dari {$document->base_document_number}",
            auditable: $document,
            documentNumber: $document->base_document_number
        );

        return back()->with('success', "Akses kontributor {$removedName} berhasil dihapus.");
    }

    /**
     * Update Single Editor Lock heartbeat while editing.
     */
    public function heartbeat(HppDocument $document): JsonResponse
    {
        $user = Auth::user();
        if (!$document->isAccessibleBy($user) || !$document->canBeEditedBy($user)) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        try {
            $lock = $this->lockService->refreshHeartbeat($document, $user);
        } catch (DomainException $e) {
            $activeLock = $document->getValidActiveLock();

            return response()->json([
                'locked_by_other' => true,
                'locked_by_name' => $activeLock?->lockedByUser?->name,
                'message' => $e->getMessage(),
            ], 423);
        }

        return response()->json([
            'locked_by_other' => false,
            'version_lock' => (int) $document->fresh()->version_lock,
            'expires_at' => $lock->expires_at?->toIso8601String(),
            'last_modified_by' => $document->displayLastModifiedByFor($user),
        ]);
    }

    /**
     * Release Single Editor Lock when editor explicitly finishes or leaves Edit mode.
     */
    public function releaseLock(Request $request, HppDocument $document): JsonResponse|RedirectResponse
    {
        $user = Auth::user();
        abort_unless($document->isAccessibleBy($user), 403, 'Akses ditolak.');

        $this->lockService->releaseLock($document, $user);

        if ($request->expectsJson()) {
            return response()->json(['released' => true]);
        }

        return redirect()
            ->route('hpp.show', $document->id)
            ->with('success', 'Mode edit selesai. Kunci dokumen telah dilepaskan untuk editor lain.');
    }

    /**
     * Administrator emergency force-unlock action with audit trail.
     */
    public function forceUnlock(Request $request, HppDocument $document): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->isAdmin(), 403, 'Hanya Administrator yang berwenang melepaskan kunci edit secara paksa.');

        try {
            $this->lockService->forceUnlock($document, $user, (string) $request->input('reason', ''));
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('hpp.show', $document->id)
            ->with('success', 'Kunci edit dokumen berhasil dilepaskan secara darurat dan tercatat dalam Audit Trail.');
    }

    /**
     * Cancel an HPP 1 document with mandatory reason.
     */
    public function cancel(Request $request, HppDocument $document): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($document->isAccessibleBy($user) && $document->canBeEditedBy($user), 403, 'Anda tidak berwenang membatalkan dokumen ini.');

        $validated = $request->validate([
            'cancel_reason' => ['required', 'string', 'max:1000'],
        ], [
            'cancel_reason.required' => 'Alasan pembatalan dokumen wajib diisi.',
        ]);

        try {
            $this->workflowService->cancelDocument($document, $user, $validated['cancel_reason']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('hpp.show', $document->id)
            ->with('success', 'Dokumen HPP 1 berhasil dibatalkan dan berstatus read-only.');
    }

    /**
     * Display Google Docs-style Version History & Version Comparison for this HPP 1 document.
     */
    public function versionsIndex(Request $request, HppDocument $document): View
    {
        $user = Auth::user();
        abort_unless($document->isAccessibleBy($user), 403, 'Anda tidak memiliki akses ke riwayat versi dokumen ini.');

        $document->load(['project', 'representedEmployee', 'currentRevision']);
        $versions = HppDocumentVersion::with('details')
            ->where('hpp_document_id', $document->id)
            ->orderByDesc('version_number')
            ->get();

        $compareDiff = null;
        $compareFromVersion = null;
        $compareToVersion = null;

        if ($request->filled('compare_from') && $request->filled('compare_to')) {
            $compareFromVersion = $versions->firstWhere('id', $request->integer('compare_from'));
            $compareToVersion = $versions->firstWhere('id', $request->integer('compare_to'));

            if ($compareFromVersion && $compareToVersion) {
                $compareDiff = $this->versionService->computeSnapshotDiffs(
                    (array) $compareFromVersion->snapshot_payload,
                    (array) $compareToVersion->snapshot_payload
                );
            }
        }

        return view('hpp.versions', compact(
            'document',
            'versions',
            'compareFromVersion',
            'compareToVersion',
            'compareDiff'
        ));
    }

    /**
     * Inspect a specific historical version in read-only mode.
     */
    public function versionShow(HppDocument $document, HppDocumentVersion $version): View
    {
        $user = Auth::user();
        abort_unless($document->isAccessibleBy($user), 403, 'Akses ditolak.');
        abort_unless((int) $version->hpp_document_id === (int) $document->id, 404);

        $version->load('details');
        $snapshot = (array) $version->snapshot_payload;

        return view('hpp.version-preview', compact('document', 'version', 'snapshot'));
    }

    /**
     * Restore a previous version into a new immutable version without deleting newer history.
     */
    public function restoreVersion(HppDocument $document, HppDocumentVersion $version): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($document->isAccessibleBy($user) && $document->canBeEditedBy($user), 403, 'Anda tidak memiliki izin Editor untuk memulihkan versi.');

        try {
            $updated = $this->versionService->restoreVersion($document, $version, $user, $this->workflowService);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('hpp.versions.index', $document->id)
            ->with('success', "Berhasil memulihkan data dari V{$version->version_number} menjadi versi terbaru V{$document->fresh()->current_version_number} ({$updated->document_number}).");
    }

    /**
     * Create a new revision amendment (-1, -2, ...) preserving prior revision data untouched.
     */
    public function amend(Request $request, HppDocument $document): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->canAccessHpp() || (int) $document->created_by === (int) $user->id || (int) $document->created_by_user_id === (int) $user->id, 403, 'Akses ditolak.');

        $validated = $request->validate([
            'revision_reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $newRevision = $this->workflowService->createAmendment($document, $user, $validated['revision_reason'] ?? null);
        } catch (DomainException $e) {
            return redirect()->route('hpp.show', $document->id)->with('error', $e->getMessage());
        }

        return redirect()
            ->route('hpp.edit', $document->id)
            ->with('success', "Revisi baru {$newRevision->document_number} berhasil dibuat. Data revisi sebelumnya tetap tersimpan.");
    }

    /**
     * Create a new HPP project via quick modal or form submission.
     */
    public function storeProject(Request $request): JsonResponse|RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->canCreateHpp(), 403, 'Akses ditolak.');

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:hpp_projects,code'],
            'name' => ['required', 'string', 'max:255'],
            'default_location' => ['nullable', 'string', 'max:255'],
            'default_loading_origin' => ['nullable', 'string', 'max:255'],
        ]);

        $project = HppProject::create([
            'code' => strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', $validated['code'])),
            'name' => trim($validated['name']),
            'default_location' => $validated['default_location'] ?? null,
            'default_loading_origin' => $validated['default_loading_origin'] ?? null,
            'next_sequence' => 1,
            'created_by' => $user->id,
            'is_active' => true,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'project' => $project,
                'message' => 'Proyek HPP berhasil ditambahkan.',
            ], 201);
        }

        return back()->with('success', "Proyek {$project->name} ({$project->code}) berhasil ditambahkan.");
    }

    /**
     * Add a custom reusable shipping condition template without locking existing lists.
     */
    public function storeShippingCondition(Request $request): JsonResponse|RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->canCreateHpp(), 403, 'Akses ditolak.');

        $validated = $request->validate([
            'hpp_project_id' => ['nullable', 'exists:hpp_projects,id'],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'default_divisor' => ['nullable', 'numeric', 'min:0.0001'],
        ]);

        $condition = HppShippingCondition::create([
            'hpp_project_id' => $validated['hpp_project_id'] ?? null,
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'default_divisor' => (float) ($validated['default_divisor'] ?? 1),
            'sort_order' => (int) HppShippingCondition::max('sort_order') + 1,
            'is_active' => true,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['condition' => $condition], 201);
        }

        return back()->with('success', "Kondisi pengiriman '{$condition->name}' berhasil ditambahkan.");
    }

    /**
     * Real-time server calculation preview endpoint (helpful for verifying exact round-up values).
     */
    public function calculatePreview(Request $request): JsonResponse
    {
        $user = Auth::user();
        abort_unless($user->canCreateHpp(), 403, 'Akses ditolak.');

        $payload = $this->extractPayload($request);
        $result = $this->calculationService->calculateFromPayload($payload);

        return response()->json($result);
    }

    /**
     * Download PDF generated directly from current Live PDF Document Editor state.
     */
    public function downloadLivePdf(Request $request): Response
    {
        $user = Auth::user();
        abort_unless($user->canCreateHpp(), 403, 'Akses ditolak.');

        $payload = $this->extractPayload($request);
        $calculated = $this->calculationService->calculateFromPayload($payload);

        $docNumber = trim((string) $request->input('preview_document_number', 'DRAFT/SLI')) ?: 'DRAFT/SLI';
        $revisionNumber = (int) $request->input('preview_revision_number', 0);

        $bytes = $this->pdfService->renderLivePayloadPdfBytes($payload, $calculated, $docNumber, $revisionNumber);
        $filename = (preg_replace('/[^A-Za-z0-9\-_]/', '_', $docNumber) ?: 'FORM-HPP1') . '.pdf';

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Delete an HPP 1 document according to delete access permission & approval stage rule
     * (Membuat -> Mengetahui -> Menyetujui).
     */
    public function destroy(HppDocument $document): RedirectResponse
    {
        $user = Auth::user();
        abort_unless(
            $document->canBeDeletedBy($user),
            403,
            'Anda tidak memiliki hak akses hapus dokumen pada tahapan approval saat ini.'
        );

        $number = $document->currentRevision?->document_number ?? $document->base_document_number;
        $statusLabel = $document->displayStatusLabel();

        AuditLog::log(
            action: 'DELETE_HPP_DOCUMENT',
            notes: "Menghapus dokumen HPP 1 {$number} (status: {$statusLabel}).",
            auditable: $document,
            oldValues: [
                'document_number' => $number,
                'status' => $document->status,
            ],
            documentNumber: $number
        );

        $document->delete();

        return redirect()->route('hpp.index')->with('success', "Dokumen HPP 1 {$number} berhasil dihapus.");
    }

    /**
     * Build shared data arrays for the HPP 1 create/edit builder view.
     *
     * @return array<string, mixed>
     */
    private function buildFormViewData(?HppDocument $document, ?int $projectId = null, ?HppRevision $revision = null): array
    {
        $projects = HppProject::where('is_active', true)->orderBy('name')->get();
        $customers = HppCustomer::where('is_active', true)->orderBy('name')->get();
        $suppliers = HppSupplier::where('is_active', true)->orderBy('name')->get();
        $shippingConditionTemplates = HppShippingCondition::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
        $users = User::with(['position', 'division'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(static fn (User $u): array => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'position' => $u->position?->name ?? 'Staff',
                'division' => $u->division?->name ?? '-',
            ])
            ->values();

        $nextSequence = (int) HppDocument::where('base_document_number', 'like', '%/SLI/%/' . now()->format('Y'))
            ->max('sequence_number') + 1;

        $authUser = Auth::user();
        $hppMenu = FormMenu::resolveForHpp1();
        $selectableEmployees = app(FormDelegationService::class)->getSelectableEmployeesForMenu($authUser, $hppMenu);
        if ($document && $document->represented_employee_id) {
            $already = $selectableEmployees->contains(fn (User $u): bool => (int) $u->id === (int) $document->represented_employee_id);
            if (!$already) {
                $existingRep = User::with(['position', 'division', 'department'])->find($document->represented_employee_id);
                if ($existingRep) {
                    $selectableEmployees = $selectableEmployees->push($existingRep)->values();
                }
            }
        }
        $hasDelegationAccess = $selectableEmployees->count() > 1;
        $selectedRepresentedId = (int) ($revision?->represented_employee_id ?? $document?->represented_employee_id ?? $authUser->id);

        $itemRelations = Schema::hasTable('hpp_item_units')
            ? ['defaultUnit', 'units']
            : ['defaultUnit'];
        $masterItemsQuery = HppItem::with($itemRelations)->where('is_active', true);
        if ($revision?->hpp_item_id) {
            $masterItemsQuery->orWhere('id', $revision->hpp_item_id);
        }
        $masterItems = $masterItemsQuery->orderBy('name')->get();
        $masterUnits = HppUnit::where('is_active', true)->orderBy('code')->get();
        $concurrentEditor = $document?->activeConcurrentEditor($authUser);
        $activeLock = $document?->getValidActiveLock();
        $documentVersions = $document
            ? HppDocumentVersion::with('details')->where('hpp_document_id', $document->id)->orderByDesc('version_number')->get()
            : collect();

        if ($document) {
            $document->loadMissing(['contributors.user.position']);
        }

        $collaboratorCandidates = $document && $document->canManageContributors($authUser)
            ? User::with(['position', 'division'])
                ->where('is_active', true)
                ->where('id', '!=', $document->created_by)
                ->orderBy('name')
                ->get()
                ->filter(fn (User $candidate): bool => $candidate->isBusinessDivisionOrBod())
                ->values()
            : collect();

        return [
            'document' => $document,
            'revision' => $revision,
            'selectedProjectId' => $projectId ?? $projects->first()?->id,
            'nextSequenceNumber' => max(1, $nextSequence),
            'projects' => $projects,
            'customers' => $customers,
            'suppliers' => $suppliers,
            'shippingConditionTemplates' => $shippingConditionTemplates,
            'masterItems' => $masterItems,
            'masterUnits' => $masterUnits,
            'concurrentEditor' => $concurrentEditor,
            'activeLock' => $activeLock,
            'documentVersions' => $documentVersions,
            'users' => $users,
            'selectableEmployees' => $selectableEmployees,
            'hasDelegationAccess' => $hasDelegationAccess,
            'selectedRepresentedId' => $selectedRepresentedId,
            'collaboratorCandidates' => $collaboratorCandidates,
        ];
    }

    /**
     * Extract either JSON-encoded `payload_json` or direct form/API request arrays and validate cleanly.
     *
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, ?User $actor = null, ?HppDocument $existingDocument = null, bool $isDraftMode = false): array
    {
        $raw = $this->extractPayload($request);
        $actor ??= Auth::user();
        $hasDelegationAccess = $actor
            ? app(FormDelegationService::class)->hasActiveDelegationForMenu($actor, FormMenu::resolveForHpp1())
            : false;

        $reqRule = $isDraftMode ? ['nullable'] : ['required'];

        return Validator::make($raw, [
            'represented_employee_id' => (!$isDraftMode && $hasDelegationAccess) ? ['required', 'integer', 'exists:users,id'] : ['nullable', 'integer', 'exists:users,id'],
            'expected_version_lock' => ['nullable', 'integer', 'min:1'],
            'hpp_project_id' => $isDraftMode ? ['nullable', 'integer', 'exists:hpp_projects,id'] : ['required_without:project_name', 'nullable', 'integer', 'exists:hpp_projects,id'],
            'document_date' => array_merge($reqRule, ['date']),
            'hpp_customer_id' => ['nullable', 'integer', 'exists:hpp_customers,id'],
            'customer_name' => array_merge($reqRule, ['string', 'max:255']),
            'project_name' => ['nullable', 'string', 'max:255'],
            'project_location' => ['nullable', 'string', 'max:255'],
            'loading_origin' => ['nullable', 'string', 'max:255'],
            'hpp_item_id' => ['nullable', 'integer', 'exists:hpp_items,id'],
            'item_name' => array_merge($reqRule, ['string', 'max:255']),
            'quantity' => ['nullable', 'numeric', 'min:0'],
            'hpp_unit_id' => ['nullable', 'integer', 'exists:hpp_units,id'],
            'unit' => ['nullable', 'string', 'max:40'],
            'header_note' => ['nullable', 'string'],
            'logistics_section_label' => ['nullable', 'string', 'max:60'],
            'material_section_title' => ['nullable', 'string', 'max:120'],
            'additional_cost_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'material_additional_cost_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'logistics_additional_cost_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'additional_cost_label' => ['nullable', 'string', 'max:150'],
            'tax_note' => ['nullable', 'string', 'max:100'],
            'roundup_digits' => ['nullable', 'integer', 'between:-3,4'],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date'],
            'validity_note' => ['nullable', 'string', 'max:200'],
            'approval_mode' => ['nullable', 'in:sequential,parallel'],
            'revision_summary' => ['nullable', 'string', 'max:1000'],
            'logistics_items' => ['nullable', 'array'],
            'logistics_items.*.hpp_item_id' => ['nullable', 'integer'],
            'logistics_items.*.item_name' => $isDraftMode ? ['nullable', 'string', 'max:255'] : ['required_with:logistics_items', 'string', 'max:255'],
            'logistics_items.*.supplier_name' => ['nullable', 'string', 'max:255'],
            'logistics_items.*.offer_month' => ['nullable', 'string', 'max:80'],
            'logistics_items.*.offer_date' => ['nullable', 'date'],
            'logistics_items.*.price' => ['nullable', 'numeric', 'min:0'],
            'logistics_items.*.price_unit' => ['nullable', 'string', 'max:40'],
            'logistics_items.*.qty_factor' => ['nullable', 'numeric', 'min:0.0001'],
            'logistics_items.*.conversion_quantity' => ['nullable', 'numeric', 'min:0.0001'],
            'logistics_items.*.hpp1_unit' => ['nullable', 'string', 'max:40'],
            'logistics_items.*.price_condition' => ['nullable', 'string', 'max:150'],
            'logistics_items.*.tax_inclusion' => ['nullable', 'string', 'max:150'],
            'logistics_items.*.additional_note' => ['nullable', 'string', 'max:500'],
            'material_items' => ['nullable', 'array'],
            'material_items.*.hpp_item_id' => ['nullable', 'integer'],
            'material_items.*.option_number' => ['nullable', 'integer', 'min:1'],
            'material_items.*.item_name' => $isDraftMode ? ['nullable', 'string', 'max:255'] : ['required_with:material_items', 'string', 'max:255'],
            'material_items.*.supplier_name' => ['nullable', 'string', 'max:255'],
            'material_items.*.price' => ['nullable', 'numeric', 'min:0'],
            'material_items.*.unit' => ['nullable', 'string', 'max:40'],
            'material_items.*.hpp1_unit' => ['nullable', 'string', 'max:40'],
            'material_items.*.conversion_factor' => ['nullable', 'numeric', 'min:0.0001'],
            'material_items.*.conversion_quantity' => ['nullable', 'numeric', 'min:0.0001'],
            'material_items.*.price_condition' => ['nullable', 'string', 'max:150'],
            'material_items.*.so_destination' => ['nullable', 'string', 'max:255'],
            'material_items.*.note' => ['nullable', 'string', 'max:1000'],
            'shipping_conditions' => ['nullable', 'array'],
            'alternatives' => ['nullable', 'array'],
            'document_notes' => ['nullable', 'array'],
            'signers' => ['nullable', 'array'],
        ], [
            'represented_employee_id.required' => 'Field Atas Nama wajib dipilih sebelum mengajukan tanda tangan.',
            'hpp_project_id.required_without' => 'Proyek Master (Sequence Nomor) wajib dipilih atau isi Nama Proyek terlebih dahulu.',
            'hpp_project_id.exists' => 'Proyek Master yang dipilih tidak valid.',
            'document_date.required' => 'Tanggal dokumen HPP 1 wajib diisi.',
            'document_date.date' => 'Format tanggal dokumen tidak valid.',
            'customer_name.required' => 'Nama Customer wajib diisi sebelum mengajukan tanda tangan.',
            'item_name.required' => 'Nama Barang / Item wajib diisi sebelum mengajukan tanda tangan.',
            'quantity.numeric' => 'Quantity barang harus berupa angka.',
            'additional_cost_percent.numeric' => 'Persentase biaya tambahan harus berupa angka.',
            'logistics_items.*.item_name.required_with' => 'Nama item pada tabel logistik wajib diisi.',
            'logistics_items.*.price.numeric' => 'Harga vendor pada tabel logistik harus berupa angka.',
            'material_items.*.item_name.required_with' => 'Nama item pada tabel material wajib diisi.',
            'material_items.*.price.numeric' => 'Harga pada tabel material harus berupa angka.',
        ])->validate();
    }

    /**
     * Decode `payload_json` when sent from Alpine UI or pass request input directly.
     *
     * @return array<string, mixed>
     */
    private function extractPayload(Request $request): array
    {
        if ($request->filled('payload_json')) {
            $decoded = json_decode((string) $request->input('payload_json'), true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        return $request->all();
    }

    private function resolveRequestedRevision(HppDocument $document, Request $request): HppRevision
    {
        if ($request->filled('revision_id')) {
            $found = HppRevision::where('hpp_document_id', $document->id)
                ->where('id', $request->integer('revision_id'))
                ->first();
            if ($found) {
                return $found;
            }
        }

        return $document->currentRevision()->firstOrFail();
    }
}
