<?php

namespace App\Http\Controllers;

use App\Models\FormSubmission;
use App\Models\FormType;
use App\Models\HcDocumentConfirmation;
use App\Models\User;
use App\Services\NotificationService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HcDocumentConfirmationController extends Controller
{
    /**
     * Send completed & signed document confirmation (with attachments) to HC (Rani).
     *
     * @param Request $request
     * @param FormSubmission $submission
     * @return RedirectResponse
     */
    public function store(Request $request, FormSubmission $submission): RedirectResponse
    {
        $user = $request->user();

        // Must be the owner or administrator
        if ($submission->user_id !== $user->id && !$user->isAdmin()) {
            abort(403, 'Anda tidak memiliki hak untuk mengonfirmasikan dokumen ini.');
        }

        // Must be completed & eligible for Send-to-HC (FBAP, FPRD & non-completed/void documents cannot be sent to HC)
        $submission->loadMissing('formType');
        if (!$submission->canSendToHc()) {
            $code = strtoupper((string) ($submission->formType?->code ?? ''));
            $errMsg = match ($code) {
                'FBAP' => 'Dokumen Berita Acara Penyimpangan (BAP) tidak menggunakan fitur kirim konfirmasi ke HC.',
                'FPRD' => 'Dokumen Form Pengajuan dan Realisasi Dana (FPRD) tidak menggunakan fitur kirim konfirmasi ke HC.',
                default => 'Dokumen belum selesai disetujui secara keseluruhan oleh para pejabat verifier.',
            };

            return redirect()
                ->route('submissions.show', $submission->id)
                ->with('error', $errMsg);
        }

        $validated = $request->validate([
            'sender_notes' => 'nullable|string|max:1000',
        ]);

        // Find Rani (Human Capital Staff)
        $rani = User::query()
            ->where('username', 'rani.ap')
            ->orWhere('name', 'like', '%RANI ANDRI PERMATASARI%')
            ->orWhere(function ($q) {
                $q->where('name', 'like', '%Rani%')
                  ->whereHas('department', fn($dq) => $dq->where('name', 'like', '%Human Capital%'));
            })
            ->first();

        if (!$rani) {
            // Fallback to active HC staff or administrator
            $rani = User::whereHas('department', fn($dq) => $dq->where('name', 'like', '%Human Capital%'))->first()
                ?: User::where('username', 'admin')->first();
        }

        $attachmentsCount = $submission->attachments()->count();

        $confirmation = HcDocumentConfirmation::updateOrCreate(
            ['form_submission_id' => $submission->id],
            [
                'user_id' => $user->id,
                'recipient_id' => $rani?->id,
                'status' => HcDocumentConfirmation::STATUS_PENDING,
                'sender_notes' => $validated['sender_notes'] ?? null,
                'attachments_count' => $attachmentsCount,
                'sent_at' => now(),
                'checked_by' => null,
                'checked_at' => null,
                'hc_notes' => null,
            ]
        );

        if ($rani) {
            NotificationService::send(
                recipient: $rani,
                title: 'Dokumen Selesai Approval Masuk ke HC',
                message: "Dokumen {$submission->formType->name} (#{$submission->document_number}) dari {$submission->submitter_name} telah selesai di-acc dan dikonfirmasikan ke HC" . ($attachmentsCount > 0 ? " beserta {$attachmentsCount} berkas lampiran." : '.'),
                type: 'HC_CONFIRMATION_RECEIVED',
                submission: $submission,
                actionUrl: route('hc.confirmations.index', ['search' => $submission->document_number])
            );
        }

        $msg = "Dokumen resmi bertanda tangan (#{$submission->document_number})";
        if ($attachmentsCount > 0) {
            $msg .= " beserta {$attachmentsCount} berkas lampiran";
        }
        $msg .= " berhasil dikirimkan ke Tim Human Capital untuk diverifikasi.";

        if ($request->boolean('redirect_back')) {
            return back()->with('success', $msg);
        }

        return redirect()
            ->route('submissions.show', $submission->id)
            ->with('status', $msg);
    }

    /**
     * Display the list of incoming document confirmations for HC.
     *
     * @param Request $request
     * @return View
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        if (!$user->canAccessHcDocumentConfirmation()) {
            abort(403, 'Akses khusus untuk Tim Human Capital.');
        }

        $query = HcDocumentConfirmation::query()->with([
            'submission.formType',
            'submission.values',
            'submission.attachments.uploader',
            'submission.user.division',
            'sender.division',
            'sender.department',
            'recipient',
            'checkedBy',
        ]);

        // Search bar
        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('sender_notes', 'like', "%{$search}%")
                  ->orWhere('hc_notes', 'like', "%{$search}%")
                  ->orWhereHas('submission', function ($sq) use ($search) {
                      $sq->where('document_number', 'like', "%{$search}%")
                         ->orWhere('title', 'like', "%{$search}%")
                         ->orWhere('submitter_name', 'like', "%{$search}%")
                         ->orWhere('submitter_employee_id', 'like', "%{$search}%")
                         ->orWhereHas('user', function ($uq) use ($search) {
                             $uq->where('name', 'like', "%{$search}%")
                                ->orWhere('employee_id', 'like', "%{$search}%");
                         })
                         ->orWhereHas('formType', function ($ftq) use ($search) {
                             $ftq->where('name', 'like', "%{$search}%")
                                ->orWhere('code', 'like', "%{$search}%");
                         });
                  });
            });
        }

        // Date range filter
        $startDate = $this->parseDateFilter($request->input('start_date'));
        $endDate = $this->parseDateFilter($request->input('end_date'));

        if ($startDate && $endDate) {
            $query->whereBetween('sent_at', [
                $startDate->copy()->startOfDay(),
                $endDate->copy()->endOfDay(),
            ]);
        } elseif ($startDate) {
            $query->where('sent_at', '>=', $startDate->copy()->startOfDay());
        } elseif ($endDate) {
            $query->where('sent_at', '<=', $endDate->copy()->endOfDay());
        }

        // Month & Year shortcut filters
        if ($request->filled('month')) {
            $query->whereMonth('sent_at', (int) $request->input('month'));
        }
        if ($request->filled('year')) {
            $query->whereYear('sent_at', (int) $request->input('year'));
        }

        // Status filter
        if ($request->filled('status')) {
            $query->where('status', (string) $request->input('status'));
        }

        // Group matching confirmations into non-empty FormType folders (prioritizing pending/unchecked counts)
        $allMatchedForFolders = (clone $query)->get();
        $folderGroups = $allMatchedForFolders
            ->groupBy(fn (HcDocumentConfirmation $conf): int => (int) ($conf->submission?->form_type_id ?? 0))
            ->filter(fn ($items, int $formTypeId): bool => $formTypeId > 0 && $items->isNotEmpty())
            ->map(function ($items, int $formTypeId): array {
                $formType = $items->first()?->submission?->formType;
                $pendingCount = $items->where('status', HcDocumentConfirmation::STATUS_PENDING)->count();
                $verifiedCount = $items->where('status', HcDocumentConfirmation::STATUS_VERIFIED)->count();

                return [
                    'form_type_id' => $formTypeId,
                    'code' => (string) ($formType?->code ?? 'DOC'),
                    'name' => (string) ($formType?->name ?? 'Dokumen'),
                    'total_count' => $items->count(),
                    'pending_count' => $pendingCount,
                    'verified_count' => $verifiedCount,
                ];
            })
            ->sortBy([
                ['pending_count', 'desc'],
                ['total_count', 'desc'],
            ])
            ->values();

        $selectedFormTypeId = $request->filled('form_type_id') ? (int) $request->input('form_type_id') : null;
        if ($selectedFormTypeId !== null && !$folderGroups->contains(fn (array $f): bool => $f['form_type_id'] === $selectedFormTypeId)) {
            $selectedFormTypeId = null;
        }

        // Form Type filter
        if ($selectedFormTypeId !== null) {
            $query->whereHas('submission', function ($sq) use ($selectedFormTypeId) {
                $sq->where('form_type_id', $selectedFormTypeId);
            });
        }

        $showTable = $selectedFormTypeId !== null
            || $request->filled('search')
            || $request->filled('status')
            || $request->filled('start_date')
            || $request->filled('end_date')
            || $request->filled('month')
            || $request->filled('year');

        // Quick statistics
        $stats = [
            'total_received' => HcDocumentConfirmation::count(),
            'total_pending' => HcDocumentConfirmation::where('status', HcDocumentConfirmation::STATUS_PENDING)->count(),
            'total_verified' => HcDocumentConfirmation::where('status', HcDocumentConfirmation::STATUS_VERIFIED)->count(),
            'total_attachments' => (int) HcDocumentConfirmation::sum('attachments_count'),
        ];

        $confirmations = $query->latest('sent_at')->paginate(15)->withQueryString();
        $formTypes = FormType::where('is_active', true)->orderBy('name')->get();

        return view('hc.confirmations.index', compact(
            'confirmations',
            'stats',
            'formTypes',
            'startDate',
            'endDate',
            'folderGroups',
            'selectedFormTypeId',
            'showTable'
        ));
    }

    /**
     * Submit review / checking feedback by HC Staff.
     *
     * @param Request $request
     * @param HcDocumentConfirmation $confirmation
     * @return RedirectResponse
     */
    public function review(Request $request, HcDocumentConfirmation $confirmation): RedirectResponse
    {
        $user = $request->user();

        if (!$user->canAccessHcDocumentConfirmation()) {
            abort(403, 'Akses khusus untuk Tim Human Capital.');
        }

        $validated = $request->validate([
            'status' => 'required|in:verified,needs_revision,pending',
            'hc_notes' => 'nullable|string|max:1000',
        ]);

        $confirmation->update([
            'status' => $validated['status'],
            'hc_notes' => $validated['hc_notes'] ?? null,
            'checked_by' => $user->id,
            'checked_at' => now(),
        ]);

        // Send notification to submitter
        $statusLabel = $confirmation->getStatusLabel();
        NotificationService::send(
            recipient: $confirmation->user,
            title: "Pemeriksaan Dokumen oleh HC ({$user->name})",
            message: "Dokumen #{$confirmation->submission->document_number} telah diverifikasi oleh {$user->name}. Hasil: {$statusLabel}" . ($confirmation->hc_notes ? ". Catatan: {$confirmation->hc_notes}" : ''),
            type: 'HC_CONFIRMATION_REVIEWED',
            submission: $confirmation->submission,
            actionUrl: route('submissions.show', $confirmation->form_submission_id)
        );

        return redirect()
            ->route('hc.confirmations.index')
            ->with('status', "Hasil pemeriksaan dokumen #{$confirmation->submission->document_number} berhasil disimpan.");
    }

    /**
     * Parse date string formatted as dd/mm/yyyy or yyyy-mm-dd into Carbon instance.
     *
     * @param mixed $val
     * @return Carbon|null
     */
    protected function parseDateFilter(mixed $val): ?Carbon
    {
        if (empty($val) || !is_scalar($val)) {
            return null;
        }

        $str = trim((string) $val);

        // dd/mm/yyyy
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $str, $m)) {
            return Carbon::createFromDate((int) $m[3], (int) $m[2], (int) $m[1]);
        }

        // yyyy-mm-dd
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $str, $m)) {
            return Carbon::createFromDate((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        try {
            return Carbon::parse($str);
        } catch (\Exception $e) {
            return null;
        }
    }
}
