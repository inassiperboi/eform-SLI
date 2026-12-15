<?php

namespace App\Http\Controllers;

use App\Models\HppApprovalHistory;
use App\Models\HppDocument;
use App\Services\HppWorkflowService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class HppApprovalController extends Controller
{
    public function __construct(
        public HppWorkflowService $workflowService
    ) {
    }

    /**
     * Show HPP 1 approval inbox for documents waiting for the current user's signature.
     */
    public function inbox(): View
    {
        $user = Auth::user();
        abort_unless($user->hasAnyHppVisibility(), 403, 'Anda tidak memiliki hak akses ke modul rahasia FORM HPP 1.');

        $pendingDocuments = HppDocument::with(['project', 'creator', 'representedEmployee', 'currentRevision.signers'])
            ->whereIn('status', [
                HppDocument::STATUS_WAITING_SIGNATURE,
                HppDocument::STATUS_PARTIALLY_APPROVED,
            ])
            ->whereHas('currentRevision.signers', function ($query) use ($user): void {
                $query->where('status', 'pending')
                    ->where(function ($uq) use ($user): void {
                        $uq->where('user_id', $user->id)
                            ->orWhere('email', $user->email);
                    });
            })
            ->orderByDesc('updated_at')
            ->get()
            ->map(function (HppDocument $doc) use ($user): array {
                $revision = $doc->currentRevision;
                $actionable = $revision ? $this->workflowService->getActionableSignerForUser($revision, $user) : null;

                return [
                    'document' => $doc,
                    'revision' => $revision,
                    'is_your_turn' => $actionable !== null,
                    'signer' => $actionable,
                ];
            });

        $signedDocuments = HppDocument::with(['project', 'creator', 'currentRevision.signers'])
            ->whereHas('currentRevision.signers', function ($query) use ($user): void {
                $query->whereIn('status', ['approved', 'rejected', 'revision_requested'])
                    ->where(function ($uq) use ($user): void {
                        $uq->where('user_id', $user->id)
                            ->orWhere('email', $user->email);
                    });
            })
            ->orderByDesc('updated_at')
            ->limit(25)
            ->get();

        return view('hpp.approvals.inbox', compact('pendingDocuments', 'signedDocuments'));
    }

    /**
     * Show dedicated approval & digital signature review page with embedded PDF viewer.
     */
    public function show(HppDocument $document): View
    {
        $user = Auth::user();
        abort_unless($document->isAccessibleBy($user), 403, 'Anda tidak terdaftar pada dokumen HPP 1 ini.');

        $document->load(['project', 'creator']);
        $revision = $document->currentRevision()->with([
            'signers.user',
            'shippingAlternatives',
            'approvalHistories',
        ])->firstOrFail();

        $actionableSigner = $this->workflowService->getActionableSignerForUser($revision, $user);
        $mySignerRecord = $revision->signers->first(fn ($s): bool => $s->matchesUser($user));
        $orderedSigners = $this->workflowService->getOrderedSigners($revision);

        return view('hpp.approvals.show', [
            'document' => $document,
            'revision' => $revision,
            'actionableSigner' => $actionableSigner,
            'mySignerRecord' => $mySignerRecord,
            'orderedSigners' => $orderedSigners,
            'pdfStreamUrl' => route('hpp.pdf.preview', [$document->id, 'revision_id' => $revision->id, 'v' => $revision->updated_at?->timestamp ?? time()]),
        ]);
    }

    /**
     * Record a designated signer's approval (with authorized digital signature), rejection, or revision request.
     */
    public function decide(Request $request, HppDocument $document): RedirectResponse
    {
        $user = Auth::user();
        abort_unless($document->isAccessibleBy($user), 403, 'Akses ditolak.');

        $validated = $request->validate([
            'decision' => ['required', 'in:approved,rejected,revision_requested'],
            'signature_data' => ['nullable', 'string'],
            'decision_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $revision = $document->currentRevision()->firstOrFail();

        try {
            $updated = $this->workflowService->processSignerDecision(
                revision: $revision,
                user: $user,
                decision: $validated['decision'],
                signatureData: $validated['signature_data'] ?? null,
                notes: $validated['decision_notes'] ?? null,
                ip: $request->ip()
            );
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $message = match ($validated['decision']) {
            'approved' => "Dokumen {$updated->document_number} berhasil ditandatangani. Status saat ini: {$updated->status}.",
            'rejected' => "Dokumen {$updated->document_number} telah ditolak.",
            default => "Permintaan revisi untuk {$updated->document_number} telah dikirim kepada pembuat dokumen.",
        };

        return redirect()->route('hpp.approval.show', $document->id)->with('success', $message);
    }

    /**
     * Global Approval History page across accessible HPP 1 documents.
     */
    public function history(Request $request): View
    {
        $user = Auth::user();
        abort_unless($user->hasAnyHppVisibility(), 403, 'Anda tidak memiliki akses ke riwayat persetujuan HPP 1.');

        $docsQuery = HppDocument::with([
            'project',
            'creator',
            'representedEmployee',
            'revisions.signers',
            'revisions.creator',
        ]);

        if (!$user->canAccessHpp()) {
            $docsQuery->where(function ($q) use ($user): void {
                $q->where('created_by', $user->id)
                    ->orWhere('created_by_user_id', $user->id)
                    ->orWhere('represented_employee_id', $user->id)
                    ->orWhereHas('revisions.signers', function ($sq) use ($user): void {
                        $sq->where('user_id', $user->id)->orWhere('email', $user->email);
                    });
            });
        }

        if ($request->filled('q')) {
            $search = trim((string) $request->input('q'));
            $docsQuery->where(function ($q) use ($search): void {
                $q->where('base_document_number', 'like', "%{$search}%")
                    ->orWhereHas('currentRevision', function ($rq) use ($search): void {
                        $rq->where('project_name', 'like', "%{$search}%")
                            ->orWhere('customer_name', 'like', "%{$search}%");
                    });
            });
        }

        if ($request->filled('status')) {
            $docsQuery->where('status', (string) $request->input('status'));
        }

        $documents = $docsQuery->orderByDesc('updated_at')->paginate(12)->withQueryString();

        $recentLogsQuery = HppApprovalHistory::with(['document.project', 'document.representedEmployee', 'revision'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (!$user->canAccessHpp()) {
            $visibleIds = HppDocument::where('created_by', $user->id)
                ->orWhere('created_by_user_id', $user->id)
                ->orWhere('represented_employee_id', $user->id)
                ->orWhereHas('revisions.signers', function ($sq) use ($user): void {
                    $sq->where('user_id', $user->id)->orWhere('email', $user->email);
                })
                ->pluck('id');
            $recentLogsQuery->whereIn('hpp_document_id', $visibleIds);
        }

        $recentLogs = $recentLogsQuery->limit(50)->get();

        return view('hpp.approvals.history', compact('documents', 'recentLogs'));
    }
}
