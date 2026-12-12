<?php

namespace App\Http\Controllers;

use App\Models\HppCustomer;
use App\Models\HppDocument;
use App\Models\HppProject;
use App\Models\HppRevision;
use App\Models\HppShippingCondition;
use App\Models\HppSupplier;
use App\Models\User;
use App\Services\HppCalculationService;
use App\Services\HppPdfService;
use App\Services\HppWorkflowService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class HppDocumentController extends Controller
{
    public function __construct(
        public HppWorkflowService $workflowService,
        public HppCalculationService $calculationService,
        public HppPdfService $pdfService
    ) {
    }

    /**
     * List all accessible HPP 1 documents.
     */
    public function index(Request $request): View
    {
        $user = Auth::user();
        abort_unless($user->hasAnyHppVisibility(), 403, 'Anda tidak memiliki hak akses ke modul rahasia FORM HPP 1.');

        $query = HppDocument::with(['project', 'currentRevision', 'creator']);

        if (!$user->canAccessHpp()) {
            $query->where(function ($q) use ($user): void {
                $q->where('created_by', $user->id)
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
            $query->where('status', (string) $request->input('status'));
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
            HppDocument::STATUS_DRAFT,
            HppDocument::STATUS_PREVIEW,
            HppDocument::STATUS_WAITING_SIGNATURE,
            HppDocument::STATUS_PARTIALLY_APPROVED,
            HppDocument::STATUS_REVISION_REQUESTED,
            HppDocument::STATUS_REJECTED,
            HppDocument::STATUS_APPROVED,
            HppDocument::STATUS_AMENDED,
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
        abort_unless($user->canAccessHpp(), 403, 'Hanya pengguna Divisi Bisnis / Admin berwenang yang dapat membuat FORM HPP 1.');

        return view('hpp.form', $this->buildFormViewData(null, $request->integer('project_id') ?: null));
    }

    /**
     * Store a new HPP 1 document (Draft or directly Submit for signature from Live PDF Editor).
     */
    public function store(Request $request): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->canAccessHpp(), 403, 'Akses ditolak.');

        $payload = $this->validatePayload($request);
        $document = $this->workflowService->createDocument($user, $payload);

        if ($request->input('after_save') === 'submit') {
            try {
                $submitted = $this->workflowService->submitForApproval($document->currentRevision, $user);

                return redirect()
                    ->route('hpp.show', $document->id)
                    ->with('success', "Dokumen {$submitted->document_number} berhasil diajukan untuk proses tanda tangan.");
            } catch (DomainException $e) {
                return redirect()
                    ->route('hpp.edit', $document->id)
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
            ->with('success', "Draft FORM HPP 1 ({$document->currentRevision->document_number}) berhasil disimpan.");
    }

    /**
     * Show editable form for current draft/preview/revision-requested revision.
     */
    public function edit(HppDocument $document): View|RedirectResponse
    {
        $user = Auth::user();
        abort_unless($document->isAccessibleBy($user) && ($user->canAccessHpp() || (int) $document->created_by === (int) $user->id), 403, 'Akses ditolak.');

        $revision = $document->currentRevision()->with([
            'logisticsItems',
            'materialItems',
            'shippingConditions',
            'shippingAlternatives',
            'documentNotes',
            'signers',
        ])->firstOrFail();

        if ($revision->isLocked()) {
            return redirect()
                ->route('hpp.show', $document->id)
                ->with('error', 'Dokumen yang sudah diajukan atau disetujui terkunci. Gunakan tombol Amendment / Revisi untuk membuat revisi baru.');
        }

        return view('hpp.form', $this->buildFormViewData($document, $document->hpp_project_id, $revision));
    }

    /**
     * Save changes to current editable revision.
     */
    public function update(Request $request, HppDocument $document): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($document->isAccessibleBy($user) && ($user->canAccessHpp() || (int) $document->created_by === (int) $user->id), 403, 'Akses ditolak.');

        $revision = $document->currentRevision()->firstOrFail();
        $payload = $this->validatePayload($request);

        try {
            $updated = $this->workflowService->updateRevision($revision, $user, $payload);
        } catch (DomainException $e) {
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
                    ->with('error', $e->getMessage());
            }
        }

        if ($request->input('after_save') === 'preview') {
            return redirect()
                ->route('hpp.preview', $document->id)
                ->with('success', "Perubahan {$updated->document_number} disimpan.");
        }

        return redirect()
            ->route('hpp.edit', $document->id)
            ->with('success', "Perubahan dokumen {$updated->document_number} berhasil disimpan.");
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
            'revisions.creator',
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

        return view('hpp.show', compact(
            'document',
            'revision',
            'compareAgainst',
            'compareDiff',
            'actionableSigner'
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
     * Download PDF (serves immutable archived PDF when Approved, or generated PDF otherwise).
     */
    public function downloadPdf(Request $request, HppDocument $document): Response
    {
        $user = Auth::user();
        abort_unless($document->isAccessibleBy($user), 403, 'Akses ditolak.');

        $revision = $this->resolveRequestedRevision($document, $request);
        $bytes = $this->pdfService->renderPdfBytes($revision, false);
        $filename = preg_replace('/[^A-Za-z0-9\-_]/', '_', $revision->document_number) . '.pdf';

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
        abort_unless($document->isAccessibleBy($user) && ($user->canAccessHpp() || (int) $document->created_by === (int) $user->id), 403, 'Akses ditolak.');

        $revision = $document->currentRevision()->firstOrFail();

        try {
            $submitted = $this->workflowService->submitForApproval($revision, $user);
        } catch (DomainException $e) {
            return redirect()->route('hpp.preview', $document->id)->with('error', $e->getMessage());
        }

        return redirect()
            ->route('hpp.show', $document->id)
            ->with('success', "Dokumen {$submitted->document_number} berhasil diajukan untuk proses tanda tangan dan notifikasi telah dikirim.");
    }

    /**
     * Create a new revision amendment (-1, -2, ...) preserving prior revision data untouched.
     */
    public function amend(Request $request, HppDocument $document): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->canAccessHpp() || (int) $document->created_by === (int) $user->id, 403, 'Akses ditolak.');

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
        abort_unless($user->canAccessHpp(), 403, 'Akses ditolak.');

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
        abort_unless($user->canAccessHpp(), 403, 'Akses ditolak.');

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
        abort_unless($user->canAccessHpp(), 403, 'Akses ditolak.');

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
        abort_unless($user->canAccessHpp(), 403, 'Akses ditolak.');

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
     * Delete a draft document that has never been submitted or approved.
     */
    public function destroy(HppDocument $document): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($user->canAccessHpp() || (int) $document->created_by === (int) $user->id, 403, 'Akses ditolak.');

        if ($document->revisions()->whereNotIn('status', [HppDocument::STATUS_DRAFT, HppDocument::STATUS_PREVIEW])->exists()) {
            return back()->with('error', 'Dokumen yang sudah pernah diajukan atau memiliki riwayat persetujuan tidak boleh dihapus.');
        }

        $number = $document->base_document_number;
        $document->delete();

        return redirect()->route('hpp.index')->with('success', "Draft dokumen {$number} berhasil dihapus.");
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

        return [
            'document' => $document,
            'revision' => $revision,
            'selectedProjectId' => $projectId ?? $projects->first()?->id,
            'nextSequenceNumber' => max(1, $nextSequence),
            'projects' => $projects,
            'customers' => $customers,
            'suppliers' => $suppliers,
            'shippingConditionTemplates' => $shippingConditionTemplates,
            'users' => $users,
        ];
    }

    /**
     * Extract either JSON-encoded `payload_json` or direct form/API request arrays and validate cleanly.
     *
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request): array
    {
        $raw = $this->extractPayload($request);

        return Validator::make($raw, [
            'hpp_project_id' => ['required_without:project_name', 'nullable', 'integer', 'exists:hpp_projects,id'],
            'document_date' => ['required', 'date'],
            'hpp_customer_id' => ['nullable', 'integer', 'exists:hpp_customers,id'],
            'customer_name' => ['required', 'string', 'max:255'],
            'project_name' => ['nullable', 'string', 'max:255'],
            'project_location' => ['nullable', 'string', 'max:255'],
            'loading_origin' => ['nullable', 'string', 'max:255'],
            'item_name' => ['required', 'string', 'max:255'],
            'quantity' => ['nullable', 'numeric', 'min:0'],
            'unit' => ['nullable', 'string', 'max:40'],
            'header_note' => ['nullable', 'string'],
            'logistics_section_label' => ['nullable', 'string', 'max:60'],
            'material_section_title' => ['nullable', 'string', 'max:120'],
            'additional_cost_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'additional_cost_label' => ['nullable', 'string', 'max:150'],
            'tax_note' => ['nullable', 'string', 'max:100'],
            'valid_from' => ['nullable', 'date'],
            'valid_until' => ['nullable', 'date'],
            'validity_note' => ['nullable', 'string', 'max:200'],
            'approval_mode' => ['nullable', 'in:sequential,parallel'],
            'revision_summary' => ['nullable', 'string', 'max:1000'],
            'logistics_items' => ['nullable', 'array'],
            'logistics_items.*.item_name' => ['required_with:logistics_items', 'string', 'max:255'],
            'logistics_items.*.price' => ['nullable', 'numeric', 'min:0'],
            'logistics_items.*.qty_factor' => ['nullable', 'numeric', 'min:0.0001'],
            'material_items' => ['nullable', 'array'],
            'material_items.*.item_name' => ['required_with:material_items', 'string', 'max:255'],
            'material_items.*.price' => ['nullable', 'numeric', 'min:0'],
            'shipping_conditions' => ['nullable', 'array'],
            'alternatives' => ['nullable', 'array'],
            'document_notes' => ['nullable', 'array'],
            'signers' => ['nullable', 'array'],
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
