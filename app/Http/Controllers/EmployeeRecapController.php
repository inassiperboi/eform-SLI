<?php

namespace App\Http\Controllers;

use App\Models\Division;
use App\Models\FormSubmission;
use App\Models\FormType;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class EmployeeRecapController extends Controller
{
    /**
     * Display employee folders summarizing submissions with time-range, status, and form-type filters.
     */
    public function index(Request $request): View
    {
        $viewer = Auth::user();
        abort_unless($viewer->canAccessEmployeeRecap(), 403, 'Anda tidak memiliki hak akses ke menu Rekap Pengajuan Pegawai.');

        $filters = $this->extractFilters($request);

        $filteredSubmissionsQuery = FormSubmission::query()
            ->select(['id', 'user_id', 'form_type_id', 'status', 'submitted_at', 'created_at']);
        $this->applySubmissionFilters($filteredSubmissionsQuery, $filters);

        $matchedSubmissions = $filteredSubmissionsQuery
            ->with('formType:id,code,name')
            ->get();

        $statsByUser = [];
        foreach ($matchedSubmissions as $sub) {
            $uid = (int) $sub->user_id;
            if (!isset($statsByUser[$uid])) {
                $statsByUser[$uid] = [
                    'total' => 0,
                    'approved' => 0,
                    'pending' => 0,
                    'rejected' => 0,
                    'draft' => 0,
                    'voided' => 0,
                    'by_form' => [],
                    'latest_at' => null,
                ];
            }

            $statsByUser[$uid]['total']++;

            if (in_array($sub->status, [FormSubmission::STATUS_APPROVED, FormSubmission::STATUS_COMPLETED], true)) {
                $statsByUser[$uid]['approved']++;
            } elseif (in_array($sub->status, [FormSubmission::STATUS_SUBMITTED, FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW], true)) {
                $statsByUser[$uid]['pending']++;
            } elseif ($sub->status === FormSubmission::STATUS_REJECTED) {
                $statsByUser[$uid]['rejected']++;
            } elseif ($sub->status === FormSubmission::STATUS_VOID) {
                $statsByUser[$uid]['voided']++;
            } else {
                $statsByUser[$uid]['draft']++;
            }

            $code = (string) ($sub->formType?->code ?? 'DOC');
            $statsByUser[$uid]['by_form'][$code] = ($statsByUser[$uid]['by_form'][$code] ?? 0) + 1;

            $activityAt = $sub->submitted_at ?? $sub->created_at;
            if ($activityAt && ($statsByUser[$uid]['latest_at'] === null || $activityAt->gt($statsByUser[$uid]['latest_at']))) {
                $statsByUser[$uid]['latest_at'] = $activityAt;
            }
        }

        $employeesQuery = User::with(['division', 'department', 'position'])
            ->where('is_active', true);

        if ($filters['search'] !== '') {
            $search = $filters['search'];
            $employeesQuery->where(function (Builder $q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('employee_id', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%");
            });
        }

        if ($filters['division_id'] !== '') {
            $employeesQuery->where('division_id', (int) $filters['division_id']);
        }

        $hasContentFilter = $filters['status'] !== '' || $filters['form_type_id'] !== '' || $filters['date_from'] !== '' || $filters['date_to'] !== '';
        $onlyWithSubmissions = $request->boolean('only_with_submissions', $hasContentFilter);

        if ($onlyWithSubmissions) {
            $matchingIds = array_keys($statsByUser);
            $employeesQuery->whereIn('id', empty($matchingIds) ? [-1] : $matchingIds);
        }

        $employees = $employeesQuery->orderBy('name')->get();

        $folders = $employees->map(function (User $emp) use ($statsByUser): array {
            $stat = $statsByUser[$emp->id] ?? [
                'total' => 0,
                'approved' => 0,
                'pending' => 0,
                'rejected' => 0,
                'draft' => 0,
                'voided' => 0,
                'by_form' => [],
                'latest_at' => null,
            ];

            return [
                'employee' => $emp,
                'stats' => $stat,
            ];
        });

        $divisions = Division::where('is_active', true)->orderBy('name')->get();
        $formTypes = FormType::where('is_active', true)->orderBy('name')->get();
        $statusOptions = $this->getStatusOptions();

        return view('recap.index', [
            'folders' => $folders,
            'totalMatchedDocuments' => $matchedSubmissions->count(),
            'onlyWithSubmissions' => $onlyWithSubmissions,
            'filters' => $filters,
            'divisions' => $divisions,
            'formTypes' => $formTypes,
            'statusOptions' => $statusOptions,
        ]);
    }

    /**
     * Open a specific employee's folder and list all matching submissions.
     */
    public function show(Request $request, User $employee): View
    {
        $viewer = Auth::user();
        abort_unless($viewer->canAccessEmployeeRecap(), 403, 'Anda tidak memiliki hak akses ke menu Rekap Pengajuan Pegawai.');

        $employee->load(['division', 'department', 'position']);
        $filters = $this->extractFilters($request);

        $baseQuery = FormSubmission::with(['formType', 'values', 'currentApproval'])
            ->where('user_id', $employee->id);
        $this->applySubmissionFilters($baseQuery, $filters);

        $allForSummary = (clone $baseQuery)->get();
        $summaryByForm = [];
        $summaryByStatus = [
            'total' => $allForSummary->count(),
            'approved' => 0,
            'pending' => 0,
            'rejected' => 0,
            'draft' => 0,
            'voided' => 0,
        ];

        foreach ($allForSummary as $item) {
            $code = (string) ($item->formType?->code ?? 'DOC');
            $name = (string) ($item->formType?->name ?? 'Formulir');
            if (!isset($summaryByForm[$code])) {
                $summaryByForm[$code] = ['code' => $code, 'name' => $name, 'count' => 0];
            }
            $summaryByForm[$code]['count']++;

            if (in_array($item->status, [FormSubmission::STATUS_APPROVED, FormSubmission::STATUS_COMPLETED], true)) {
                $summaryByStatus['approved']++;
            } elseif (in_array($item->status, [FormSubmission::STATUS_SUBMITTED, FormSubmission::STATUS_WAITING_APPROVAL, FormSubmission::STATUS_IN_REVIEW], true)) {
                $summaryByStatus['pending']++;
            } elseif ($item->status === FormSubmission::STATUS_REJECTED) {
                $summaryByStatus['rejected']++;
            } elseif ($item->status === FormSubmission::STATUS_VOID) {
                $summaryByStatus['voided']++;
            } else {
                $summaryByStatus['draft']++;
            }
        }

        $submissions = $baseQuery
            ->orderByRaw('COALESCE(submitted_at, created_at) DESC')
            ->paginate(20)
            ->withQueryString();

        $formTypes = FormType::where('is_active', true)->orderBy('name')->get();
        $statusOptions = $this->getStatusOptions();

        return view('recap.show', [
            'employee' => $employee,
            'submissions' => $submissions,
            'summaryByForm' => $summaryByForm,
            'summaryByStatus' => $summaryByStatus,
            'filters' => $filters,
            'formTypes' => $formTypes,
            'statusOptions' => $statusOptions,
        ]);
    }

    /**
     * Extract normalized filter values from the request.
     *
     * @return array{search: string, division_id: string, form_type_id: string, status: string, date_from: string, date_to: string}
     */
    private function extractFilters(Request $request): array
    {
        return [
            'search' => trim((string) $request->query('search', '')),
            'division_id' => trim((string) $request->query('division_id', '')),
            'form_type_id' => trim((string) $request->query('form_type_id', '')),
            'status' => trim((string) $request->query('status', '')),
            'date_from' => trim((string) $request->query('date_from', '')),
            'date_to' => trim((string) $request->query('date_to', '')),
        ];
    }

    /**
     * Apply time-range, status, and form-type filters consistently on folder index & detail views.
     *
     * @param array{search: string, division_id: string, form_type_id: string, status: string, date_from: string, date_to: string} $filters
     */
    private function applySubmissionFilters(Builder $query, array $filters): void
    {
        if ($filters['form_type_id'] !== '') {
            $query->where('form_type_id', (int) $filters['form_type_id']);
        }

        if ($filters['status'] !== '') {
            if ($filters['status'] === 'pending_group') {
                $query->whereIn('status', [
                    FormSubmission::STATUS_SUBMITTED,
                    FormSubmission::STATUS_WAITING_APPROVAL,
                    FormSubmission::STATUS_IN_REVIEW,
                ]);
            } elseif ($filters['status'] === 'approved_group') {
                $query->whereIn('status', [
                    FormSubmission::STATUS_APPROVED,
                    FormSubmission::STATUS_COMPLETED,
                ]);
            } else {
                $query->where('status', $filters['status']);
            }
        }

        if ($filters['date_from'] !== '') {
            $from = $filters['date_from'];
            $query->where(function (Builder $q) use ($from): void {
                $q->whereDate('submitted_at', '>=', $from)
                    ->orWhere(function (Builder $dq) use ($from): void {
                        $dq->whereNull('submitted_at')->whereDate('created_at', '>=', $from);
                    });
            });
        }

        if ($filters['date_to'] !== '') {
            $to = $filters['date_to'];
            $query->where(function (Builder $q) use ($to): void {
                $q->whereDate('submitted_at', '<=', $to)
                    ->orWhere(function (Builder $dq) use ($to): void {
                        $dq->whereNull('submitted_at')->whereDate('created_at', '<=', $to);
                    });
            });
        }
    }

    /**
     * Status filter choices covering individual statuses and convenient status groups.
     *
     * @return array<string, string>
     */
    private function getStatusOptions(): array
    {
        return [
            'approved_group' => 'Disetujui / Selesai (Semua)',
            'pending_group' => 'Menunggu / Dalam Proses (Semua)',
            FormSubmission::STATUS_WAITING_APPROVAL => 'Menunggu Persetujuan',
            FormSubmission::STATUS_IN_REVIEW => 'Sedang Diperiksa',
            FormSubmission::STATUS_APPROVED => 'Disetujui',
            FormSubmission::STATUS_COMPLETED => 'Selesai (Completed)',
            FormSubmission::STATUS_REJECTED => 'Ditolak',
            FormSubmission::STATUS_DRAFT => 'Draft',
            FormSubmission::STATUS_VOID => 'Dibatalkan (Void)',
        ];
    }
}
